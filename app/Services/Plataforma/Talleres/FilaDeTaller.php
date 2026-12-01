<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoTaller;

/**
 * Un taller en la lista, con todo lo que la fila o la tarjeta necesita ya resuelto.
 */
final readonly class FilaDeTaller
{
    public function __construct(
        public string $uuid,
        public string $nombre,
        public string $ubicacion,
        public string $iniciales,
        public int $usuarios,
        public string $plan,
        public EstadoTaller $estado,
        public string $alta,
        public string $actividad,
        public bool $enRiesgo,
    ) {}
}
