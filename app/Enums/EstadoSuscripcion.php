<?php

namespace App\Enums;

enum EstadoSuscripcion: string
{
    case AlDia = 'al_dia';
    case Pendiente = 'pendiente';
    case Prueba = 'prueba';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::AlDia => 'Al día',
            self::Pendiente => 'Pago pendiente',
            self::Prueba => 'En prueba',
            self::Cancelada => 'Cancelado',
        };
    }
}
