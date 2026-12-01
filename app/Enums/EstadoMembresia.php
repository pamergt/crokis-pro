<?php

namespace App\Enums;

/**
 * Estado de una persona dentro de un taller concreto.
 */
enum EstadoMembresia: string
{
    case Pendiente = 'pendiente';
    case Activo = 'activo';
    case Desactivado = 'desactivado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Invitación pendiente',
            self::Activo => 'Activo',
            self::Desactivado => 'Desactivado',
        };
    }
}
