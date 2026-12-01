<?php

namespace App\Services\Reportes;

/**
 * Una técnica en «Pedidos por técnica». `proporcion` es su largo en la
 * barra: 100 la técnica con más pedidos y las demás, en proporción a ella.
 */
final readonly class FilaDeTecnica
{
    public function __construct(
        public string $nombre,
        public int $pedidos,
        public ?int $ventasCentavos,
        public int $proporcion,
    ) {}
}
