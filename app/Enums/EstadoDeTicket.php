<?php

namespace App\Enums;

/**
 * En qué va un ticket de soporte. `resuelto` lo cierra; mientras no llegue ahí
 * cuenta como una consulta en curso.
 */
enum EstadoDeTicket: string
{
    case Abierto = 'abierto';
    case EnProgreso = 'en_progreso';
    case Resuelto = 'resuelto';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Abierto => 'Abierto',
            self::EnProgreso => 'En progreso',
            self::Resuelto => 'Resuelto',
        };
    }

    public function estaEnCurso(): bool
    {
        return $this !== self::Resuelto;
    }
}
