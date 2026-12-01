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
}
