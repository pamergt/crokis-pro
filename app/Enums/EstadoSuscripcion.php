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

    /**
     * Colores de la píldora del diseño.
     *
     * @return array{bg: string, fg: string, punto: string}
     */
    public function colores(): array
    {
        return match ($this) {
            self::AlDia => ['bg' => '#EEF9F3', 'fg' => '#2E9E6B', 'punto' => '#2E9E6B'],
            self::Pendiente => ['bg' => '#FFF0EC', 'fg' => '#C4462A', 'punto' => '#FF5A3C'],
            self::Prueba => ['bg' => '#FEF7EA', 'fg' => '#A5690A', 'punto' => '#F3A712'],
            self::Cancelada => ['bg' => '#F4F8F8', 'fg' => '#3F5B60', 'punto' => '#8FA3A6'],
        };
    }
}
