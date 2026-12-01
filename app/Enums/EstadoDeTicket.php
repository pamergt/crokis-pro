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

    /**
     * Colores de la píldora de estado en el panel de soporte. El punto lleva el
     * mismo color que el texto.
     *
     * @return array{bg: string, fg: string, punto: string}
     */
    public function colores(): array
    {
        [$bg, $fg] = match ($this) {
            self::Abierto => ['#FFF0EC', '#C4462A'],
            self::EnProgreso => ['#FEF7EA', '#A5690A'],
            self::Resuelto => ['#EEF9F3', '#2E9E6B'],
        };

        return ['bg' => $bg, 'fg' => $fg, 'punto' => $fg];
    }
}
