<?php

namespace App\Enums;

enum EstadoTaller: string
{
    /** Creado por el equipo de Crokis; el dueño aún no activa su cuenta. */
    case Pendiente = 'pendiente';
    case Activo = 'activo';
    case Suspendido = 'suspendido';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Invitación pendiente',
            self::Activo => 'Activo',
            self::Suspendido => 'Suspendido',
        };
    }
}
