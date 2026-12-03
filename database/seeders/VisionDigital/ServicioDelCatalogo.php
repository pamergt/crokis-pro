<?php

namespace Database\Seeders\VisionDigital;

/**
 * Un servicio ya sembrado en una sucursal, con lo que los pedidos necesitan
 * saber de él: su técnica, la máquina en que se produce, su precio por escala
 * y qué pide al cotizar.
 */
final readonly class ServicioDelCatalogo
{
    /**
     * @param  list<array{0: int, 1: int|null, 2: int}>  $escalas  desde, hasta y centavos por pieza
     * @param  list<string>  $descripciones  cómo suelen describirlo los pedidos
     * @param  list<int>  $cantidades  tamaños de pedido habituales, de menor a mayor
     * @param  array<string, string>  $valores  valor de cada característica de su categoría
     * @param  float  $esfuerzo  cuántas veces más horas de máquina pide que un impreso sencillo
     * @param  list<string>  $despues  tipos de máquina de acabado por los que pasa tras imprimir
     */
    public function __construct(
        public int $id,
        public string $nombre,
        public string $tecnica,
        public string $maquina,
        public array $escalas,
        public int $minimo,
        public bool $requiereMockup,
        public string $detalle,
        public array $descripciones,
        public array $cantidades,
        public int $peso,
        public int $gramos,
        public array $valores,
        public float $esfuerzo = 1.0,
        public array $despues = [],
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
