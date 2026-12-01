<?php

namespace App\Services\Produccion\Capacidad;

/**
 * Lo que un taller puede sacar por semana con una técnica: lo que declara,
 * lo que de verdad salió en las últimas cuatro semanas y qué máquinas la
 * respaldan.
 */
final readonly class CapacidadDeTecnica
{
    /** Hasta este porcentaje (o menos) de diferencia, lo real quedó corto y se avisa. */
    public const DELTA_DE_ALERTA = -10;

    /** Desde este porcentaje (o más), lo real supera lo declarado y se sugiere subirlo. */
    public const DELTA_DE_SUGERENCIA = 5;

    /**
     * @param  list<string>  $maquinas  Nombres de sus máquinas, activas o no.
     * @param  list<array{0: string, 1: string}>  $limites  Pares etiqueta/valor.
     */
    public function __construct(
        public string $clave,
        public string $tecnica,
        public int $declarada,
        public ?int $real,
        public array $maquinas,
        public int $paradas,
        public array $limites,
    ) {}

    /**
     * Diferencia en por ciento de lo real contra lo declarado; nula si todavía no hay medición.
     */
    public function delta(): ?int
    {
        // floor(x + .5) redondea como Math.round del diseño: la mitad hacia arriba.
        return $this->real === null ? null : (int) floor(($this->real - $this->declarada) / $this->declarada * 100 + 0.5);
    }

    public function estaEnAlerta(): bool
    {
        return $this->delta() !== null && $this->delta() <= self::DELTA_DE_ALERTA;
    }

    public function sugiereSubir(): bool
    {
        return $this->delta() !== null && $this->delta() >= self::DELTA_DE_SUGERENCIA;
    }

    /**
     * Crokis programa con el número real cuando hay una máquina parada o
     * cuando lo declarado no se está cumpliendo, para no prometer entregas
     * que no dan.
     */
    public function usaCapacidadReal(): bool
    {
        return $this->real !== null && ($this->paradas > 0 || $this->estaEnAlerta());
    }

    /**
     * Piezas por semana con las que hay que programar esta técnica.
     */
    public function vigente(): int
    {
        return $this->usaCapacidadReal() ? $this->real : $this->declarada;
    }
}
