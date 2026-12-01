<?php

namespace App\Services\Clientes;

/**
 * Una nota interna lista para mostrar: texto, iniciales de quien la escribió
 * y «Paolo López · 2 sep».
 */
final readonly class NotaDeLaFicha
{
    public function __construct(
        public string $texto,
        public string $iniciales,
        public string $meta,
    ) {}
}
