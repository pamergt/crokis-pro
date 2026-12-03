<?php

namespace Database\Seeders\VisionDigital;

/**
 * Un cliente ya sembrado en una sucursal.
 */
final readonly class ClienteSembrado
{
    /**
     * @param  array<string, int>  $preciosEspeciales  nombre del servicio → centavos por pieza
     */
    public function __construct(
        public int $id,
        public string $nombre,
        public string $tipo,
        public string $contacto,
        public string $direccion,
        public string $formaPago,
        public float $peso,
        public bool $esDeCadena,
        public array $preciosEspeciales,
    ) {}
}
