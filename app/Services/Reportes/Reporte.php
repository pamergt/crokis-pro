<?php

namespace App\Services\Reportes;

use App\Enums\RangoDeReporte;
use App\Services\Clientes\FormatoDeDinero;

/**
 * Todo lo que dibuja Reportes para un rango. Sin pedidos completados queda
 * vacío (`ventas` nulo). Sin permiso para ver precios, las secciones de
 * dinero (ventas en el tiempo, top de servicios y origen) no se calculan.
 */
final readonly class Reporte
{
    /** La línea bajo el título cuando no hay nada que contar. */
    public const SUBTITULO_VACIO = 'Cómo va tu producción';

    /**
     * @param  list<FilaDeTecnica>  $tecnicas
     * @param  list<UsoDeMaquina>  $maquinas
     * @param  list<ServicioDelTop>  $servicios
     */
    public function __construct(
        public RangoDeReporte $rango,
        public PeriodoDeReporte $periodo,
        public bool $conMontos,
        public ?ResumenDeVentas $ventas = null,
        public array $tecnicas = [],
        public array $maquinas = [],
        public array $servicios = [],
        public ?OrigenDeVentas $origen = null,
    ) {}

    public function sinDatos(): bool
    {
        return $this->ventas === null;
    }

    /**
     * La línea bajo el título: «Q 305,200 vendidos · 38 pedidos completados en 30 días».
     */
    public function subtitulo(): string
    {
        if ($this->ventas === null) {
            return self::SUBTITULO_VACIO;
        }

        $pedidos = $this->ventas->pedidos;
        $completados = $pedidos === 1 ? '1 pedido completado' : number_format($pedidos).' pedidos completados';
        $texto = $completados.' '.$this->rango->enElTexto();

        return $this->ventas->ventasCentavos === null
            ? $texto
            : FormatoDeDinero::entero($this->ventas->ventasCentavos).' vendidos · '.$texto;
    }

    /**
     * Cuántos pedidos reparte «Pedidos por técnica».
     */
    public function pedidosPorTecnica(): int
    {
        return array_sum(array_map(static fn (FilaDeTecnica $fila): int => $fila->pedidos, $this->tecnicas));
    }
}
