<?php

namespace App\Services\Clientes;

/**
 * Quetzales para pantalla: los centavos se guardan enteros y acá solo se muestran.
 */
final class FormatoDeDinero
{
    /**
     * Sin decimales, para totales y saldos: Q 128,400.
     */
    public static function entero(int $centavos): string
    {
        return 'Q '.number_format($centavos / 100);
    }

    /**
     * Con centavos, para precios y montos de un pedido: Q 14,000.00.
     */
    public static function exacto(int $centavos): string
    {
        return 'Q '.number_format($centavos / 100, 2);
    }
}
