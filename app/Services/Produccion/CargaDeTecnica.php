<?php

namespace App\Services\Produccion;

/**
 * La carga de una técnica en la semana: lo programado y lo que falta asignar
 * contra lo que sus máquinas disponibles pueden dar.
 */
final readonly class CargaDeTecnica
{
    /** Con lo pendiente incluido, desde este porcentaje la técnica queda en rojo. */
    public const UMBRAL_ALTO = 90;

    /** Desde este porcentaje queda en ámbar. */
    public const UMBRAL_MEDIO = 75;

    /**
     * @param  list<string>  $maquinas  Nombres cortos de sus máquinas; las que están en mantenimiento llevan «(parada)».
     */
    public function __construct(
        public string $nombre,
        public array $maquinas,
        public int $capacidad,
        public int $programado,
        public int $porAsignar,
    ) {}

    /**
     * Porcentaje de la capacidad ya programado (sin tope: puede pasar de 100).
     */
    public function porcentaje(): int
    {
        return $this->capacidad > 0 ? (int) round($this->programado / $this->capacidad * 100) : 0;
    }

    /**
     * Porcentaje si se asigna también lo pendiente.
     */
    public function porcentajeConPendiente(): int
    {
        return $this->capacidad > 0 ? (int) round(($this->programado + $this->porAsignar) / $this->capacidad * 100) : 0;
    }

    /**
     * En rojo: llega al umbral alto con lo pendiente, o no tiene ninguna máquina disponible.
     */
    public function estaAlta(): bool
    {
        return $this->capacidad === 0 || $this->porcentajeConPendiente() >= self::UMBRAL_ALTO;
    }

    public function estaMedia(): bool
    {
        return ! $this->estaAlta() && $this->porcentajeConPendiente() >= self::UMBRAL_MEDIO;
    }

    public function disponible(): int
    {
        return max(0, $this->capacidad - $this->programado);
    }

    /**
     * Ancho, en por ciento, de lo programado en la barra.
     */
    public function anchoProgramado(): float
    {
        return $this->capacidad > 0 ? min(100, $this->programado / $this->capacidad * 100) : 0;
    }

    /**
     * Ancho de lo pendiente: nunca se sale de lo que queda libre de la barra.
     */
    public function anchoPendiente(): float
    {
        return $this->capacidad > 0 ? max(0, min(100 - $this->anchoProgramado(), $this->porAsignar / $this->capacidad * 100)) : 0;
    }

    /**
     * El aviso de la tarjeta, o nulo si todavía hay margen.
     */
    public function aviso(): ?string
    {
        return match (true) {
            $this->capacidad === 0 => 'Todas las máquinas de esta técnica están en mantenimiento: no hay horas para programar.',
            $this->estaAlta() => 'Si asignás lo pendiente llegás al '.$this->porcentajeConPendiente().'% de la semana. Considerá mover algo al sábado o subcontratar.',
            $this->estaMedia() => 'Con lo pendiente quedás en '.$this->porcentajeConPendiente().'%. Todavía cabe, pero sin margen para urgencias.',
            default => null,
        };
    }
}
