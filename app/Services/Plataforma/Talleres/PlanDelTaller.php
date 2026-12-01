<?php

namespace App\Services\Plataforma\Talleres;

/**
 * El plan vigente de un taller como lo muestra su ficha.
 */
final readonly class PlanDelTaller
{
    public function __construct(
        public string $nombre,
        public string $precio,
        public string $nota,
        public bool $enPrueba,
        public string $clave,
        public string $ciclo,
    ) {}
}
