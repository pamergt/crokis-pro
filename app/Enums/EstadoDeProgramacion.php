<?php

namespace App\Enums;

/**
 * Cómo va un trabajo de la agenda de Producción. Avanza en orden y no
 * retrocede: pendiente → en curso → terminada.
 */
enum EstadoDeProgramacion: string
{
    case Pendiente = 'pendiente';
    case EnCurso = 'en_curso';
    case Terminada = 'terminada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::EnCurso => 'En curso',
            self::Terminada => 'Terminada',
        };
    }

    /**
     * El estado al que avanza, o nulo si ya terminó.
     */
    public function siguiente(): ?self
    {
        return match ($this) {
            self::Pendiente => self::EnCurso,
            self::EnCurso => self::Terminada,
            self::Terminada => null,
        };
    }

    /**
     * El texto del botón que lo hace avanzar.
     */
    public function accion(): ?string
    {
        return match ($this) {
            self::Pendiente => 'Iniciar',
            self::EnCurso => 'Marcar terminada',
            self::Terminada => null,
        };
    }

    public function estaTerminada(): bool
    {
        return $this === self::Terminada;
    }
}
