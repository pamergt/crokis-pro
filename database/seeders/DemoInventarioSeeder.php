<?php

namespace Database\Seeders;

use App\Enums\MotivoDeMovimiento;
use App\Enums\TipoDeMovimiento;
use App\Models\Inventario\Insumo;
use App\Models\Inventario\Movimiento;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Inventario\Cantidades;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Inventario de «Mono Branding» con los datos del prototipo de Inventario:
 * los 16 insumos, con las existencias de su estado de alertas (cinco bajos y
 * uno agotado; la tinta blanca plastisol queda en 3 de 20 galones), y los
 * movimientos recientes de cada uno.
 *
 * Completa lo que dejó DemoOperacionSeeder: los insumos que ya existen se
 * buscan por nombre y se ajustan, los que faltan se crean. Los movimientos se
 * calculan hacia atrás para que cada insumo termine justo en su existencia:
 * parte de un conteo físico y le aplica las entradas y salidas de la lista.
 *
 * Es idempotente: si el taller ya tiene movimientos no hace nada. La consola
 * corre con ámbito de plataforma, por eso cada fila lleva su `taller_id`.
 */
class DemoInventarioSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    /** Días atrás del conteo físico con el que arranca el historial de cada insumo. */
    private const DIAS_DEL_CONTEO = 31;

    /**
     * Cada insumo: nombre, categoría, unidad, existencia, punto de reorden,
     * costo unitario en centavos y proveedor.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int, 6: string}>
     */
    private const INSUMOS = [
        ['Playera blanca algodón talla M', 'prendas', 'unidades', 240, 100, 2_250, 'Textiles del Sur'],
        ['Playera negra algodón talla L', 'prendas', 'unidades', 62, 80, 2_350, 'Textiles del Sur'],
        ['Gorra 5 paneles negra', 'prendas', 'unidades', 0, 40, 3_100, 'Gorras GT'],
        ['Polo piqué blanco talla M', 'prendas', 'unidades', 118, 60, 4_800, 'Textiles del Sur'],
        ['Tinta blanca plastisol', 'tintas', 'galones', 3, 20, 38_500, 'Insumos Serigráficos'],
        ['Tinta plastisol negra', 'tintas', 'galones', 9, 5, 35_000, 'Insumos Serigráficos'],
        ['Base transparente', 'tintas', 'galones', 6, 4, 29_000, 'Insumos Serigráficos'],
        ['Hilo poliéster negro', 'hilos', 'conos', 34, 15, 2_600, 'Hilos Centroamérica'],
        ['Hilo poliéster blanco', 'hilos', 'conos', 9, 15, 2_600, 'Hilos Centroamérica'],
        ['Film DTF 60 cm', 'films_transfers', 'rollos', 1, 3, 72_000, 'DTF Guate'],
        ['Polvo adhesivo DTF', 'films_transfers', 'kilos', 6, 2, 21_000, 'DTF Guate'],
        ['Vinil textil blanco', 'vinil', 'rollos', 4, 2, 48_000, 'Vinilos Zona 9'],
        ['Vinil reflectivo plata', 'vinil', 'rollos', 1, 2, 64_000, 'Vinilos Zona 9'],
        ['Emulsión fotosensible', 'consumibles', 'litros', 5, 3, 16_500, 'Insumos Serigráficos'],
        ['Papel de sublimación', 'consumibles', 'rollos', 3, 2, 39_500, 'Sublimados GT'],
        ['Cinta térmica', 'consumibles', 'rollos', 11, 5, 5_500, 'Sublimados GT'],
    ];

    /**
     * Lo que pasó con cada insumo después del conteo, del más antiguo al más
     * reciente: tipo, cantidad, motivo, nota, número de pedido, quién y cuántos
     * días atrás. Si el pedido no existe en el taller, su número queda en la nota.
     *
     * @var array<string, list<array{0: string, 1: int, 2: string, 3: string|null, 4: int|null, 5: string, 6: int}>>
     */
    private const MOVIMIENTOS = [
        'Playera blanca algodón talla M' => [
            ['entrada', 120, 'compra', 'Factura 8812', null, 'paolo', 14],
            ['salida', 80, 'consumo_pedido', null, 1042, 'luis', 9],
            ['salida', 5, 'muestra', 'Mockup de cervecería', null, 'luis', 4],
        ],
        'Playera negra algodón talla L' => [
            ['entrada', 60, 'compra', 'Factura 8790', null, 'paolo', 20],
            ['salida', 90, 'consumo_pedido', null, 1038, 'luis', 7],
            ['salida', 3, 'merma', null, null, 'luis', 2],
        ],
        'Gorra 5 paneles negra' => [
            ['entrada', 48, 'compra', 'Factura 8802', null, 'paolo', 18],
            ['salida', 96, 'consumo_pedido', null, 1041, 'luis', 5],
        ],
        'Polo piqué blanco talla M' => [
            ['entrada', 60, 'compra', 'Factura 8841', null, 'paolo', 10],
            ['salida', 12, 'consumo_pedido', null, 1040, 'luis', 6],
        ],
        'Tinta blanca plastisol' => [
            ['entrada', 6, 'compra', 'Factura 8841', null, 'paolo', 11],
            ['salida', 2, 'consumo_pedido', null, 1042, 'luis', 8],
            ['salida', 1, 'merma', null, null, 'luis', 8],
            ['salida', 4, 'consumo_pedido', null, 1039, 'luis', 5],
            ['salida', 2, 'consumo_pedido', null, 1041, 'marta', 1],
        ],
        'Tinta plastisol negra' => [
            ['entrada', 6, 'compra', 'Factura 8795', null, 'paolo', 16],
            ['salida', 2, 'consumo_pedido', null, 1042, 'luis', 8],
            ['salida', 3, 'consumo_pedido', null, 1040, 'luis', 6],
        ],
        'Base transparente' => [
            ['salida', 2, 'muestra', 'Prueba de color', null, 'luis', 12],
        ],
        'Hilo poliéster negro' => [
            ['entrada', 20, 'compra', 'Factura 8770', null, 'paolo', 25],
            ['salida', 26, 'consumo_pedido', null, 1038, 'luis', 7],
        ],
        'Hilo poliéster blanco' => [
            ['salida', 20, 'consumo_pedido', null, 1040, 'luis', 6],
            ['salida', 9, 'consumo_pedido', null, 1041, 'luis', 2],
        ],
        'Film DTF 60 cm' => [
            ['entrada', 4, 'compra', 'Factura 8801', null, 'paolo', 19],
            ['salida', 5, 'consumo_pedido', null, 1036, 'luis', 3],
        ],
        'Polvo adhesivo DTF' => [
            ['salida', 2, 'consumo_pedido', null, 1037, 'luis', 4],
        ],
        'Vinil textil blanco' => [
            ['salida', 1, 'consumo_pedido', null, 1043, 'luis', 3],
        ],
        'Vinil reflectivo plata' => [
            ['salida', 3, 'consumo_pedido', null, 1041, 'luis', 3],
        ],
        'Emulsión fotosensible' => [
            ['salida', 2, 'merma', 'Se secó en la pantalla', null, 'luis', 15],
            ['salida', 1, 'consumo_pedido', null, 1039, 'luis', 5],
        ],
        'Papel de sublimación' => [
            ['salida', 2, 'consumo_pedido', null, 1039, 'luis', 5],
        ],
        'Cinta térmica' => [
            ['salida', 1, 'merma', null, null, 'luis', 9],
        ],
    ];

    /** Quién hizo cada movimiento: clave corta → correo de la demostración. */
    private const PERSONAS = [
        'paolo' => 'paolo@monobranding.gt',
        'luis' => 'luis@monobranding.gt',
        'marta' => 'marta@monobranding.gt',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoInventarioSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();

        if ($taller === null || Movimiento::query()->where('taller_id', $taller->getKey())->exists()) {
            return;
        }

        DB::transaction(function () use ($taller): void {
            $personas = Usuario::query()->whereIn('correo', array_values(self::PERSONAS))->pluck('id', 'correo');
            $pedidos = Pedido::query()->where('taller_id', $taller->getKey())->pluck('id', 'numero');
            $hoy = CarbonImmutable::now();

            foreach (self::INSUMOS as [$nombre, $categoria, $unidad, $existencia, $reorden, $costo, $proveedor]) {
                $insumo = Insumo::query()
                    ->where('taller_id', $taller->getKey())
                    ->whereRaw('lower(nombre) = lower(?)', [$nombre])
                    ->first() ?? new Insumo(['taller_id' => $taller->getKey(), 'nombre' => $nombre]);

                $insumo->fill([
                    'categoria' => $categoria,
                    'unidad' => $unidad,
                    'existencia' => $existencia,
                    'punto_reorden' => $reorden,
                    'costo_unitario_centavos' => $costo,
                    'proveedor' => $proveedor,
                    'avisar_reorden' => true,
                ])->save();

                $this->historial($insumo, $personas->all(), $pedidos->all(), $hoy);
            }
        });
    }

    /**
     * El conteo con el que arranca el insumo y los movimientos que lo llevan a su existencia.
     *
     * @param  array<string, int>  $personas  correo → id
     * @param  array<int, int>  $pedidos  número → id
     */
    private function historial(Insumo $insumo, array $personas, array $pedidos, CarbonImmutable $hoy): void
    {
        $pasos = self::MOVIMIENTOS[$insumo->nombre] ?? [];
        $final = Cantidades::acentesimas($insumo->existencia);

        // Lo contado al principio es lo que falta para que, con los pasos, termine en la existencia.
        $existencia = $final;

        foreach ($pasos as [$tipo, $cantidad]) {
            $existencia -= $tipo === 'entrada' ? $cantidad * 100 : -$cantidad * 100;
        }

        $this->movimiento(
            $insumo, TipoDeMovimiento::Ajuste, $existencia, $existencia, MotivoDeMovimiento::ConteoFisico, null, null,
            $personas[self::PERSONAS['paolo']] ?? null, $hoy->subDays(self::DIAS_DEL_CONTEO)->setTime(9, 0),
        );

        foreach ($pasos as [$tipo, $cantidad, $motivo, $nota, $numeroDePedido, $quien, $dias]) {
            $tipo = TipoDeMovimiento::from($tipo);
            $existencia = $tipo->aplicar($existencia, $cantidad * 100);

            $pedidoId = $numeroDePedido !== null ? ($pedidos[$numeroDePedido] ?? null) : null;
            // Sin el pedido en la base, su número queda como referencia.
            $nota ??= $numeroDePedido !== null && $pedidoId === null ? 'PD-'.$numeroDePedido : null;

            $this->movimiento(
                $insumo, $tipo, $cantidad * 100, $existencia, MotivoDeMovimiento::from($motivo), $nota, $pedidoId,
                $personas[self::PERSONAS[$quien]] ?? null, $hoy->subDays($dias)->setTime(10 + $dias % 6, 15),
            );
        }
    }

    private function movimiento(
        Insumo $insumo,
        TipoDeMovimiento $tipo,
        int $cantidad,
        int $resultante,
        MotivoDeMovimiento $motivo,
        ?string $nota,
        ?int $pedidoId,
        ?int $usuarioId,
        CarbonImmutable $cuando,
    ): void {
        if ($resultante < 0) {
            throw new RuntimeException("El historial de «{$insumo->nombre}» deja la existencia en negativo.");
        }

        Movimiento::query()->create([
            'taller_id' => $insumo->taller_id,
            'insumo_id' => $insumo->getKey(),
            'tipo' => $tipo,
            'cantidad' => Cantidades::adecimal($cantidad),
            'existencia_resultante' => Cantidades::adecimal($resultante),
            'motivo' => $motivo,
            'nota' => $nota,
            'costo_centavos' => $tipo === TipoDeMovimiento::Ajuste ? null : Cantidades::costo($cantidad, $insumo->costo_unitario_centavos),
            'pedido_id' => $pedidoId,
            'usuario_id' => $usuarioId,
            'ocurrido_at' => $cuando,
        ]);
    }
}
