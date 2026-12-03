<?php

namespace App\Services\Sucursales;

use App\Enums\RangoDeReporte;
use App\Services\Clientes\FormatoDeDinero;
use App\Services\Reportes\PeriodoDeReporte;

/**
 * Todo lo que dibuja «Sucursales» para un rango: los totales del grupo y una
 * fila por sucursal, ordenadas por ventas de la que más vendió a la que menos.
 */
final readonly class Consolidado
{
    /**
     * @param  list<FilaDeSucursal>  $sucursales  Ya ordenadas.
     * @param  bool  $parcial  Los totales no cuentan alguna sucursal o dato: pausada, con error o sin permiso.
     */
    public function __construct(
        public RangoDeReporte $rango,
        public PeriodoDeReporte $periodo,
        public array $sucursales,
        public TotalesDelGrupo $totales,
        public bool $parcial,
    ) {}

    /**
     * Las sucursales que muestran ventas, de la que más vendió a la que menos.
     *
     * @return list<FilaDeSucursal>
     */
    public function conVentas(): array
    {
        return array_values(array_filter($this->sucursales, static fn (FilaDeSucursal $fila): bool => $fila->conVentas()));
    }

    /**
     * Qué parte de las ventas del grupo es de esa sucursal, de 0 a 100.
     */
    public function participacion(FilaDeSucursal $fila): int
    {
        $total = $this->totales->ventasCentavos ?? 0;

        return $total > 0 ? (int) round(($fila->cifras?->ventasCentavos ?? 0) / $total * 100) : 0;
    }

    /**
     * El largo de su barra, de 0 a 100, contra la sucursal que más vendió: así las barras se comparan entre sí.
     */
    public function proporcion(FilaDeSucursal $fila): int
    {
        $mayor = $this->conVentas()[0]->cifras->ventasCentavos ?? 0;

        return $mayor > 0 ? (int) round(($fila->cifras?->ventasCentavos ?? 0) / $mayor * 100) : 0;
    }

    /**
     * Cuántas sucursales sin pausar se leyeron bien.
     */
    public function leidas(): int
    {
        return count(array_filter($this->sucursales, static fn (FilaDeSucursal $fila): bool => $fila->cifras !== null));
    }

    /**
     * La línea bajo el título: «Q 305,200 vendidos · 38 pedidos completados en 30 días · 4 sucursales».
     */
    public function subtitulo(): string
    {
        $partes = [];

        if ($this->totales->ventasCentavos !== null) {
            $partes[] = FormatoDeDinero::entero($this->totales->ventasCentavos).' vendidos';
        }

        if ($this->totales->completados !== null) {
            $completados = $this->totales->completados;
            $partes[] = ($completados === 1 ? '1 pedido completado' : number_format($completados).' pedidos completados').' '.$this->rango->enElTexto();
        }

        $cuantas = count($this->sucursales);
        $partes[] = $cuantas === 1 ? '1 sucursal' : $cuantas.' sucursales';

        return implode(' · ', $partes);
    }
}
