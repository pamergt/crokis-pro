<?php

namespace App\Services\Catalogo;

use App\Enums\TipoProducto;

/**
 * Lo que la persona llenó en el editor de un servicio, ya validado en su
 * forma: el servicio de catálogo revisa las reglas que cruzan campos.
 */
final readonly class DatosDeServicio
{
    /**
     * @param  string  $categoria  «c:{uuid}» de una categoría del taller o «t:{clave}» de una técnica que todavía no tiene categoría
     * @param  list<string>  $colores
     * @param  list<string>  $tallas
     * @param  array<string, string>  $valores  clave de la característica → valor de texto
     * @param  list<array{desde: int, hasta: int|null, precio: int}>  $escalas  precio en centavos
     */
    public function __construct(
        public string $nombre,
        public string $categoria,
        public TipoProducto $tipo,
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
