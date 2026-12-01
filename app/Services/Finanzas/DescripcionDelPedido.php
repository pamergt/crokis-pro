<?php

namespace App\Services\Finanzas;

use App\Models\Ventas\Pedido;

/**
 * Qué se vendió, en una línea: «120 camisas cuello redondo». El pedido debe
 * traer cargados sus `items`.
 */
final class DescripcionDelPedido
{
    public static function de(Pedido $pedido): string
    {
        $primero = $pedido->items->first();

        if ($primero === null) {
            return '—';
        }

        $otros = $pedido->items->count() - 1;

        return $primero->cantidad.' '.self::enMinuscula($primero->descripcion).($otros > 0 ? " (+{$otros} más)" : '');
    }

    /**
     * «Camisas» → «camisas», pero «DTF» y «Playeras» de un nombre propio no se tocan.
     */
    private static function enMinuscula(string $texto): string
    {
        if (preg_match('/^\p{Lu}\p{Ll}/u', $texto) !== 1) {
            return $texto;
        }

        return mb_strtolower(mb_substr($texto, 0, 1)).mb_substr($texto, 1);
    }
}
