<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Reglas de contraseña que muestra el diseño: al menos 8 caracteres,
 * una mayúscula y un número.
 */
final class PasswordSegura implements ValidationRule
{
    public const MINIMO = 8;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || mb_strlen($value) < self::MINIMO) {
            $fail('La contraseña debe tener al menos '.self::MINIMO.' caracteres.');

            return;
        }

        if (mb_strlen($value) > 200) {
            $fail('La contraseña es demasiado larga.');

            return;
        }

        if (preg_match('/[A-ZÁÉÍÓÚÑ]/u', $value) !== 1) {
            $fail('La contraseña debe tener al menos una mayúscula.');

            return;
        }

        if (preg_match('/[0-9]/', $value) !== 1) {
            $fail('La contraseña debe tener al menos un número.');
        }
    }
}
