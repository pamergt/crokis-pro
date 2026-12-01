<?php

namespace App\Enums;

enum EstadoUsuario: string
{
    /** Invitación enviada; todavía no creó su contraseña. */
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
