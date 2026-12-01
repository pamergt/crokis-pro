<?php

namespace Tests\Feature\Produccion;

use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\Produccion;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Ventas\PedidoHistorial;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * El Operario ve y avanza solo sus tareas: «Iniciar» y «Marcar terminada».
 * Al terminar la última tarea de un pedido en producción, el pedido pasa a «Listo».
 */
class ProduccionAvanceTest extends TestCase
{
    use PruebaDeProduccion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararProduccion();
        $this->como($this->operario);
    }

    private function pagina(): Testable
    {
        return Livewire::withoutLazyLoading()->test(Produccion::class);
    }

    public function test_el_operario_ve_solo_sus_tareas_y_no_la_carga_del_taller(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $this->trabajo($this->pedido(atributos: ['cliente' => 'Cliente del operario']), $maquina, '2026-12-03', 5, responsable: $this->operario);
        $this->trabajo($this->pedido(atributos: ['cliente' => 'Cliente de otro']), $maquina, '2026-12-03', 8, responsable: $this->gerente);
        $this->trabajo($this->pedido(atributos: ['cliente' => 'Sin responsable']), $maquina, '2026-12-04', 3);

        $pagina = $this->pagina()
            ->assertSee('Cliente del operario')
            ->assertDontSee('Cliente de otro')
            ->assertDontSee('Sin responsable')
            ->assertDontSee('de 22 h ocupadas')
            ->assertDontSee('Asignar automáticamente')
            ->assertSee('5 h tuyas')
            ->assertDispatched('subtitulo', texto: 'Tus tareas de la semana 30 nov–6 dic · 1 tarea');

        $pagina->assertViewHas('pestanas', ['calendario']);
    }

    public function test_iniciar_pasa_la_tarea_a_en_curso_y_deja_bitacora(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($this->pedido(), $maquina, '2026-12-03', responsable: $this->operario);

        $this->pagina()->assertSee('Iniciar')->call('iniciar', $trabajo->uuid)->assertHasNoErrors()->assertSee('Marcar terminada');

        $this->assertSame(EstadoDeProgramacion::EnCurso, $trabajo->refresh()->estado);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'produccion.iniciada')->where('usuario_id', $this->operario->getKey())->count());
    }

    public function test_no_se_salta_ningun_paso(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($this->pedido(), $maquina, '2026-12-03', responsable: $this->operario);

        $this->pagina()->call('terminar', $trabajo->uuid)->assertHasErrors(['movimiento'])->assertSee('ya está «pendiente»');

        $this->assertSame(EstadoDeProgramacion::Pendiente, $trabajo->refresh()->estado);
    }

    public function test_solo_se_inicia_el_trabajo_de_un_pedido_en_produccion_agendado_en_una_maquina_disponible(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $aprobado = $this->trabajo($this->pedido(EstadoPedido::Aprobado), $maquina, '2026-12-03', responsable: $this->operario);
        $sinAgenda = $this->trabajo($this->pedido(), responsable: $this->operario);

        $this->pagina()->call('iniciar', $aprobado->uuid)->assertHasErrors(['movimiento'])->assertSee('todavía no está en producción');
        $this->pagina()->call('iniciar', $sinAgenda->uuid)->assertHasErrors(['movimiento'])->assertSee('todavía no tiene día ni máquina');

        $maquina->forceFill(['activa' => false])->save();
        $enMantenimiento = $this->trabajo($this->pedido(), $maquina, '2026-12-03', responsable: $this->operario);
        $this->pagina()->call('iniciar', $enMantenimiento->uuid)->assertHasErrors(['movimiento'])->assertSee('en mantenimiento');

        $this->assertSame(EstadoDeProgramacion::Pendiente, $aprobado->refresh()->estado);
    }

    public function test_terminar_la_ultima_tarea_pasa_el_pedido_a_listo(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $pedido = $this->pedido();
        $primera = $this->trabajo($pedido, $maquina, '2026-12-02', estado: EstadoDeProgramacion::EnCurso, responsable: $this->operario);
        $segunda = $this->trabajo($pedido, $maquina, '2026-12-03', estado: EstadoDeProgramacion::EnCurso, responsable: $this->operario);

        $this->pagina()->call('terminar', $primera->uuid)->assertHasNoErrors();
        $this->assertSame(EstadoPedido::EnProduccion, $pedido->refresh()->estado, 'Falta una tarea: el pedido sigue en producción.');

        $this->pagina()->call('terminar', $segunda->uuid)->assertHasNoErrors();
        $this->assertSame(EstadoPedido::Listo, $pedido->refresh()->estado);
        $this->assertSame(1, PedidoHistorial::query()->where('pedido_id', $pedido->getKey())->where('evento', 'pedido.listo')->where('usuario_id', $this->operario->getKey())->count());
        $this->assertSame(2, RegistroAuditoria::query()->where('evento', 'produccion.terminada')->count());
    }

    public function test_un_trabajo_sin_asignar_del_pedido_impide_pasarlo_a_listo(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $pedido = $this->pedido();
        $enCurso = $this->trabajo($pedido, $maquina, '2026-12-02', estado: EstadoDeProgramacion::EnCurso, responsable: $this->operario);
        $this->trabajo($pedido, horas: 2, responsable: $this->operario);

        $this->pagina()->call('terminar', $enCurso->uuid)->assertHasNoErrors();

        $this->assertSame(EstadoDeProgramacion::Terminada, $enCurso->refresh()->estado);
        $this->assertSame(EstadoPedido::EnProduccion, $pedido->refresh()->estado);
    }

    public function test_terminar_un_pedido_que_no_esta_en_produccion_no_lo_mueve(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $pedido = $this->pedido(EstadoPedido::Aprobado);
        $trabajo = $this->trabajo($pedido, $maquina, '2026-12-02', estado: EstadoDeProgramacion::EnCurso, responsable: $this->operario);

        $this->pagina()->call('terminar', $trabajo->uuid)->assertHasNoErrors();

        $this->assertSame(EstadoPedido::Aprobado, $pedido->refresh()->estado);
    }

    public function test_una_tarea_terminada_no_avanza_mas(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($this->pedido(), $maquina, '2026-12-02', estado: EstadoDeProgramacion::Terminada, responsable: $this->operario);

        $this->pagina()->assertDontSee('Marcar terminada')->call('terminar', $trabajo->uuid)->assertHasErrors(['movimiento']);
    }

    public function test_quien_no_tiene_a_cargo_la_tarea_no_la_avanza_aunque_programe(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $trabajo = $this->trabajo($this->pedido(), $maquina, '2026-12-03', responsable: $this->operario);

        $this->como($this->gerente);

        $this->pagina()->call('iniciar', $trabajo->uuid)->assertHasErrors(['movimiento'])->assertSee('la tiene a cargo otra persona');
        $this->assertSame(EstadoDeProgramacion::Pendiente, $trabajo->refresh()->estado);
    }
}
