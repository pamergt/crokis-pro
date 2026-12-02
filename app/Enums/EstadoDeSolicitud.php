<?php

namespace App\Enums;

/**
 * Cómo va la solicitud de cambio de plan que hizo un taller (ver
 * `Suscripcion::solicitud_estado`). Mientras está abierta espera que el equipo
 * de Crokis confirme el pago a mano; las otras tres son cómo terminó.
 */
enum EstadoDeSolicitud: string
{
    case Abierta = 'abierta';
    case Activada = 'activada';
    case Rechazada = 'rechazada';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Abierta => 'En revisión',
            self::Activada => 'Activada',
            self::Rechazada => 'Rechazada',
            self::Cancelada => 'Cancelada por el taller',
        };
    }
}
