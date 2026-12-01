<?php

namespace Tests\Feature\Maquinas;

use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Services\Produccion\Capacidad\CapacidadDeTecnica;
use App\Services\Produccion\CapacidadDeMaquinas;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Los cálculos de capacidad: lo que suma una máquina, lo declarado contra lo
 * real y con qué número hay que programar cada técnica.
 */
class CapacidadDeMaquinasTest extends TestCase
{
    use CreaMaquinas;

    private CapacidadDeMaquinas $capacidad;

    protected function setUp(): void
    {
        parent::setUp();

        // Miércoles 9 de septiembre de 2026: la medición mira del 10 de agosto al 6 de septiembre.
        $this->travelTo('2026-09-09 15:00:00');
        $this->capacidad = $this->app->make(CapacidadDeMaquinas::class);
    }

    public function test_una_maquina_suma_rendimiento_por_horas_por_unidades(): void
    {
        $this->assertSame(7_200, CapacidadDeMaquinas::deMaquina(180, 40, 1));
        $this->assertSame(4_320, CapacidadDeMaquinas::deMaquina(60, 36, 2));
        $this->assertSame(0, CapacidadDeMaquinas::deMaquina(null, 40, 1));

        $this->assertSame(4_320, $this->maquina($this->crearTaller(), 'dtf', ['piezas_por_hora' => 60, 'horas_por_semana' => 36, 'cantidad' => 2])->capacidadSemanal());
    }

    public function test_el_resumen_cuenta_maquinas_unidades_activas_y_tecnicas_con_una_maquina_disponible(): void
    {
        $taller = $this->crearTaller();
        $otro = $this->crearTaller();
        $this->maquina($taller, 'serigrafia');
        $this->maquina($taller, 'serigrafia', ['cantidad' => 2, 'activa' => false]);
        $this->maquina($taller, 'bordado', ['activa' => false]);
        $this->maquina($taller, 'dtf');
        $this->maquina($otro, 'laser');
        $this->maquina($taller, 'laser')->delete();

        $resumen = $this->capacidad->resumen($taller);

        $this->assertSame(4, $resumen->maquinas);
        $this->assertSame(5, $resumen->unidades);
        $this->assertSame(2, $resumen->activas);
        $this->assertSame(2, $resumen->enMantenimiento());
        $this->assertSame(2, $resumen->tecnicasActivas);
        $this->assertSame(6, $resumen->tecnicasTotales);
        $this->assertFalse($resumen->estaVacio());
        $this->assertTrue($this->capacidad->resumen($this->crearTaller())->estaVacio());
    }

    public function test_el_resumen_y_el_panel_no_crecen_en_consultas_con_las_maquinas(): void
    {
        $taller = $this->crearTaller();

        foreach (['serigrafia', 'bordado', 'dtf', 'sublimacion', 'vinil', 'laser'] as $clave) {
            $this->maquina($taller, $clave);
            $this->maquina($taller, $clave, ['nombre' => 'Otra']);
        }

        $this->contarConsultas(fn () => $this->capacidad->resumen($taller), 1);
        $this->contarConsultas(fn () => $this->capacidad->panel($taller), 4);
    }

    public function test_el_panel_arma_declarada_real_maquinas_y_limites_por_tecnica(): void
    {
        $taller = $this->crearTaller();
        $this->maquina($taller, 'serigrafia', ['nombre' => 'Pulpo 8']);
        $this->maquina($taller, 'serigrafia', ['nombre' => 'Pulpo 6', 'activa' => false]);
        $this->declarar($taller, 'serigrafia', 2_400, 2_050, [['Máx. colores', '8']]);
        $this->declarar($taller, 'bordado', 900, null);

        $panel = $this->capacidad->panel($taller);

        $this->assertCount(2, $panel->tecnicas, 'Las técnicas sin máquinas ni capacidad no salen.');
        [$serigrafia, $bordado] = $panel->tecnicas;
        $this->assertSame('Serigrafía', $serigrafia->tecnica);
        $this->assertSame(2_400, $serigrafia->declarada);
        $this->assertSame(2_050, $serigrafia->real);
        $this->assertSame(['Pulpo 8', 'Pulpo 6'], $serigrafia->maquinas);
        $this->assertSame(1, $serigrafia->paradas);
        $this->assertSame([['Máx. colores', '8']], $serigrafia->limites);
        $this->assertSame([], $bordado->maquinas);
        $this->assertNull($bordado->real);
        $this->assertNull($bordado->delta());
    }

    public function test_el_panel_solo_trae_la_capacidad_del_taller(): void
    {
        $taller = $this->crearTaller();
        $otro = $this->crearTaller();
        $this->declarar($otro, 'serigrafia', 5_000, 4_000);
        $this->maquina($otro, 'serigrafia');

        $this->assertSame([], $this->capacidad->panel($taller)->tecnicas);
    }

    public function test_el_delta_redondea_como_el_diseno_y_marca_alerta_o_sugerencia(): void
    {
        $this->assertSame(-15, $this->delta(2_400, 2_050)->delta());
        $this->assertTrue($this->delta(2_400, 2_050)->estaEnAlerta());
        $this->assertSame(-10, $this->delta(1_000, 900)->delta());
        $this->assertTrue($this->delta(1_000, 900)->estaEnAlerta(), 'Justo -10 % ya es alerta.');
        $this->assertFalse($this->delta(1_000, 906)->estaEnAlerta());
        $this->assertTrue($this->delta(1_000, 901)->estaEnAlerta(), '-9.9 % redondea a -10 %.');
        $this->assertSame(5, $this->delta(1_000, 1_050)->delta());
        $this->assertTrue($this->delta(1_000, 1_050)->sugiereSubir(), 'Justo +5 % sugiere subir.');
        $this->assertFalse($this->delta(1_000, 1_044)->sugiereSubir());
        $this->assertSame(-2, $this->delta(200, 195)->delta(), '-2.5 % redondea hacia arriba, como Math.round.');
        $this->assertSame(7, $this->delta(900, 960)->delta());
    }

    public function test_programa_con_lo_declarado_salvo_que_haya_una_maquina_parada_o_no_se_cumpla(): void
    {
        $declarada = new CapacidadDeTecnica('serigrafia', 'Serigrafía', 1_000, 980, [], 0, []);
        $conParada = new CapacidadDeTecnica('serigrafia', 'Serigrafía', 1_000, 980, [], 1, []);
        $incumplida = new CapacidadDeTecnica('serigrafia', 'Serigrafía', 1_000, 850, [], 0, []);
        $paradaSinMedir = new CapacidadDeTecnica('serigrafia', 'Serigrafía', 1_000, null, [], 1, []);

        $this->assertSame(1_000, $declarada->vigente());
        $this->assertSame(980, $conParada->vigente());
        $this->assertSame(850, $incumplida->vigente());
        $this->assertSame(1_000, $paradaSinMedir->vigente(), 'Sin medición no hay número real al que acudir.');
    }

    public function test_la_api_para_produccion_entrega_las_piezas_vigentes_por_tecnica(): void
    {
        $taller = $this->crearTaller();
        $this->maquina($taller, 'serigrafia');
        $this->maquina($taller, 'bordado', ['activa' => false]);
        $this->declarar($taller, 'serigrafia', 1_000, 1_020);
        $this->declarar($taller, 'bordado', 900, 700);

        $this->assertSame(['serigrafia' => 1_000, 'bordado' => 700], $this->capacidad->vigentePorTecnica($taller));
    }

    public function test_sin_fila_de_capacidad_la_declarada_arranca_con_lo_que_suman_las_maquinas_disponibles(): void
    {
        $taller = $this->crearTaller();
        $serigrafia = $this->tecnica('serigrafia');
        $this->maquina($taller, 'serigrafia', ['piezas_por_hora' => 10, 'horas_por_semana' => 12]); // 120 → 100
        $this->maquina($taller, 'serigrafia', ['nombre' => 'Parada', 'activa' => false, 'piezas_por_hora' => 900]);

        $this->assertSame(100, $this->capacidad->declaradaInicial($taller, $serigrafia->getKey()));
        $this->assertSame(50, $this->capacidad->declaradaInicial($this->crearTaller(), $serigrafia->getKey()), 'Nunca menos de 50.');
        $this->assertSame(100, $this->capacidad->panel($taller)->tecnicas[0]->declarada);
    }

    public function test_la_real_se_calcula_con_el_trabajo_terminado_de_las_ultimas_cuatro_semanas(): void
    {
        $taller = $this->crearTaller();
        $maquina = $this->maquina($taller);
        $this->declarar($taller, 'serigrafia', 1_000, 777);

        // Tres semanas distintas con 400 piezas terminadas cada una: 1,200 / 4 semanas = 300.
        foreach (['2026-08-12', '2026-08-19', '2026-08-26'] as $fecha) {
            $this->trabajo($taller, $maquina, $fecha, 'terminada', 400);
        }
        // Lo pendiente, lo de esta semana y lo de antes de la ventana no cuenta.
        $this->trabajo($taller, $maquina, '2026-09-02', 'pendiente', 999);
        $this->trabajo($taller, $maquina, '2026-09-08', 'terminada', 999);
        $this->trabajo($taller, $maquina, '2026-08-05', 'terminada', 999);

        $this->assertSame(300, $this->capacidad->panel($taller)->tecnicas[0]->real);
    }

    public function test_con_pocas_semanas_de_datos_manda_la_medicion_guardada(): void
    {
        $taller = $this->crearTaller();
        $maquina = $this->maquina($taller);
        $this->declarar($taller, 'serigrafia', 1_000, 777);

        foreach (['2026-08-12', '2026-08-19'] as $fecha) {
            $this->trabajo($taller, $maquina, $fecha, 'terminada', 400);
        }

        $this->assertSame(777, $this->capacidad->panel($taller)->tecnicas[0]->real);
    }

    public function test_las_piezas_de_un_pedido_suman_una_sola_vez_aunque_ocupe_varios_dias(): void
    {
        $taller = $this->crearTaller();
        $maquina = $this->maquina($taller);

        foreach (['2026-08-12', '2026-08-19', '2026-08-26'] as $fecha) {
            $trabajo = $this->trabajo($taller, $maquina, $fecha, 'terminada', 400);
            // Un segundo día del mismo pedido, en la misma semana.
            $segundo = $trabajo->replicate(['estado'])->forceFill(['estado' => 'terminada', 'fecha' => date('Y-m-d', strtotime("{$fecha} +1 day"))]);
            $segundo->save();
        }

        $this->assertSame(300, $this->capacidad->panel($taller)->tecnicas[0]->real);
    }

    public function test_el_recuadro_que_habilita_sale_de_lo_que_se_llena(): void
    {
        $habilita = $this->capacidad->queHabilita('Serigrafía', 1, [['Estaciones', '8'], ['Colores por pasada', '8'], ['Área de impresión', '35 × 45 cm'], ['Marcos disponibles', '24']], 7_200);

        $this->assertSame([
            'Técnica de serigrafía disponible en tu catálogo y en tus cotizaciones.',
            'Diseños de hasta 8 en esta técnica.',
            'Arte de hasta 35 × 45 cm por pieza.',
            'Una estación en la agenda con 8 puestos de trabajo.',
            'Suma 7,200 piezas a tu capacidad semanal declarada de serigrafía.',
        ], $habilita);

        $vacio = $this->capacidad->queHabilita('Transfer DTF', 2, [['Estaciones', '']], 0);

        $this->assertSame([
            'Técnica de transfer dtf disponible en tu catálogo y en tus cotizaciones.',
            '2 estaciones para asignar trabajos en paralelo.',
            'Poné piezas por hora y horas por semana para calcular su capacidad.',
        ], $vacio);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $limites
     */
    private function declarar(Taller $taller, string $tecnica, int $declarada, ?int $real, array $limites = []): CapacidadTecnica
    {
        return CapacidadTecnica::query()->create([
            'taller_id' => $taller->getKey(),
            'tecnica_id' => $this->tecnica($tecnica)->getKey(),
            'declarada_piezas_semana' => $declarada,
            'real_piezas_semana' => $real,
            'limites' => $limites,
        ]);
    }

    private function delta(int $declarada, int $real): CapacidadDeTecnica
    {
        return new CapacidadDeTecnica('serigrafia', 'Serigrafía', $declarada, $real, [], 0, []);
    }

    private function contarConsultas(callable $accion, int $esperadas): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();

        $accion();

        $consultas = array_filter(
            DB::getQueryLog(),
            static fn (array $consulta): bool => ! str_contains($consulta['query'], 'set_config') && ! str_starts_with($consulta['query'], 'select set_config'),
        );
        DB::disableQueryLog();

        $this->assertLessThanOrEqual($esperadas + 1, count($consultas), 'Consultas: '.json_encode(array_column($consultas, 'query')));
    }
}
