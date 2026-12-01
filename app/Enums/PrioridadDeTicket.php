<?php

namespace App\Enums;

/**
 * Qué tan urgente es un ticket. La fija el equipo de Crokis; un ticket nuevo
 * del taller entra con prioridad media.
 */
enum PrioridadDeTicket: string
{
    case Alta = 'alta';
    case Media = 'media';
    case Baja = 'baja';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Alta => 'Alta',
            self::Media => 'Media',
            self::Baja => 'Baja',
        };
    }

    /**
     * Colores de la píldora de prioridad y de la barra que la marca en la bandeja.
     *
     * @return array{bg: string, fg: string, barra: string}
     */
    public function colores(): array
    {
        [$bg, $fg, $barra] = match ($this) {
            self::Alta => ['#FFF0EC', '#C4462A', '#FF5A3C'],
            self::Media => ['#FEF7EA', '#A5690A', '#F3A712'],
            self::Baja => ['#F4F8F8', '#3F5B60', '#8FA3A6'],
        };

        return ['bg' => $bg, 'fg' => $fg, 'barra' => $barra];
    }
}
