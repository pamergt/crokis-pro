<?php

namespace App\Services\Produccion\Capacidad;

/**
 * Las cifras de cabecera de «Máquinas y capacidad»: cuántas máquinas tiene
 * el taller, cuántas unidades suman, cuántas están disponibles para
 * programar y en cuántas técnicas puede trabajar hoy.
 */
final readonly class ResumenDeMaquinas
{
    public function __construct(
        public int $maquinas,
        public int $unidades,
        public int $activas,
        public int $tecnicasActivas,
        public int $tecnicasTotales,
    ) {}

    public function enMantenimiento(): int
    {
        return $this->maquinas - $this->activas;
    }

    public function estaVacio(): bool
    {
        return $this->maquinas === 0;
    }
}
