<?php

namespace App\Enums;

/**
 * Respuesta del cliente a una versión del mockup.
 */
enum EstadoMockup: string
{
    case EsperandoAprobacion = 'esperando_aprobacion';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::EsperandoAprobacion => 'Esperando aprobación',
            self::Aprobado => 'Aprobado por el cliente',
            self::Rechazado => 'Rechazado por el cliente',
        };
    }

    /**
     * Colores de la píldora del diseño: fondo y texto.
     *
     * @return array{bg: string, fg: string}
     */
    public function colores(): array
    {
        [$bg, $fg] = match ($this) {
            self::EsperandoAprobacion => ['#FEF7EA', '#A5690A'],
            self::Aprobado => ['#EEF9F3', '#2E9E6B'],
            self::Rechazado => ['#FDF0F0', '#E5484D'],
        };

        return ['bg' => $bg, 'fg' => $fg];
    }
}
