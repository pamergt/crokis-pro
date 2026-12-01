<?php

namespace App\Services\Pedidos;

/**
 * Quetzales como los muestra el diseño: «Q 14,000.00».
 */
final class Moneda
{
    public static function formato(int $centavos): string
    {
        $signo = $centavos < 0 ? '−' : '';
        $absoluto = abs($centavos);

        return $signo.'Q '.number_format(intdiv($absoluto, 100)).'.'.str_pad((string) ($absoluto % 100), 2, '0', STR_PAD_LEFT);
    }
}
