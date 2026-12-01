<?php

namespace App\Services\Plataforma\Dashboard;

use App\Enums\TonoDelPanel;

/**
 * Un taller que encontró el buscador de la barra superior.
 */
final readonly class ResultadoDeBusqueda
{
    public function __construct(
        public string $uuid,
        public string $nombre,
        public string $iniciales,
        /** «Guatemala · zona 9 · 5 usuarios». */
        public string $detalle,
        public string $estado,
        public TonoDelPanel $tono,
    ) {}
}
