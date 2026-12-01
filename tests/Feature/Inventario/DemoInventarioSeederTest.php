<?php

namespace Tests\Feature\Inventario;

use App\Enums\EstadoDeInsumo;
use App\Models\Inventario\Insumo;
use App\Models\Inventario\Movimiento;
use Database\Seeders\DemoInventarioSeeder;
use Tests\TestCase;

/**
 * La semilla de demostración deja el inventario del prototipo con historiales
 * que cuadran con la existencia de cada insumo.
 */
class DemoInventarioSeederTest extends TestCase
{
    use CreaInventario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taller = $this->crearTaller(['nombre' => 'Mono Branding']);
    }

    public function test_siembra_los_dieciseis_insumos_del_prototipo_con_cinco_bajos_y_un_agotado(): void
    {
        $this->seed(DemoInventarioSeeder::class);

        $insumos = Insumo::query()->get();

        $this->assertCount(16, $insumos);
        $this->assertSame(1, $insumos->filter(fn (Insumo $insumo): bool => $insumo->estado() === EstadoDeInsumo::Agotado)->count());
        $this->assertSame(5, $insumos->filter(fn (Insumo $insumo): bool => $insumo->estado() === EstadoDeInsumo::Bajo)->count());

        $tinta = $insumos->firstWhere('nombre', 'Tinta blanca plastisol');
        $this->assertSame('3 de 20 galones', $tinta->nivel());
    }

    public function test_cada_historial_termina_en_la_existencia_del_insumo_sin_pasar_por_negativos(): void
    {
        $this->seed(DemoInventarioSeeder::class);

        foreach (Insumo::query()->get() as $insumo) {
            $movimientos = Movimiento::query()->where('insumo_id', $insumo->id)->orderBy('id')->get();

            $this->assertNotEmpty($movimientos, $insumo->nombre);
            $this->assertSame('ajuste', $movimientos->first()->tipo->value, "{$insumo->nombre} arranca con un conteo.");
            $this->assertEquals($insumo->existencia, $movimientos->last()->existencia_resultante, $insumo->nombre);
            $this->assertSame($movimientos->sortBy('ocurrido_at')->pluck('id')->all(), $movimientos->pluck('id')->all(), "{$insumo->nombre} va en orden.");

            $existencia = null;

            foreach ($movimientos as $movimiento) {
                $existencia = $movimiento->tipo->aplicar((int) round(($existencia ?? 0) * 100), (int) round($movimiento->cantidad * 100)) / 100;
                $this->assertEquals($existencia, $movimiento->existencia_resultante, "{$insumo->nombre}: lo que dice cada fila cuadra con el movimiento.");
                $this->assertGreaterThanOrEqual(0, $existencia);
            }
        }
    }

    public function test_es_idempotente_y_completa_lo_que_ya_habia(): void
    {
        $this->insumo(nombre: 'tinta blanca plastisol', existencia: 99, reorden: 1);

        $this->seed(DemoInventarioSeeder::class);
        $movimientos = Movimiento::query()->count();
        $this->seed(DemoInventarioSeeder::class);

        $this->assertSame(16, Insumo::query()->count(), 'El insumo que ya existía se ajusta, no se duplica.');
        $this->assertSame($movimientos, Movimiento::query()->count());
        $this->assertSame(3.0, Insumo::query()->where('nombre', 'tinta blanca plastisol')->sole()->existencia);
    }

    public function test_sin_el_taller_de_demostracion_no_hace_nada(): void
    {
        $this->taller->forceFill(['nombre' => 'Otro taller'])->save();

        $this->seed(DemoInventarioSeeder::class);

        $this->assertSame(0, Insumo::query()->count());
    }
}
