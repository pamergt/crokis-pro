<?php

namespace Database\Seeders\VisionDigital;

use App\Enums\EstadoDeInsumo;
use App\Services\Inventario\Cantidades;
use Illuminate\Support\Facades\DB;

/**
 * El inventario de cada sucursal con sus movimientos de las últimas semanas.
 * Cada insumo parte de un conteo físico y las entradas y salidas lo llevan, sin
 * bajar nunca de cero, hasta la existencia de hoy: Vista Hermosa termina con
 * varios insumos por reponer (y uno agotado) y la planta con un par.
 *
 * Las categorías y unidades son las de las listas cerradas de Crokis (papel, planchas,
 * laminado y demás van en «Consumibles»; el papel se cuenta por resmas o paquetes en
 * «unidades»): sin una categoría propia para papel, el nombre dice cómo viene empacado.
 */
final class Existencias
{
    /** Días atrás del conteo físico con el que arranca el historial. */
    private const DIAS_DEL_CONTEO = 31;

    /**
     * Insumo → categoría, unidad, punto de reorden, costo unitario en centavos y proveedor.
     *
     * @var array<string, array{0: string, 1: string, 2: int, 3: int, 4: string}>
     */
    private const INSUMOS = [
        'Papel bond 75 g carta (resma de 500 hojas)' => ['papel', 'unidades', 40, 2_700, 'Papelera del Centro'],
        'Papel bond 90 g carta (resma de 500 hojas)' => ['papel', 'unidades', 20, 3_600, 'Papelera del Centro'],
        'Papel couché 150 g (paquete de 500 hojas)' => ['papel', 'unidades', 12, 8_900, 'Papelera del Centro'],
        'Papel couché 300 g (paquete de 250 hojas)' => ['papel', 'unidades', 8, 12_500, 'Papelera del Centro'],
        'Cartulina 12 pt (paquete de 250 hojas)' => ['papel', 'unidades', 8, 9_800, 'Papelera del Centro'],
        'Papel fotográfico satinado (paquete de 100 hojas)' => ['papel', 'unidades', 6, 11_000, 'Papelera del Centro'],
        'Papel couché 150 g, pliegos 52 × 74 cm (resma de 500)' => ['papel', 'unidades', 10, 46_000, 'Papelera del Centro'],
        'Cartulina dúplex 350 g (paquete de 100 pliegos)' => ['papel', 'unidades', 5, 24_000, 'Papelera del Centro'],
        'Plancha offset de aluminio 52 × 74 cm' => ['consumibles', 'unidades', 60, 5_800, 'Suministros Gráficos Norte'],
        'Tinta offset negra' => ['tintas', 'kilos', 12, 4_800, 'Suministros Gráficos Norte'],
        'Tinta offset cian' => ['tintas', 'kilos', 8, 5_600, 'Suministros Gráficos Norte'],
        'Tinta offset magenta' => ['tintas', 'kilos', 8, 5_600, 'Suministros Gráficos Norte'],
        'Tinta offset amarilla' => ['tintas', 'kilos', 8, 5_400, 'Suministros Gráficos Norte'],
        'Solución de fuente para offset' => ['consumibles', 'litros', 20, 3_200, 'Suministros Gráficos Norte'],
        'Tóner negro' => ['tintas', 'unidades', 4, 38_000, 'Tóner y Más'],
        'Tóner cian' => ['tintas', 'unidades', 3, 42_000, 'Tóner y Más'],
        'Tóner magenta' => ['tintas', 'unidades', 3, 42_000, 'Tóner y Más'],
        'Tóner amarillo' => ['tintas', 'unidades', 3, 42_000, 'Tóner y Más'],
        'Tinta para plotter CMYK' => ['tintas', 'litros', 4, 31_000, 'Suministros Gráficos Norte'],
        'Tinta UV para impresora de cama plana' => ['tintas', 'litros', 3, 78_000, 'Suministros Gráficos Norte'],
        'Película de laminado mate 65 cm × 100 m' => ['films_transfers', 'rollos', 3, 29_000, 'Acabados Gráficos'],
        'Película de laminado brillante 65 cm × 100 m' => ['films_transfers', 'rollos', 3, 27_500, 'Acabados Gráficos'],
        'Foil dorado 64 cm × 120 m' => ['films_transfers', 'rollos', 3, 18_500, 'Acabados Gráficos'],
        'Foil holográfico 64 cm × 120 m' => ['films_transfers', 'rollos', 2, 24_000, 'Acabados Gráficos'],
        'Vinil adhesivo blanco 1.22 m × 50 m' => ['vinil', 'rollos', 3, 52_000, 'Rotulación y Vinil'],
        'Lona front 13 oz 1.60 m × 50 m' => ['consumibles', 'rollos', 2, 135_000, 'Rotulación y Vinil'],
        'PVC blanco 0.76 mm (paquete de 100)' => ['consumibles', 'unidades', 4, 14_500, 'Acabados Gráficos'],
        'Pegamento hotmelt para encuadernar' => ['consumibles', 'kilos', 5, 6_500, 'Acabados Gráficos'],
        'Anillos plásticos para encuadernar (caja de 100)' => ['consumibles', 'unidades', 4, 4_200, 'Acabados Gráficos'],
    ];

    /**
     * Qué insumos tiene cada sucursal y cuánto le queda hoy.
     *
     * @var array<string, array<string, int>>
     */
    private const EXISTENCIAS = [
        'planta' => [
            'Papel couché 150 g, pliegos 52 × 74 cm (resma de 500)' => 22, 'Cartulina dúplex 350 g (paquete de 100 pliegos)' => 4, 'Papel couché 150 g (paquete de 500 hojas)' => 26,
            'Papel couché 300 g (paquete de 250 hojas)' => 14, 'Plancha offset de aluminio 52 × 74 cm' => 140, 'Tinta offset negra' => 30, 'Tinta offset cian' => 18,
            'Tinta offset magenta' => 5, 'Tinta offset amarilla' => 16, 'Solución de fuente para offset' => 42, 'Película de laminado mate 65 cm × 100 m' => 8,
            'Foil dorado 64 cm × 120 m' => 7, 'Foil holográfico 64 cm × 120 m' => 4, 'Vinil adhesivo blanco 1.22 m × 50 m' => 6, 'Lona front 13 oz 1.60 m × 50 m' => 5,
            'Tinta para plotter CMYK' => 9, 'Tinta UV para impresora de cama plana' => 8,
        ],
        'majadas' => [
            'Papel bond 75 g carta (resma de 500 hojas)' => 120, 'Papel bond 90 g carta (resma de 500 hojas)' => 48, 'Papel couché 150 g (paquete de 500 hojas)' => 34,
            'Papel couché 300 g (paquete de 250 hojas)' => 18, 'Cartulina 12 pt (paquete de 250 hojas)' => 22, 'Papel fotográfico satinado (paquete de 100 hojas)' => 16,
            'Tóner negro' => 10, 'Tóner cian' => 7, 'Tóner magenta' => 7, 'Tóner amarillo' => 7, 'Película de laminado mate 65 cm × 100 m' => 6,
            'PVC blanco 0.76 mm (paquete de 100)' => 9, 'Pegamento hotmelt para encuadernar' => 12,
        ],
        'cayala' => [
            'Papel bond 75 g carta (resma de 500 hojas)' => 95, 'Papel bond 90 g carta (resma de 500 hojas)' => 40, 'Papel couché 150 g (paquete de 500 hojas)' => 30,
            'Cartulina 12 pt (paquete de 250 hojas)' => 20, 'Papel fotográfico satinado (paquete de 100 hojas)' => 22, 'Tóner negro' => 8, 'Tóner cian' => 6,
            'Tóner magenta' => 6, 'Tóner amarillo' => 5, 'Película de laminado brillante 65 cm × 100 m' => 5, 'Anillos plásticos para encuadernar (caja de 100)' => 10,
        ],
        'vistahermosa' => [
            'Papel bond 75 g carta (resma de 500 hojas)' => 55, 'Papel bond 90 g carta (resma de 500 hojas)' => 26, 'Papel couché 150 g (paquete de 500 hojas)' => 8,
            'Cartulina 12 pt (paquete de 250 hojas)' => 0, 'Papel fotográfico satinado (paquete de 100 hojas)' => 6, 'Tóner negro' => 6, 'Tóner cian' => 2,
            'Tóner magenta' => 4, 'Tóner amarillo' => 4, 'Película de laminado mate 65 cm × 100 m' => 4,
        ],
    ];

    /**
     * Siembra insumos y movimientos y deja en `$plaza->insumosPorReponer` los que están en su punto de reorden o por debajo.
     */
    public function sembrar(Plaza $plaza): void
    {
        $tallerId = $plaza->taller->getKey();
        $azar = $plaza->azar;
        $ahora = $plaza->ahora->toIso8601String();
        $antiguedad = $plaza->hoy()->subDays(120)->toIso8601String();

        $filas = [];

        foreach (self::EXISTENCIAS[$plaza->sucursal->clave] as $nombre => $existencia) {
            [$categoria, $unidad, $reorden, $costo, $proveedor] = self::INSUMOS[$nombre];

            $filas[] = [
                'taller_id' => $tallerId,
                'nombre' => $nombre,
                'categoria' => $categoria,
                'unidad' => $unidad,
                'existencia' => Cantidades::adecimal($existencia * 100),
                'punto_reorden' => Cantidades::adecimal($reorden * 100),
                'costo_unitario_centavos' => $costo,
                'proveedor' => $proveedor,
                'avisar_reorden' => true,
                'created_at' => $antiguedad,
                'updated_at' => $ahora,
            ];
        }

        DB::table('inventario.insumos')->insert($filas);

        $insumos = DB::table('inventario.insumos')->where('taller_id', $tallerId)->get()->keyBy('nombre');
        $movimientos = [];

        foreach (self::EXISTENCIAS[$plaza->sucursal->clave] as $nombre => $existencia) {
            $insumo = $insumos[$nombre];
            $reorden = self::INSUMOS[$nombre][2];

            foreach ($this->historial($plaza, (int) $insumo->id, $nombre, $existencia, $reorden, (int) $insumo->costo_unitario_centavos) as $movimiento) {
                $movimientos[] = $movimiento;
            }

            if (EstadoDeInsumo::de($existencia, $reorden) !== EstadoDeInsumo::Ok) {
                $plaza->insumosPorReponer[] = [
                    'uuid' => $insumo->uuid,
                    'nombre' => $nombre,
                    'existencia' => $existencia,
                    'reorden' => $reorden,
                    'unidad' => self::INSUMOS[$nombre][1],
                ];
            }
        }

        foreach (array_chunk($movimientos, 400) as $lote) {
            DB::table('inventario.movimientos')->insert($lote);
        }
    }

    /**
     * El conteo del principio y las entradas y salidas que llevan al insumo a su existencia de hoy.
     * Lo último que se anota ajusta la diferencia, así termina justo en `$existencia`.
     *
     * @return list<array<string, mixed>>
     */
    private function historial(Plaza $plaza, int $insumoId, string $nombre, int $existencia, int $reorden, int $costo): array
    {
        $azar = $plaza->azar;
        $personal = $plaza->personal;
        $recientes = array_values(array_filter(
            $plaza->pedidos,
            fn (PedidoSembrado $pedido): bool => in_array($pedido->estado, ['en_produccion', 'listo', 'listo_para_entregar', 'entregado_en_taller'], true)
                && $pedido->creado >= $plaza->hoy()->subDays(self::DIAS_DEL_CONTEO),
        ));

        $inicial = max($existencia * 5 / 4, $reorden * 2.5);
        $inicial = (int) ceil($inicial);
        $actual = $inicial;
        $filas = [];

        $movimiento = function (string $tipo, int $cantidad, string $motivo, ?string $nota, ?int $pedidoId, int $quien, int $dias) use (&$actual, $plaza, $insumoId, $costo, &$filas): void {
            $actual = match ($tipo) {
                'entrada' => $actual + $cantidad,
                'salida' => $actual - $cantidad,
                default => $cantidad,
            };

            $filas[] = [
                'taller_id' => $plaza->taller->getKey(),
                'insumo_id' => $insumoId,
                'tipo' => $tipo,
                'cantidad' => Cantidades::adecimal($cantidad * 100),
                'existencia_resultante' => Cantidades::adecimal($actual * 100),
                'motivo' => $motivo,
                'nota' => $nota,
                'costo_centavos' => $tipo === 'ajuste' ? null : Cantidades::costo($cantidad * 100, $costo),
                'pedido_id' => $pedidoId,
                'usuario_id' => $quien,
                'ocurrido_at' => $plaza->hoy()->subDays($dias)->setTime(9 + $dias % 7, 15)->toIso8601String(),
            ];
        };

        $movimiento('ajuste', $inicial, 'conteo_fisico', null, null, $personal->gerente, self::DIAS_DEL_CONTEO);

        $pasos = $azar->entre(3, 5);
        $dias = self::DIAS_DEL_CONTEO - 2;

        for ($i = 0; $i < $pasos; $i++) {
            $dias -= $azar->entre(2, max(2, intdiv(self::DIAS_DEL_CONTEO, $pasos + 1)));
            $dias = max(3, $dias);

            if ($azar->chance(0.3)) {
                $movimiento('entrada', max(1, (int) round(max($existencia, $reorden * 2) * $azar->entre(20, 50) / 100)), 'compra', 'Factura '.$azar->entre(8_000, 9_999), null, $personal->direccion, $dias);

                continue;
            }

            $cantidad = min($actual, max(1, (int) round($actual * $azar->entre(5, 25) / 100)));
            $pedido = $recientes === [] ? null : $azar->uno($recientes);
            $motivo = match (true) {
                $azar->chance(0.12) => 'merma',
                $azar->chance(0.06) => 'muestra',
                default => 'consumo_pedido',
            };

            $movimiento('salida', $cantidad, $motivo, $motivo === 'consumo_pedido' ? null : ($motivo === 'merma' ? 'Merma del ajuste y la producción' : 'Prueba de color para un cliente'), $motivo === 'consumo_pedido' ? $pedido?->id : null, $azar->chance(0.8) ? $personal->gerente : $personal->operarios[0], $dias);
        }

        // Lo que falta (o sobra) para llegar a la existencia de hoy se anota al final.
        $diferencia = $existencia - $actual;

        if ($diferencia < 0) {
            $pedido = $recientes === [] ? null : $azar->uno($recientes);
            $movimiento('salida', -$diferencia, 'consumo_pedido', null, $pedido?->id, $personal->gerente, 1);
        } elseif ($diferencia > 0) {
            $movimiento('entrada', $diferencia, 'compra', 'Factura '.$azar->entre(8_000, 9_999), null, $personal->direccion, 2);
        }

        return $filas;
    }
}
