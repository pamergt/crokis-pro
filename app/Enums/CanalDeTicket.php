<?php

namespace App\Enums;

/**
 * Por dónde llegó el ticket: el hilo de soporte de la aplicación o un correo.
 */
enum CanalDeTicket: string
{
    case Hilo = 'hilo';
    case Correo = 'correo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Hilo => 'Hilo de soporte',
            self::Correo => 'Correo',
        };
    }
}
