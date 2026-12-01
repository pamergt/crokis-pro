<?php

namespace App\Services\Reportes;

/**
 * Los totales del periodo y del anterior, y la serie de la gráfica.
 * Los montos y la serie son nulos para quien no ve precios.
 */
final readonly class ResumenDeVentas
{
    public function __construct(
        public int $pedidos,
        public ?int $ventasCentavos,
        public int $aTiempo,
        public int $pedidosAnteriores,
        public ?int $ventasAnterioresCentavos,
        public int $aTiempoAnteriores,
        public ?SerieDeVentas $serie,
    ) {}

    /**
     * Sin pedidos completados ni en este periodo ni en el anterior.
     */
    public function sinDatos(): bool
    {
        return $this->pedidos === 0 && $this->pedidosAnteriores === 0;
    }

    /**
     * Las cifras de arriba, en el orden del diseño. Las de dinero solo salen si se ven precios.
     *
     * @return list<Indicador>
     */
    public function indicadores(): array
    {
        $ticket = self::ticket($this->ventasCentavos, $this->pedidos);
        $ticketAnterior = self::ticket($this->ventasAnterioresCentavos, $this->pedidosAnteriores);
        $puntualidad = self::porcentaje($this->aTiempo, $this->pedidos);
        $puntualidadAnterior = self::porcentaje($this->aTiempoAnteriores, $this->pedidosAnteriores);

        $indicadores = [];

        if ($this->ventasCentavos !== null) {
            $indicadores[] = new Indicador('Ventas', Indicador::DINERO, $this->ventasCentavos, Indicador::cambio($this->ventasCentavos, $this->ventasAnterioresCentavos));
        }

        $indicadores[] = new Indicador('Pedidos completados', Indicador::NUMERO, $this->pedidos, Indicador::cambio($this->pedidos, $this->pedidosAnteriores));

        if ($this->ventasCentavos !== null) {
            $indicadores[] = new Indicador('Ticket promedio', Indicador::DINERO, $ticket, Indicador::cambio($ticket, $ticketAnterior));
        }

        $indicadores[] = new Indicador('Entregas a tiempo', Indicador::PORCENTAJE, $puntualidad, Indicador::cambio($puntualidad, $puntualidadAnterior));

        return $indicadores;
    }

    private static function ticket(?int $ventasCentavos, int $pedidos): ?int
    {
        return $ventasCentavos === null || $pedidos === 0 ? null : (int) round($ventasCentavos / $pedidos);
    }

    private static function porcentaje(int $parte, int $total): ?int
    {
        return $total === 0 ? null : (int) round($parte / $total * 100);
    }
}
