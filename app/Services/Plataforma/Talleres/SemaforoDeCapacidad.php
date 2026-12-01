<?php

namespace App\Services\Plataforma\Talleres;

/**
 * Qué tan cargado está un taller esta semana: del 90% de su capacidad en
 * adelante está saturado; del 75% al 90%, ajustado.
 */
enum SemaforoDeCapacidad: string
{
    case Saturado = 'saturado';
    case Ajustado = 'ajustado';
    case ConMargen = 'margen';

    public const UMBRAL_SATURADO = 90;

    public const UMBRAL_AJUSTADO = 75;

    public static function paraPorcentaje(int $porcentaje): self
    {
        return match (true) {
            $porcentaje >= self::UMBRAL_SATURADO => self::Saturado,
            $porcentaje >= self::UMBRAL_AJUSTADO => self::Ajustado,
            default => self::ConMargen,
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Saturado => 'Saturado',
            self::Ajustado => 'Ajustado',
            self::ConMargen => 'Con margen',
        };
    }

    /**
     * Clases de la píldora junto al nombre del taller.
     */
    public function pildora(): string
    {
        return match ($this) {
            self::Saturado => 'bg-coral-suave text-coral-fuerte',
            self::Ajustado => 'bg-ambar-suave text-ambar-fuerte',
            self::ConMargen => 'bg-exito-suave text-exito',
        };
    }

    /**
     * Clases de la tarjeta del taller.
     */
    public function tarjeta(): string
    {
        return match ($this) {
            self::Saturado => 'bg-[#FFFAF8] border-coral-borde',
            self::Ajustado => 'bg-white border-ambar-borde',
            self::ConMargen => 'bg-white border-borde',
        };
    }

    /**
     * Color del porcentaje grande.
     */
    public function porcentaje(): string
    {
        return match ($this) {
            self::Saturado => 'text-coral-fuerte',
            self::Ajustado => 'text-ambar-fuerte',
            self::ConMargen => 'text-exito',
        };
    }

    /**
     * Color de la barra de uso.
     */
    public function barra(): string
    {
        return match ($this) {
            self::Saturado => 'bg-coral',
            self::Ajustado => 'bg-ambar',
            self::ConMargen => 'bg-exito',
        };
    }
}
