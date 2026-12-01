<?php

namespace App\Services\Clientes;

use App\Models\Seguridad\Usuario;

/**
 * Quién ve dinero en Clientes. Los montos de los pedidos (total gastado,
 * ticket, monto de cada pedido) piden `pedidos.ver_precios`; el saldo
 * pendiente pide `finanzas.ver` (todos los cobros) o `finanzas.ver_propias`
 * (solo los pedidos que la persona creó). Sin permiso, el dato ni se calcula.
 */
final class VisibilidadDeMontos
{
    public const SALDO_DE_TODOS = 'todos';

    public const SALDO_DE_LOS_PROPIOS = 'propios';

    public function montos(Usuario $usuario): bool
    {
        return $usuario->can('pedidos.ver_precios');
    }

    /**
     * @return self::SALDO_DE_TODOS|self::SALDO_DE_LOS_PROPIOS|null
     */
    public function saldos(Usuario $usuario): ?string
    {
        return match (true) {
            $usuario->can('finanzas.ver') => self::SALDO_DE_TODOS,
            $usuario->can('finanzas.ver_propias') => self::SALDO_DE_LOS_PROPIOS,
            default => null,
        };
    }
}
