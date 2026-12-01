<?php

namespace App\Services\Plataforma\Planes;

/**
 * Dinero del diseño: «Q 349» (sin centavos cuando son cero) o «Q 349.50».
 */
final class Quetzales
{
    public static function formato(int $centavos, bool $compacto = true): string
    {
        return 'Q '.number_format($centavos / 100, $compacto && $centavos % 100 === 0 ? 0 : 2);
    }
}
