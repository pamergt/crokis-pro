<?php

namespace App\Services\Reportes;

use App\Enums\EstadoPedido;
use App\Models\Plataforma\Taller;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Los pedidos completados de un taller: los que se entregaron (`entregado_en_taller`)
 * dentro de un tramo, contados por el instante de la entrega. Es la base de
 * todos los reportes y de la exportación. La consulta lleva el `taller_id`
 * explícito aunque la seguridad por fila ya filtra, y deja fuera los
 * pedidos eliminados.
 */
final class ConsultaDeCompletados
{
    public const ALIAS = 'p';

    /**
     * Pedidos entregados desde `$desde` (inclusive) hasta `$hasta` (exclusive).
     */
    public static function pedidos(Taller $taller, CarbonImmutable $desde, CarbonImmutable $hasta): Builder
    {
        return DB::table('ventas.pedidos as '.self::ALIAS)
            ->where('p.taller_id', $taller->getKey())
            ->whereNull('p.deleted_at')
            ->where('p.estado', EstadoPedido::EntregadoEnTaller->value)
            // Con la zona en el texto, PostgreSQL lo toma como un instante exacto.
            ->where('p.entregado_at', '>=', $desde->toIso8601String())
            ->where('p.entregado_at', '<', $hasta->toIso8601String());
    }

    /**
     * Los pedidos entregados en el periodo.
     */
    public static function delPeriodo(Taller $taller, PeriodoDeReporte $periodo): Builder
    {
        return self::pedidos($taller, $periodo->desde(), $periodo->hasta());
    }

    /**
     * SQL del renglón más grande de un pedido (por monto): de ahí sale su
     * técnica, de modo que cada pedido cuenta en una sola técnica. Usa el
     * alias `p` del pedido.
     */
    public static function renglonPrincipal(): string
    {
        return '(select x.id from ventas.pedido_items x where x.pedido_id = p.id '
            .'order by x.cantidad * coalesce(x.precio_especial_centavos, x.precio_unitario_centavos) desc, x.id limit 1)';
    }
}
