<?php

namespace Tests\Feature\Reportes;

use App\Enums\EstadoPedido;
use App\Models\Finanzas\Pago;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Programacion;
use App\Models\Ventas\Pedido;
use Database\Seeders\DemoReportesSeeder;
use RuntimeException;

/**
 * El historial de ejemplo de «Mono Branding»: qué siembra, que no toca lo
 * que ya existe y que se puede correr más de una vez. Reloj fijo: 1 de diciembre de 2026.
 */
class DemoReportesSeederTest extends PruebaDeReportes
{
    private Taller $mono;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 12:00:00');
        $this->mono = $this->crearTaller(['nombre' => 'Mono Branding']);

        foreach (['Colegio Belén', 'Cervecería Zona 4', 'Maratón Xela', 'Taller Mecánico Sur', 'Xela Runners', 'Bar La Bodeguita'] as $nombre) {
            $this->cliente($nombre, $this->mono);
        }

        $this->servicio('Playera serigrafía 1 color', 'serigrafia', $this->mono);
        $this->servicio('Gorra bordada', 'bordado', $this->mono);
        $this->servicio('Playera full color DTF', 'dtf', $this->mono);
        $this->maquina('Pulpo automático 8 colores', 40, ['piezas_por_hora' => 180], 'serigrafia', $this->mono);
        $this->maquina('Bordadora 12 cabezas', 40, ['piezas_por_hora' => 45], 'bordado', $this->mono);
        $this->maquina('Plotter DTF 60 cm', 24, ['piezas_por_hora' => 120], 'dtf', $this->mono);

        // Los pedidos que dejó DemoOperacionSeeder: uno entregado hace poco y uno en curso.
        $cliente = $this->cliente('Municipalidad de Mixco', $this->mono);
        $this->venta($cliente, '2026-11-14 15:00:00', 1_800_000);
        $this->entregado($cliente, '2026-12-03 10:00:00', [[null, 1, 500_000]], estado: EstadoPedido::EnProduccion);
        $this->mono->forceFill(['siguiente_numero_pedido' => 1050])->save();
    }

    private function sembrar(): void
    {
        $this->seed(DemoReportesSeeder::class);
    }

    public function test_siembra_pedidos_entregados_de_los_ultimos_cuatro_meses_sin_duplicar_numeros(): void
    {
        $this->sembrar();

        $nuevos = Pedido::query()->where('taller_id', $this->mono->id)->where('numero', '>=', 1050)->get();

        $this->assertGreaterThan(60, $nuevos->count());
        $this->assertSame([EstadoPedido::EntregadoEnTaller], $nuevos->pluck('estado')->unique()->all());
        $this->assertCount(Pedido::query()->where('taller_id', $this->mono->id)->count(), Pedido::query()->where('taller_id', $this->mono->id)->pluck('numero')->unique());
        // Los números siguen después del último y el contador del taller los acompaña.
        $this->assertSame($nuevos->max('numero') + 1, $this->mono->fresh()->siguiente_numero_pedido);
        // Del más antiguo (hace ~4 meses) al de hoy, nunca en el futuro.
        $this->assertTrue($nuevos->min('entregado_at')->lessThan(now()->subDays(100)));
        $this->assertTrue($nuevos->max('entregado_at')->lessThanOrEqualTo(now()));
        // Cada pedido suma lo de sus renglones.
        foreach (Pedido::query()->where('taller_id', $this->mono->id)->where('numero', '>=', 1050)->with('items')->get() as $pedido) {
            $this->assertSame($pedido->total_centavos, $pedido->items->sum(fn ($item): int => $item->cantidad * $item->precio_unitario_centavos));
        }
    }

    public function test_no_toca_los_pedidos_que_ya_existian(): void
    {
        $antes = Pedido::query()->where('taller_id', $this->mono->id)->orderBy('numero')->get(['id', 'numero', 'estado', 'total_centavos', 'entregado_at'])->toArray();

        $this->sembrar();

        $despues = Pedido::query()->where('taller_id', $this->mono->id)->where('numero', '<', 1050)->orderBy('numero')->get(['id', 'numero', 'estado', 'total_centavos', 'entregado_at'])->toArray();
        $this->assertSame($antes, $despues);
    }

    public function test_deja_horas_de_maquina_terminadas_para_el_uso_de_maquinas(): void
    {
        $this->sembrar();

        $horas = Programacion::query()->where('taller_id', $this->mono->id)->selectRaw('estado, sum(horas) as horas')->groupBy('estado')->pluck('horas', 'estado');

        $this->assertSame(['terminada'], $horas->keys()->all());
        $this->assertGreaterThan(100, (int) $horas['terminada']);
    }

    public function test_los_cobros_solo_llegan_hasta_el_mes_anterior_para_no_mover_los_ingresos_de_inicio(): void
    {
        $this->sembrar();

        $cobros = Pago::query()->where('taller_id', $this->mono->id);

        $this->assertGreaterThan(0, $cobros->count());
        $this->assertSame(0, (clone $cobros)->whereDate('fecha', '>=', '2026-11-01')->count());
    }

    public function test_es_idempotente_y_siempre_siembra_lo_mismo(): void
    {
        $this->sembrar();
        $pedidos = Pedido::query()->where('taller_id', $this->mono->id)->count();
        $total = Pedido::query()->where('taller_id', $this->mono->id)->sum('total_centavos');

        $this->sembrar();

        $this->assertSame($pedidos, Pedido::query()->where('taller_id', $this->mono->id)->count());
        $this->assertEquals($total, Pedido::query()->where('taller_id', $this->mono->id)->sum('total_centavos'));
    }

    public function test_sin_el_taller_de_demostracion_no_hace_nada_y_en_produccion_se_niega(): void
    {
        $this->mono->forceFill(['nombre' => 'Otro taller'])->save();
        $antes = Pedido::query()->count();

        $this->sembrar();
        $this->assertSame($antes, Pedido::query()->count());

        $this->app->detectEnvironment(static fn (): string => 'production');
        $this->expectException(RuntimeException::class);

        (new DemoReportesSeeder)->run();
    }
}
