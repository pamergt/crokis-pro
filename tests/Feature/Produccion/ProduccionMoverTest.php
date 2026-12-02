<?php

namespace Tests\Feature\Produccion;

use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\Produccion;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Servicio;
use App\Models\Produccion\Programacion;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mover trabajos entre días, máquinas y la bandeja: el navegador solo propone
 * y el servidor decide. Cada regla de negocio de la programación.
 */
class ProduccionMoverTest extends TestCase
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

    // --- Lo que completa la sugerencia ------------------------------------------

    public function test_soltar_en_un_dia_un_trabajo_sin_maquina_le_asigna_la_maquina_con_mas_aire_de_su_tecnica(): void
    {
        $ocupada = $this->maquina('serigrafia', 'Pulpo 8', ['horas_por_semana' => 40]);
        $libre = $this->maquina('serigrafia', 'Pulpo 6', ['horas_por_semana' => 30]);
        $this->maquina('bordado', 'Bordadora 1'); // otra técnica: no compite
        $this->trabajo($this->pedido(), $ocupada, '2026-12-03', 10);
        $pendiente = $this->trabajo($this->pedido(), horas: 5);

        $this->pagina()->call('mover', $pendiente->uuid, 'dia|2026-12-04')->assertHasNoErrors();

        $pendiente->refresh();
        $this->assertSame($libre->getKey(), $pendiente->maquina_id);
        $this->assertSame('2026-12-04', $pendiente->fecha->toDateString());
        $this->assertSame(EstadoDeProgramacion::Pendiente, $pendiente->estado);
    }

    public function test_si_la_tecnica_no_tiene_maquinas_disponibles_se_usa_cualquier_maquina_activa(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8', ['activa' => false]);
        $bordadora = $this->maquina('bordado', 'Bordadora 1');
        $pendiente = $this->trabajo($this->pedido(), horas: 3);

        $this->pagina()->call('mover', $pendiente->uuid, 'dia|2026-12-03')->assertHasNoErrors();

        $this->assertSame($bordadora->getKey(), $pendiente->refresh()->maquina_id);
    }

    public function test_soltar_en_una_maquina_un_trabajo_sin_dia_le_asigna_el_dia_abierto_con_mas_hueco_que_no_paso(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $otra = $this->maquina('serigrafia', 'Pulpo 6');
        // Hoy es miércoles: el lunes y el martes están vacíos pero ya pasaron.
        $this->trabajo($this->pedido(), $otra, '2026-12-02', 10);
        $this->trabajo($this->pedido(), $otra, '2026-12-03', 10);
        $pendiente = $this->trabajo($this->pedido(), horas: 4);

        $this->pagina()->call('mover', $pendiente->uuid, 'maquina|'.$maquina->uuid)->assertHasNoErrors();

        $this->assertSame('2026-12-04', $pendiente->refresh()->fecha->toDateString());
        $this->assertSame($maquina->getKey(), $pendiente->maquina_id);
    }

    public function test_mover_a_otro_dia_conserva_la_maquina_y_a_otra_maquina_conserva_el_dia(): void
    {
        $uno = $this->maquina('serigrafia', 'Pulpo 8');
        $dos = $this->maquina('serigrafia', 'Pulpo 6');
        $trabajo = $this->trabajo($this->pedido(), $uno, '2026-12-03');

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'dia|2026-12-04')
            ->call('mover', $trabajo->uuid, 'maquina|'.$dos->uuid)
            ->assertHasNoErrors();

        $trabajo->refresh();
        $this->assertSame('2026-12-04', $trabajo->fecha->toDateString());
        $this->assertSame($dos->getKey(), $trabajo->maquina_id);
    }

    public function test_soltar_en_la_bandeja_saca_el_trabajo_de_la_agenda(): void
    {
        $trabajo = $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03');

        $this->pagina()->call('mover', $trabajo->uuid, 'bandeja')->assertHasNoErrors();

        $trabajo->refresh();
        $this->assertNull($trabajo->maquina_id);
        $this->assertNull($trabajo->fecha);
    }

    public function test_un_trabajo_asignado_en_su_lugar_no_cambia_ni_deja_bitacora(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($this->pedido(), $maquina, '2026-12-03');

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'dia|2026-12-03')
            ->call('mover', $trabajo->uuid, 'maquina|'.$maquina->uuid)
            ->assertHasNoErrors();

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'like', 'produccion.%')->count());
    }

    // --- Lo que el servidor rechaza ----------------------------------------------

    public function test_no_se_programa_en_una_maquina_en_mantenimiento(): void
    {
        $parada = $this->maquina('bordado', 'Bordadora 2', ['activa' => false, 'nota_mantenimiento' => 'esperando lente']);
        $trabajo = $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03');

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'maquina|'.$parada->uuid)
            ->assertHasErrors(['movimiento'])
            ->assertSee('está en mantenimiento');

        $this->assertNotSame($parada->getKey(), $trabajo->refresh()->maquina_id);
    }

    public function test_un_trabajo_que_ya_esta_en_una_maquina_parada_no_se_reprograma_en_ella(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($this->pedido(), $maquina, '2026-12-03');
        $maquina->forceFill(['activa' => false])->save();

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'dia|2026-12-04')
            ->assertHasErrors(['movimiento'])
            ->assertSee('está en mantenimiento');

        $this->assertSame('2026-12-03', $trabajo->refresh()->fecha->toDateString());
    }

    public function test_no_se_programa_en_un_dia_cerrado(): void
    {
        $trabajo = $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03');

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'dia|2026-12-06')
            ->assertHasErrors(['movimiento'])
            ->assertSee('El taller está cerrado el domingo 6 dic');

        $this->assertSame('2026-12-03', $trabajo->refresh()->fecha->toDateString());
    }

    public function test_no_se_programa_en_un_dia_que_ya_paso(): void
    {
        $trabajo = $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03');

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'dia|2026-11-30')
            ->assertHasErrors(['movimiento'])
            ->assertSee('ya pasó');

        $this->assertSame('2026-12-03', $trabajo->refresh()->fecha->toDateString());
    }

    public function test_un_dia_fuera_de_la_semana_que_se_ve_se_rechaza(): void
    {
        $trabajo = $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03');

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'dia|2026-12-09')
            ->assertHasErrors(['movimiento'])
            ->assertSee('no está en la semana que estás viendo');
    }

    public function test_un_trabajo_terminado_no_se_mueve(): void
    {
        $trabajo = $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03', estado: EstadoDeProgramacion::Terminada);

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'dia|2026-12-04')
            ->assertHasErrors(['movimiento'])
            ->assertSee('Un trabajo terminado ya no se mueve');

        $this->assertSame('2026-12-03', $trabajo->refresh()->fecha->toDateString());
    }

    public function test_un_trabajo_en_curso_se_mueve_de_dia_pero_no_vuelve_a_la_bandeja(): void
    {
        $trabajo = $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03', estado: EstadoDeProgramacion::EnCurso);

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'bandeja')
            ->assertHasErrors(['movimiento'])
            ->assertSee('ya empezó')
            ->call('mover', $trabajo->uuid, 'dia|2026-12-04')
            ->assertHasNoErrors();

        $this->assertSame('2026-12-04', $trabajo->refresh()->fecha->toDateString());
    }

    public function test_solo_se_programan_pedidos_aprobados_o_en_produccion(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');

        foreach ([EstadoPedido::Recibido, EstadoPedido::Listo] as $estado) {
            $trabajo = $this->trabajo($this->pedido($estado), $maquina, '2026-12-03');

            $this->pagina()
                ->call('mover', $trabajo->uuid, 'dia|2026-12-04')
                ->assertHasErrors(['movimiento'])
                ->assertSee('Solo se programan pedidos aprobados o en producción');

            $this->assertSame('2026-12-03', $trabajo->refresh()->fecha->toDateString());
        }
    }

    public function test_la_columna_o_el_trabajo_mal_formados_se_rechazan_sin_tocar_nada(): void
    {
        $trabajo = $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03');

        foreach (['', 'dia|', 'dia|2026-02-31', 'dia|03/12/2026', 'maquina|1', 'maquina|no-es-uuid', 'estacion|x', '1; DROP TABLE x'] as $columna) {
            $this->pagina()->call('mover', $trabajo->uuid, $columna)->assertHasErrors(['movimiento'])->assertSee('Ese movimiento no es válido');
        }

        $this->pagina()->call('mover', 'no-es-uuid', 'bandeja')->assertHasErrors(['movimiento']);
        $this->pagina()->call('mover', '00000000-0000-7000-8000-000000000000', 'bandeja')->assertHasErrors(['movimiento'])->assertSee('ya no existe');

        $this->assertSame('2026-12-03', $trabajo->refresh()->fecha->toDateString());
    }

    // --- Pasarse de capacidad ----------------------------------------------------

    public function test_se_puede_pasar_de_la_capacidad_pero_se_avisa(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8', ['horas_por_semana' => 12]);
        $this->trabajo($this->pedido(), $maquina, '2026-12-03', 15);
        $trabajo = $this->trabajo($this->pedido(), horas: 10);

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'maquina|'.$maquina->uuid)
            ->assertHasNoErrors();

        $trabajo->refresh();
        $this->assertNotNull($trabajo->maquina_id);

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'dia|2026-12-03')
            ->assertHasNoErrors()
            ->assertSee('El jueves 3 dic quedó saturado: 25 de 22 h programadas.')
            ->assertSee('pasó su capacidad de la semana: 25 de 12 h.');
    }

    // --- Bitácora ----------------------------------------------------------------

    public function test_cada_movimiento_deja_su_fila_en_la_bitacora(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($this->pedido(), horas: 6);

        $this->pagina()
            ->call('mover', $trabajo->uuid, 'maquina|'.$maquina->uuid)
            ->call('mover', $trabajo->uuid, 'dia|2026-12-04')
            ->call('mover', $trabajo->uuid, 'bandeja');

        $this->contexto()->usarPlataforma();
        $registros = RegistroAuditoria::query()->where('evento', 'like', 'produccion.%')->orderBy('id')->get();

        $this->assertSame(['produccion.asignada', 'produccion.movida', 'produccion.desasignada'], $registros->pluck('evento')->all());
        $this->assertSame([$this->taller->getKey()], $registros->pluck('taller_id')->unique()->all());
        $this->assertSame([$this->gerente->getKey()], $registros->pluck('usuario_id')->unique()->all());
        $this->assertSame([$trabajo->getKey()], $registros->pluck('sujeto_id')->unique()->all());
        $this->assertSame('taller', $registros->first()->categoria);
        $this->assertStringContainsString('Asignó PD-', $registros->first()->descripcion);
    }

    public function test_programar_un_pedido_aprobado_lo_manda_a_produccion(): void
    {
        $pedido = $this->pedido(EstadoPedido::Aprobado);
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($pedido);

        $this->pagina()->call('mover', $trabajo->uuid, 'maquina|'.$maquina->uuid)->assertHasNoErrors();

        $this->assertSame(EstadoPedido::EnProduccion, $pedido->refresh()->estado);
    }

    public function test_un_pedido_aprobado_que_necesita_mockup_no_se_programa_hasta_tenerlo(): void
    {
        $pedido = $this->pedido(EstadoPedido::Aprobado);
        Servicio::query()->whereKey($pedido->items()->firstOrFail()->servicio_id)->update(['requiere_mockup' => true]);
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($pedido);

        $this->pagina()->call('mover', $trabajo->uuid, 'maquina|'.$maquina->uuid)->assertHasErrors(['movimiento']);

        $this->assertSame(EstadoPedido::Aprobado, $pedido->refresh()->estado);
        $this->assertNull($trabajo->refresh()->maquina_id, 'el trabajo no quedó agendado');
    }

    public function test_un_trabajo_de_un_pedido_eliminado_ya_no_se_agenda(): void
    {
        $pedido = $this->pedido();
        $trabajo = $this->trabajo($pedido, $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03');
        $pedido->delete();

        $this->pagina()->call('mover', $trabajo->uuid, 'bandeja')->assertHasErrors(['movimiento'])->assertSee('ya no existe');

        $this->assertSame(1, Programacion::query()->whereNotNull('maquina_id')->count());
    }
}
