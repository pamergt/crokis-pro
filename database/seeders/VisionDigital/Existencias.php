<?php

namespace Database\Seeders\VisonDigital;

use App\Enums\EstadoDeInsumo;
use App\Services\Inventario\Cantidades;
use Illuminate\Support\Facades\DB;

/**
 * El inventario de cada sucursal con sus movimientos de las últimas semanas.
 * Cada insumo parte de un conteo físico y las entradas y salidas lo llevan, sin
 * bajar nunca de cero, hasta la existencia de hoy: Xela termina con varios
 * insumos por reponer y Villa Nueva con un par.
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
        'Playera blanca algodón talla M' => ['prendas', 'unidades', 100, 2_250, 'Textiles del Sur'],
        'Playera negra algodón talla L' => ['prendas', 'unidades', 80, 2_350, 'Textiles del Sur'],
        'Polo piqué blanco talla M' => ['prendas', 'unidades', 60, 4_800, 'Textiles del Sur'],
        'Gorra 5 paneles negra' => ['prendas', 'unidades', 40, 3_100, 'Gorras GT'],
        'Taza cerámica blanca 11 oz' => ['prendas', 'unidades', 60, 1_150, 'Sublimados GT'],
        'Termo blanco 20 oz sublimable' => ['prendas', 'unidades', 24, 5_200, 'Sublimados GT'],
        'Tinta plastisol blanca' => ['tintas', 'galones', 8, 38_500, 'Insumos Serigráficos'],
        'Tinta plastisol negra' => ['tintas', 'galones', 5, 35_000, 'Insumos Serigráficos'],
        'Base transparente' => ['tintas', 'galones', 4, 29_000, 'Insumos Serigráficos'],
        'Emulsión fotosensible' => ['consumibles', 'litros', 3, 16_500, 'Insumos Serigráficos'],
        'Hilo poliéster negro' => ['hilos', 'conos', 15, 2_600, 'Hilos Centroamérica'],
        'Hilo poliéster blanco' => ['hilos', 'conos', 15, 2_600, 'Hilos Centroamérica'],
        'Estabilizador de bordado' => ['consumibles', 'rollos', 4, 14_500, 'Hilos Centroamérica'],
        'Film DTF 60 cm' => ['films_transfers', 'rollos', 3, 72_000, 'DTF Guate'],
        'Polvo adhesivo DTF' => ['films_transfers', 'kilos', 2, 21_000, 'DTF Guate'],
        'Tinta DTF blanca' => ['tintas', 'litros', 2, 31_000, 'DTF Guate'],
        'Papel de sublimación' => ['consumibles', 'rollos', 2, 39_500, 'Sublimados GT'],
        'Tinta de sublimación CMYK' => ['tintas', 'litros', 3, 42_000, 'Sublimados GT'],
        'Vinil textil blanco' => ['vinil', 'rollos', 2, 48_000, 'Vinilos Zona 9'],
        'Vinil textil negro' => ['vinil', 'rollos', 2, 46_000, 'Vinilos Zona 9'],
        'Vinil reflectivo plata' => ['vinil', 'rollos', 2, 64_000, 'Vinilos Zona 9'],
        'Cinta térmica' => ['consumibles', 'rollos', 5, 5_500, 'Sublimados GT'],
    ];

    /**
     * Qué insumos tiene cada sucursal y cuánto le queda hoy.
     *
     * @var array<string, array<string, int>>
     */
    private const EXISTENCIAS = [
        'zona10' => [
            'Playera blanca algodón talla M' => 260, 'Playera negra algodón talla L' => 190, 'Polo piqué blanco talla M' => 120,
            'Gorra 5 paneles negra' => 110, 'Tinta plastisol blanca' => 22, 'Tinta plastisol negra' => 14, 'Hilo poliéster negro' => 45,
            'Hilo poliéster blanco' => 42, 'Film DTF 60 cm' => 8, 'Polvo adhesivo DTF' => 7, 'Papel de sublimación' => 6,
            'Tinta de sublimación CMYK' => 8, 'Vinil textil blanco' => 6, 'Vinil reflectivo plata' => 5,
        ],
        'mixco' => [
            'Taza cerámica blanca 11 oz' => 240, 'Termo blanco 20 oz sublimable' => 60, 'Papel de sublimación' => 7,
            'Tinta de sublimación CMYK' => 2, 'Vinil textil blanco' => 5, 'Vinil reflectivo plata' => 4, 'Vinil textil negro' => 4,
            'Hilo poliéster negro' => 38, 'Hilo poliéster blanco' => 30, 'Estabilizador de bordado' => 9,
            'Polo piqué blanco talla M' => 90, 'Gorra 5 paneles negra' => 80,
        ],
        'villanueva' => [
            'Playera blanca algodón talla M' => 320, 'Playera negra algodón talla L' => 70, 'Polo piqué blanco talla M' => 150,
            'Tinta plastisol blanca' => 6, 'Tinta plastisol negra' => 12, 'Base transparente' => 7, 'Emulsión fotosensible' => 6,
            'Film DTF 60 cm' => 7, 'Polvo adhesivo DTF' => 5, 'Tinta DTF blanca' => 5, 'Cinta térmica' => 12,
        ],
        'xela' => [
            'Hilo poliéster negro' => 9, 'Hilo poliéster blanco' => 12, 'Gorra 5 paneles negra' => 0, 'Taza cerámica blanca 11 oz' => 35,
            'Polo piqué blanco talla M' => 70, 'Termo blanco 20 oz sublimable' => 30, 'Estabilizador de bordado' => 6,
            'Papel de sublimación' => 4, 'Tinta de sublimación CMYK' => 6, 'Vinil textil blanco' => 4, 'Vinil reflectivo plata' => 3,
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

            $movimiento('salida', $cantidad, $motivo, $motivo === 'consumo_pedido' ? null : ($motivo === 'merma' ? 'Se dañó en producción' : 'Prueba de color para un cliente'), $motivo === 'consumo_pedido' ? $pedido?->id : null, $azar->chance(0.8) ? $personal->gerente : $personal->operarios[0], $dias);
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
