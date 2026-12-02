<?php

namespace Tests\Feature\Produccion;

use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\Produccion;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Produccion\Programacion;
use App\Services\Produccion\CalendarioSemana;
use App\Services\Produccion\ProgramadorDeProduccion;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * La bandeja «sin asignar»: «Asignar a …», «Asignar automáticamente» y crear
 * la programación de un pedido aprobado que todavía no tiene horas.
 */
class ProduccionAsignarTest extends TestCase
{
    use PruebaDeProduccion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararProduccion();
        $this->como($this->gerente);
    }

    private function pagina(): Testable
    {
        return Livewire::withoutLazyLoading()->test(Produccion::class);
    }

    public function test_asignar_acomoda_el_trabajo_en_la_maquina_y_el_dia_sugeridos(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($this->pedido(EstadoPedido::Aprobado), horas: 6);

        $this->pagina()->call('asignar', $trabajo->uuid)->assertHasNoErrors();

        $trabajo->refresh();
        $this->assertSame($maquina->getKey(), $trabajo->maquina_id);
        // Miércoles (hoy), jueves y viernes valen 22 h y el sábado 12: con todo vacío gana el primero.
        $this->assertSame('2026-12-02', $trabajo->fecha->toDateString());
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'produccion.asignada')->count());
    }

    public function test_asignar_sin_maquinas_disponibles_dice_por_que(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8', ['activa' => false]);
        $trabajo = $this->trabajo($this->pedido(), horas: 6);

        $this->pagina()->call('asignar', $trabajo->uuid)->assertHasErrors(['movimiento'])->assertSee('No hay máquinas disponibles');

        $this->assertNull($trabajo->refresh()->maquina_id);
    }

    public function test_asignar_en_una_semana_que_ya_paso_se_rechaza(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($this->pedido(), horas: 6);

        $this->pagina()
            ->set('semana', '2026-11-16')
            ->call('asignar', $trabajo->uuid)
            ->assertHasErrors(['movimiento'])
            ->assertSee('Elegí una semana desde hoy');

        $this->assertNull($trabajo->refresh()->fecha);
    }

    public function test_asignar_automaticamente_acomoda_cada_trabajo_con_la_carga_que_dejo_el_anterior(): void
    {
        $uno = $this->maquina('serigrafia', 'Pulpo 8', ['horas_por_semana' => 40]);
        $dos = $this->maquina('serigrafia', 'Pulpo 6', ['horas_por_semana' => 40]);
        $primero = $this->trabajo($this->pedido(atributos: ['entrega' => '2026-12-04']), horas: 8);
        $segundo = $this->trabajo($this->pedido(atributos: ['entrega' => '2026-12-09']), horas: 8);
        $tercero = $this->trabajo($this->pedido(atributos: ['entrega' => '2026-12-10']), horas: 8);

        $this->pagina()->call('asignarTodos')->assertHasNoErrors();

        $this->assertSame([$uno->getKey(), $dos->getKey(), $uno->getKey()], [
            $primero->refresh()->maquina_id,
            $segundo->refresh()->maquina_id,
            $tercero->refresh()->maquina_id,
        ]);
        // Cada trabajo cae en el día más libre: no se amontonan en el mismo.
        $this->assertCount(3, collect([$primero, $segundo, $tercero])->map(fn ($trabajo) => $trabajo->fecha->toDateString())->unique());
        $this->assertSame(3, RegistroAuditoria::query()->where('evento', 'produccion.asignada')->count());
    }

    public function test_asignar_automaticamente_avisa_de_lo_que_no_pudo_acomodar_y_de_lo_que_no_hay(): void
    {
        $this->pagina()->call('asignarTodos')->assertHasNoErrors()->assertSee('No hay trabajos con horas para asignar');

        $trabajo = $this->trabajo($this->pedido(), horas: 4);

        $this->pagina()->call('asignarTodos')->assertSee('Un trabajo no se pudo acomodar');

        $this->assertNull($trabajo->refresh()->maquina_id);
    }

    public function test_asignar_automaticamente_no_toca_pedidos_que_no_se_programan_ni_trabajos_terminados(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');
        $recibido = $this->trabajo($this->pedido(EstadoPedido::Recibido), horas: 4);
        $terminado = $this->trabajo($this->pedido(), horas: 4, estado: EstadoDeProgramacion::Terminada);

        $this->pagina()->call('asignarTodos');

        $this->assertNull($recibido->refresh()->maquina_id);
        $this->assertNull($terminado->refresh()->maquina_id);
    }

    public function test_un_pedido_aprobado_sin_programacion_se_programa_con_las_horas_que_se_escriben(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $pedido = $this->pedido(EstadoPedido::Aprobado);

        $this->pagina()
            ->assertSee('Sin programar')
            ->set('horas.'.$pedido->uuid, '7')
            ->call('programarPedido', $pedido->uuid)
            ->assertHasNoErrors();

        $trabajo = Programacion::query()->where('pedido_id', $pedido->getKey())->sole();
        $this->assertSame(7, $trabajo->horas);
        $this->assertSame($maquina->getKey(), $trabajo->maquina_id);
        $this->assertNotNull($trabajo->fecha);
        $this->assertSame(EstadoDeProgramacion::Pendiente, $trabajo->estado);
        $this->assertSame(EstadoPedido::EnProduccion, $pedido->refresh()->estado, 'programar un pedido aprobado lo manda a producción');
        $this->assertSame(['produccion.programada', 'produccion.asignada'], RegistroAuditoria::query()->where('evento', 'like', 'produccion.%')->orderBy('id')->pluck('evento')->all());
    }

    public function test_el_trabajo_nuevo_de_un_pedido_sigue_con_el_responsable_que_ya_tenia(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');
        $conResponsable = $this->pedido();
        $this->trabajo($conResponsable, $this->maquina('serigrafia', 'Pulpo 6'), '2026-12-03', responsable: $this->operario);
        $sinResponsable = $this->pedido();

        $programador = app(ProgramadorDeProduccion::class);
        $semana = CalendarioSemana::de('2026-11-30', CalendarioSemana::hoyDe($this->taller));

        $programador->programarPedido($this->taller, $conResponsable->uuid, 3, $semana, $this->gerente);
        $programador->programarPedido($this->taller, $sinResponsable->uuid, 3, $semana, $this->gerente);

        $nuevo = Programacion::query()->where('pedido_id', $conResponsable->getKey())->orderByDesc('id')->first();
        $this->assertSame($this->operario->getKey(), $nuevo->responsable_id);
        $this->assertNull(Programacion::query()->where('pedido_id', $sinResponsable->getKey())->sole()->responsable_id);
    }

    public function test_las_horas_tienen_que_ser_un_numero_entre_1_y_24(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');
        $pedido = $this->pedido(EstadoPedido::Aprobado);

        foreach (['0', '25', '-3', 'abc', '2.5', ''] as $horas) {
            $this->pagina()
                ->set('horas.'.$pedido->uuid, $horas)
                ->call('programarPedido', $pedido->uuid)
                ->assertHasErrors(['movimiento'])
                ->assertSee('entre 1 y 24');
        }

        $this->assertSame(0, Programacion::query()->where('pedido_id', $pedido->getKey())->count());
    }

    public function test_si_no_se_pudo_programar_las_horas_escritas_se_quedan_para_corregirlas(): void
    {
        $pedido = $this->pedido(EstadoPedido::Aprobado);

        // Sin máquinas disponibles no se puede asignar: la persona no pierde lo que escribió.
        $this->pagina()
            ->set('horas.'.$pedido->uuid, '6')
            ->call('programarPedido', $pedido->uuid)
            ->assertHasErrors(['movimiento'])
            ->assertSet('horas.'.$pedido->uuid, '6');
    }

    public function test_no_se_programa_un_pedido_que_no_esta_aprobado_ni_uno_inexistente(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');
        $recibido = $this->pedido(EstadoPedido::Recibido);

        $this->pagina()->set('horas.'.$recibido->uuid, 4)->call('programarPedido', $recibido->uuid)
            ->assertHasErrors(['movimiento'])->assertSee('Solo se programan pedidos aprobados o en producción');
        $this->pagina()->set('horas.x', 4)->call('programarPedido', 'x')->assertHasErrors(['movimiento'])->assertSee('ya no existe');

        $this->assertSame(0, Programacion::query()->count());
    }

    public function test_el_pedido_sin_programacion_propone_las_horas_que_llevaria_en_la_maquina_sugerida(): void
    {
        // 120 piezas a 100 por hora (una unidad): 2 horas.
        $this->maquina('serigrafia', 'Pulpo 8');
        $pedido = $this->pedido(EstadoPedido::Aprobado, ['cantidad' => 120]);

        $this->pagina()->assertSet('horas.'.$pedido->uuid, 2);
    }
}
