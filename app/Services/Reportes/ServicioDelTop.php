<?php

namespace App\Services\Reportes;

/**
 * Un servicio del «Top de servicios»: lo que se vendió de él en el periodo.
 * `proporcion` es el largo de su barra contra el que más facturó (100).
 */
final readonly class ServicioDelTop
{
    public function __construct(
        public int $posicion,
        public string $nombre,
        public int $piezas,
        public int $ventasCentavos,
        public int $proporcion,
    ) {}
}
