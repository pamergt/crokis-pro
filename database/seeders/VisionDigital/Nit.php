<?php

namespace Database\Seeders\VisionDigital;

/**
 * NIT de prueba con dígito verificador válido (módulo 11, «K» cuando da 10).
 * Son números inventados al azar: no corresponden a ninguna persona ni empresa.
 */
final class Nit
{
    public static function nuevo(Azar $azar): string
    {
        $base = (string) $azar->entre(100_000, 9_999_999);

        return $base.'-'.self::verificador($base);
    }

    public static function verificador(string $base): string
    {
        $suma = 0;
        $peso = strlen($base) + 1;

        foreach (str_split($base) as $digito) {
            $suma += (int) $digito * $peso--;
        }

        $resto = (11 - ($suma % 11)) % 11;

        return $resto === 10 ? 'K' : (string) $resto;
    }

    public static function esValido(string $nit): bool
    {
        [$base, $verificador] = array_pad(explode('-', strtoupper($nit), 2), 2, '');

        return $base !== '' && ctype_digit($base) && self::verificador($base) === $verificador;
    }
}
