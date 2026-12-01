<?php

namespace App\Services\Reportes;

use App\Services\Clientes\FormatoDeDinero;

/**
 * Lo facturado por día, semana o mes, con el periodo anterior alineado punto
 * por punto (cada punto contra el mismo tramo, un periodo atrás).
 */
final readonly class SerieDeVentas
{
    /**
     * @param  list<string>  $etiquetas
     * @param  list<int>  $actual  Centavos por punto.
     * @param  list<int>  $anterior  Centavos por punto, en el mismo orden.
     */
    public function __construct(
        public Agrupacion $agrupacion,
        public array $etiquetas,
        public array $actual,
        public array $anterior,
        public int $mejorDiaCentavos,
        public int $promedioDiarioCentavos,
        public int $totalAnteriorCentavos,
    ) {}

    /**
     * De cuántos en cuántos puntos se rotula el eje: todos mientras quepan
     * (hasta 12) y, en un mes largo, uno de cada tantos para que no se corten.
     */
    public function pasoDeEtiquetas(): int
    {
        return count($this->etiquetas) <= 12 ? 1 : (int) ceil(count($this->etiquetas) / 8);
    }

    /**
     * Resumen para lectores de pantalla: «Vie Q 8,200, Sáb Q 12,400…».
     */
    public function descripcion(): string
    {
        $puntos = [];

        foreach ($this->etiquetas as $posicion => $etiqueta) {
            $puntos[] = $etiqueta.' '.FormatoDeDinero::entero($this->actual[$posicion]);
        }

        return 'Ventas en el tiempo: '.implode(', ', $puntos);
    }
}
