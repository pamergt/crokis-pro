<?php

namespace App\Services\Catalogo;

/**
 * Una categoría de la sucursal de origen leída a memoria, con la técnica y las
 * características que define (por clave: son listas globales) y sus servicios.
 */
final readonly class CopiaDeCatalogoCategoria
{
    /**
     * @param  string|null  $tecnica  clave de la técnica
     * @param  list<string>  $caracteristicas  claves, en el orden en que la categoría las pide
     * @param  list<CopiaDeCatalogoServicio>  $servicios  en el orden del catálogo
     */
    public function __construct(
        public string $nombre,
        public ?string $tecnica,
        public array $caracteristicas,
        public array $servicios,
    ) {}
}
