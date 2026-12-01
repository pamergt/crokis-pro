<?php

namespace Tests\Feature\Produccion;

use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\Produccion;
use App\Services\Produccion\CalendarioDeProduccion;
use Illuminate\Database\QueryException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * La pantalla de Producción: sus estados (con datos, vacío, error), las tres
 * vistas, la navegación entre semanas y el subtítulo de la barra superior.
 */
class ProduccionPantallaTest extends TestCase
{
    use PruebaDeProduccion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararProduccion();
        $this->como($this->gerente);
    }

    private function pagina(string $vista = 'calendario'): Testable
    {
        return Livewire::withoutLazyLoading()->test(Produccion::class, ['vista' => $vista]);
    }

    public function test_el_calendario_dibuja_los_siete_dias_con_su_carga_y_sus_trabajos(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $this->trabajo($this->pedido(atributos: ['cliente' => 'Colegio Belén', 'cantidad' => 120, 'producto' => 'Camisas cuello redondo']), $maquina, '2026-12-01', 25 - 3);
        $this->trabajo($this->pedido(), $maquina, '2026-12-01', 3);
        $this->trabajo($this->pedido(), $maquina, '2026-12-03', 6);

        $this->pagina()
            ->assertSee(['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'])
            ->assertSee('25 de 22 h ocupadas')
            ->assertSee('Saturado')
            ->assertSee('6 de 22 h ocupadas')
            ->assertSee('0 de 12 h ocupadas')
            ->assertSee('Sin turno')
            ->assertSee('Taller cerrado')
            ->assertSee('Soltá un trabajo acá')
            ->assertSee('120 camisas cuello redondo')
            ->assertSee('Semana 30 nov–6 dic')
            ->assertDispatched('subtitulo', texto: 'Agenda de la semana 30 nov–6 dic · 31 de 122 h ocupadas');
    }

    public function test_la_vista_por_maquina_muestra_cada_maquina_y_su_estado(): void
    {
        $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03', 8);
        $this->maquina('bordado', 'Bordadora 2', ['activa' => false, 'nota_mantenimiento' => 'esperando lente']);
        $this->maquina('dtf', 'Plotter DTF');

        $this->pagina('estaciones')
            ->assertSee('Pulpo 8 (nombre largo)')
            ->assertSee('8/40 h')
            ->assertSee('Máquina libre esta semana')
            ->assertSee('En mantenimiento')
            ->assertSee('esperando lente')
            ->assertSeeHtml('data-columna="maquina|');
    }

    public function test_la_carga_muestra_cada_tecnica_con_sus_cifras_y_avisos(): void
    {
        $dtf = $this->maquina('dtf', 'Plotter DTF', ['horas_por_semana' => 24]);
        $this->trabajo($this->pedido(atributos: ['tecnica' => 'dtf']), $dtf, '2026-12-03', 17);
        $this->trabajo($this->pedido(EstadoPedido::Aprobado, ['tecnica' => 'dtf']), horas: 5);
        $this->maquina('bordado', 'Bordadora 1');

        $this->pagina('carga')
            ->assertSee('Transfer DTF')
            ->assertSee('71%')
            ->assertSee('17 de 24 h')
            ->assertSee('Si asignás lo pendiente llegás al 92% de la semana')
            ->assertSee('Horas programadas')
            ->assertSee('Pendiente de asignar')
            ->assertSee('17 de 122 h ocupadas en el taller')
            ->assertSee('Bordado');
    }

    public function test_sin_nada_programado_se_muestra_el_estado_vacio_y_la_bandeja(): void
    {
        $this->trabajo($this->pedido(), horas: 5);

        $this->pagina()
            ->assertSee('Nada programado esta semana')
            ->assertSee('Asignar pedidos pendientes')
            ->assertSee('Sin asignar · 1 pedido');
    }

    public function test_la_bandeja_se_abre_y_se_cierra(): void
    {
        $this->trabajo($this->pedido(), horas: 5);

        $this->pagina()
            ->assertSee('Sin asignar · 1 pedido')
            ->call('alternarBandeja')
            ->assertDontSee('Arrastralos a un día')
            ->assertSee('1 sin asignar')
            ->call('alternarBandeja')
            ->assertSee('Arrastralos a un día');
    }

    public function test_la_bandeja_vacia_lo_dice_y_sigue_recibiendo_trabajos(): void
    {
        $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03');

        $this->pagina()
            ->assertSee('Todo lo de esta semana ya tiene día y máquina')
            ->assertSee('0 sin asignar')
            ->assertSeeHtml('data-columna="bandeja"');
    }

    public function test_la_bandeja_no_aparece_en_la_pestana_carga(): void
    {
        $this->trabajo($this->pedido(), horas: 5);

        $this->pagina('carga')->assertDontSee('Arrastralos a un día')->assertDontSeeHtml('data-columna="bandeja"');
    }

    public function test_se_navega_entre_semanas_y_se_vuelve_a_hoy(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $this->trabajo($this->pedido(atributos: ['cliente' => 'Cliente de la semana que viene']), $maquina, '2026-12-08');

        $this->pagina()
            ->assertSet('semana', '')
            ->assertDontSee('Cliente de la semana que viene')
            ->call('semanaSiguiente')
            ->assertSet('semana', '2026-12-07')
            ->assertSee('Semana 7–13 dic')
            ->assertSee('Cliente de la semana que viene')
            ->assertSee('Hoy')
            ->call('semanaAnterior')
            ->assertSet('semana', '')
            ->call('semanaAnterior')
            ->assertSet('semana', '2026-11-23')
            ->assertSee('Semana 23–29 nov')
            ->call('hoy')
            ->assertSet('semana', '')
            ->assertSee('Semana 30 nov–6 dic');
    }

    public function test_la_semana_de_la_url_se_sanea(): void
    {
        foreach (['2026-12-09', '2026-02-31', 'cualquier-cosa', '<script>'] as $texto) {
            $this->pagina()->set('semana', $texto)->assertOk();
        }

        $this->pagina()->set('semana', '2026-12-09')->assertSee('Semana 7–13 dic');
        $this->pagina()->set('semana', '2026-02-31')->assertSee('Semana 30 nov–6 dic');
        $this->pagina()->set('semana', 'cualquier-cosa')->assertSee('Semana 30 nov–6 dic');
    }

    public function test_el_cambio_de_semana_de_otro_ano_marca_el_mes(): void
    {
        $this->pagina()->set('semana', '2026-12-28')->assertSee('Semana 28 dic–3 ene');
    }

    public function test_si_la_base_falla_se_muestra_el_error_con_su_reintento(): void
    {
        $this->mock(CalendarioDeProduccion::class, function (MockInterface $mock): void {
            $mock->shouldReceive('semana')->andThrow(new QueryException('pgsql', 'select 1', [], new \Exception('conexión perdida')));
        });

        $this->pagina()
            ->assertSee('No pudimos cargar la agenda')
            ->assertSee('Volver a intentar')
            ->assertDontSee('Calendario de la')
            ->assertNotDispatched('subtitulo');
    }

    public function test_el_estado_de_un_trabajo_se_ve_en_su_tarjeta(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $this->trabajo($this->pedido(), $maquina, '2026-12-03', estado: EstadoDeProgramacion::EnCurso);
        $this->trabajo($this->pedido(), $maquina, '2026-12-04', estado: EstadoDeProgramacion::Terminada);

        $this->pagina()->assertSee('En curso')->assertSee('Terminada');
    }

    public function test_un_trabajo_en_una_maquina_en_mantenimiento_lo_dice_y_un_trabajo_atrasado_se_marca(): void
    {
        $parada = $this->maquina('serigrafia', 'Pulpo 8', ['activa' => false]);
        $this->trabajo($this->pedido(), $parada, '2026-12-03');
        $this->trabajo($this->pedido(), $this->maquina('bordado', 'Bordadora 1'), '2026-12-01'); // ya pasó, sin terminar

        $this->pagina()
            ->assertSee('en mantenimiento')
            ->assertSeeHtml('border-l-error');
    }

    public function test_cada_tarjeta_ofrece_selectores_de_teclado_con_los_dias_abiertos_y_las_maquinas_disponibles(): void
    {
        $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03');
        $this->maquina('bordado', 'Bordadora 2', ['activa' => false]);

        $this->pagina()
            ->assertViewHas('opciones', fn (array $opciones): bool => array_keys($opciones['dias']) === ['dia|2026-12-02', 'dia|2026-12-03', 'dia|2026-12-04', 'dia|2026-12-05']
                && array_keys($opciones['maquinas'])[1] === 'bandeja'
                && count($opciones['maquinas']) === 2)
            ->assertSeeHtml('aria-label="Cambiar el día de PD-')
            ->assertSeeHtml('aria-label="Cambiar la máquina de PD-');
    }

    public function test_un_trabajo_terminado_no_se_arrastra_ni_ofrece_selectores(): void
    {
        $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03', estado: EstadoDeProgramacion::Terminada);

        $this->pagina()->assertDontSeeHtml('data-tarjeta=')->assertDontSeeHtml('aria-label="Cambiar el día');
    }

    public function test_el_operario_sin_tareas_ve_el_estado_vacio_a_su_medida(): void
    {
        $this->como($this->operario);

        $this->pagina()
            ->assertSee('Nada programado esta semana')
            ->assertSee('Cuando te asignen un trabajo')
            ->assertDontSee('Asignar pedidos pendientes')
            ->assertDispatched('subtitulo', texto: 'Tus tareas de la semana 30 nov–6 dic · 0 tareas');
    }
}
