<?php

namespace App\Services\Taller\Resumen;

/**
 * Piezas programadas esta semana con una técnica contra lo que el taller
 * declara poder producir.
 */
final readonly class CargaDeTecnica
{
    /** Desde este porcentaje la barra se pinta de aviso. */
    private const PORCENTAJE_ALTO = 80;

    public function __construct(
        public string $nombre,
        public int $programadas,
        public int $capacidad,
    ) {}

    public function porcentaje(): int
    {
        return (int) round($this->programadas / $this->capacidad * 100);
    }

    public function estaAlta(): bool
    {
        return $this->porcentaje() >= self::PORCENTAJE_ALTO;
    }

    /**
     * Piezas que todavía caben esta semana.
     */
    public function espacio(): int
    {
        return max(0, $this->capacidad - $this->programadas);
    }
}
