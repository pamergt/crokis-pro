<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoMembresia;

/**
 * Una persona del equipo de un taller, con su rol y su estado en él.
 */
final readonly class MiembroDelTaller
{
    public function __construct(
        public string $nombre,
        public string $correo,
        public string $iniciales,
        public string $rol,
        public EstadoMembresia $estado,
    ) {}
}
