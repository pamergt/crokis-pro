<?php

namespace App\Services\Produccion;

/**
 * Qué tan llena está una máquina o un día de la agenda: pasa de «Al límite»
 * desde el 85 % de su capacidad y de «Saturado» cuando la supera.
 */
enum CargaNivel
{
    case Normal;
    case AlLimite;
    case Saturado;

    /** Desde esta proporción (0.85 = 85 %) se avisa que está al límite. */
    public const UMBRAL_DE_LIMITE = 0.85;

    public static function de(int $usadas, int $capacidad): self
    {
        if ($capacidad <= 0) {
            return self::Normal;
        }

        $proporcion = $usadas / $capacidad;

        return match (true) {
            $proporcion > 1 => self::Saturado,
            $proporcion >= self::UMBRAL_DE_LIMITE => self::AlLimite,
            default => self::Normal,
        };
    }

    public function etiqueta(): ?string
    {
        return match ($this) {
            self::Normal => null,
            self::AlLimite => 'Al límite',
            self::Saturado => 'Saturado',
        };
    }
}
