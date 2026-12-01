<?php

namespace App\Services\Finanzas;

/**
 * Quetzales como los muestra el diseño. Los montos se guardan en centavos.
 */
final class Quetzal
{
    /**
     * Con centavos: «Q 14,000.00».
     */
    public static function exacto(int $centavos): string
    {
        $absoluto = abs($centavos);

        return ($centavos < 0 ? '−' : '').'Q '.number_format(intdiv($absoluto, 100)).'.'.str_pad((string) ($absoluto % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Para cifras grandes: «Q 52,320», y con centavos solo si los hay.
     */
    public static function compacto(int $centavos): string
    {
        return $centavos % 100 === 0 ? ($centavos < 0 ? '−' : '').'Q '.number_format(intdiv(abs($centavos), 100)) : self::exacto($centavos);
    }
}
