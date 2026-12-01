<?php

namespace App\Services\Inventario;

/**
 * Cantidades de inventario: texto que escribe la persona ↔ centésimas.
 *
 * La existencia tiene hasta dos decimales (2.5 galones). Para sumar y comparar
 * sin errores de coma flotante las cuentas se hacen en centésimas enteras: 2.5
 * son 250. La columna guarda el decimal, que sale de `adecimal()`.
 */
final class Cantidades
{
    /** Lo máximo que cabe en una existencia: 9,999,999.99. */
    public const MAXIMO = 999_999_999;

    /**
     * «12», «2.5», «1,250.75» → centésimas. Nulo si no es una cantidad válida
     * (letras, más de dos decimales, negativos, demasiado grande).
     */
    public static function leer(string $texto): ?int
    {
        $texto = str_replace([',', ' '], '', trim($texto));

        if (preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?$/', $texto, $partes) !== 1) {
            return null;
        }

        return (int) $partes[1] * 100 + (int) str_pad($partes[2] ?? '', 2, '0');
    }

    /**
     * Lo que dice la columna (decimal de dos cifras) → centésimas.
     */
    public static function acentesimas(float $cantidad): int
    {
        return (int) round($cantidad * 100);
    }

    /**
     * Centésimas → el decimal que se guarda: 250 → «2.50».
     */
    public static function adecimal(int $centesimas): string
    {
        $signo = $centesimas < 0 ? '-' : '';
        $centesimas = abs($centesimas);

        return sprintf('%s%d.%02d', $signo, intdiv($centesimas, 100), $centesimas % 100);
    }

    /**
     * Como se lee en pantalla, sin ceros de sobra: 1250 → «1,250»; 2.5 → «2.5».
     */
    public static function formato(float $cantidad): string
    {
        return rtrim(rtrim(number_format($cantidad, 2), '0'), '.');
    }

    /**
     * Lo que valen `$centesimas` de algo que cuesta `$costoUnitarioCentavos` la unidad, en centavos.
     */
    public static function costo(int $centesimas, int $costoUnitarioCentavos): int
    {
        return (int) round($centesimas * $costoUnitarioCentavos / 100);
    }
}
