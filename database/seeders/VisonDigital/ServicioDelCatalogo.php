<?php

namespace Database\Seeders\VisonDigital;

/**
 * Un servicio ya sembrado en una sucursal, con lo que los pedidos necesitan
 * saber de él: su técnica, su precio por escala y qué pide al cotizar.
 */
final readonly class ServicioDelCatalogo
{
    /**
     * @param  list<array{0: int, 1: int|null, 2: int}>  $escalas  desde, hasta y centavos por pieza
     * @param  list<string>  $tallas
     * @param  list<string>  $descripciones  cómo suelen describirlo los pedidos
     * @param  list<int>  $cantidades  tamaños de pedido habituales, de menor a mayor
     * @param  array<string, string>  $valores  valor de cada característica de su categoría
     */
    public function __construct(
        public int $id,
        public string $nombre,
        public string $tecnica,
        public string $categoria,
        public string $tipo,
        public array $escalas,
        public bool $requiereMockup,
        public int $diasDeProduccion,
        public array $tallas,
        public array $descripciones,
        public array $cantidades,
        public int $peso,
        public array $valores,
    ) {}

    /** Precio de catálogo por pieza para esa cantidad. */
    public function precioPara(int $cantidad): int
    {
        foreach ($this->escalas as [$desde, $hasta, $centavos]) {
            if ($cantidad >= $desde && ($hasta === null || $cantidad <= $hasta)) {
                return $centavos;
            }
        }

        return $this->escalas[array_key_last($this->escalas)][2];
    }
}
