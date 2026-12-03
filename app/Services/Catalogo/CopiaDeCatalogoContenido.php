<?php

namespace App\Services\Catalogo;

use App\Models\Plataforma\Taller;

/**
 * El catálogo completo de la sucursal de origen, leído a memoria: lo que la
 * vista previa compara y la copia escribe en el taller de destino.
 */
final readonly class CopiaDeCatalogoContenido
{
    /**
     * @param  list<CopiaDeCatalogoCategoria>  $categorias  en su orden
     */
    public function __construct(
        public Taller $origen,
        public array $categorias,
    ) {}
}
