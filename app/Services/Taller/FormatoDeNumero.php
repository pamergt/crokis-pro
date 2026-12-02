<?php

namespace App\Services\Taller;

/**
 * Cómo escribe el taller sus números («1,234.56», «1.234,56» o «1 234.56»),
 * para los mensajes que arma el sistema. El dinero se guarda en centavos
 * enteros; acá solo se presenta.
 */
final class FormatoDeNumero
{
    /**
     * @param  string  $formato  una de `ConfiguracionDelTaller::FORMATOS_NUMERO`; otra cosa cae al estándar
     */
    public function quetzales(int $centavos, string $formato): string
    {
        [$decimal, $miles] = match ($formato) {
            '1.234,56' => [',', '.'],
            '1 234.56' => ['.', ' '],
            default => ['.', ','],
        };

        $signo = $centavos < 0 ? '-' : '';
        $absoluto = abs($centavos);

        return 'Q '.$signo.number_format(intdiv($absoluto, 100), 0, '', $miles).$decimal.str_pad((string) ($absoluto % 100), 2, '0', STR_PAD_LEFT);
    }
}
