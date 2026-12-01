<?php

namespace App\Services\Plataforma\Talleres;

/**
 * Cuántas horas de la semana lleva una técnica de un taller, de las que tiene.
 */
final readonly class UsoDeTecnica
{
    public function __construct(
        public string $nombre,
        public int $horasDeCapacidad,
        public int $horasUsadas,
    ) {}

    public function porcentaje(): int
    {
        return $this->horasDeCapacidad > 0 ? (int) round($this->horasUsadas / $this->horasDeCapacidad * 100) : 0;
    }

    /**
     * Color de la barra: el mismo semáforo, pero con el teal en vez del verde.
     */
    public function barra(): string
    {
        return match (SemaforoDeCapacidad::paraPorcentaje($this->porcentaje())) {
            SemaforoDeCapacidad::Saturado => 'bg-coral',
            SemaforoDeCapacidad::Ajustado => 'bg-ambar',
            SemaforoDeCapacidad::ConMargen => 'bg-primario',
        };
    }
}
