<?php

namespace App\Services\Catalogo;

/**
 * Un servicio de la sucursal de origen leído a memoria: sus campos y escalas,
 * sin ids, uuids ni taller. Es lo único que viaja de un taller a otro.
 */
final readonly class CopiaDeCatalogoServicio
{
    /**
     * @param  list<string>  $colores
     * @param  list<string>  $tallas
     * @param  array<string, string>  $valores  clave de la característica → valor
     * @param  list<array{desde: int, hasta: int|null, precio: int}>  $escalas  de la de menos piezas a la de más; precio en centavos
     */
    public function __construct(
        public string $nombre,
        public string $tipoProducto,
        public ?string $sustrato,
        public int $diasProduccion,
        public int $cantidadMinima,
        public bool $activo,
        public array $colores,
        public array $tallas,
        public array $valores,
        public bool $requiereMockup,
        public bool $cobrarTintaAdicional,
        public bool $respetarMinimo,
        public array $escalas,
    ) {}
}
