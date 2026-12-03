<?php

namespace App\Services\Sucursales;

use App\Services\Reportes\Indicador;

/**
 * La suma de lo que la persona ve en las sucursales que se leyeron. Una
 * cifra que ninguna sucursal le muestra queda nula («—»).
 */
final readonly class TotalesDelGrupo
{
    /**
     * @param  int  $sucursalesConAtrasos  Sucursales con al menos un pedido atrasado.
     */
    public function __construct(
        public ?int $ventasCentavos,
        public ?int $ventasAnterioresCentavos,
        public ?int $completados,
        public ?int $completadosAnteriores,
        public ?int $activos,
        public ?int $atrasados,
        public ?int $porCobrarCentavos,
        public ?int $stockBajo,
        public int $sucursalesConAtrasos,
    ) {}

    /**
     * @param  list<FilaDeSucursal>  $filas
     */
    public static function de(array $filas): self
    {
        $leidas = array_values(array_filter(
            array_map(static fn (FilaDeSucursal $fila): ?CifrasDeSucursal => $fila->cifras, $filas),
        ));

        $suma = static function (callable $cifra) use ($leidas): ?int {
            $valores = array_filter(array_map($cifra, $leidas), static fn (?int $valor): bool => $valor !== null);

            return $valores === [] ? null : array_sum($valores);
        };

        return new self(
            ventasCentavos: $suma(static fn (CifrasDeSucursal $c): ?int => $c->ventasCentavos),
            ventasAnterioresCentavos: $suma(static fn (CifrasDeSucursal $c): ?int => $c->ventasAnterioresCentavos),
            completados: $suma(static fn (CifrasDeSucursal $c): ?int => $c->completados),
            completadosAnteriores: $suma(static fn (CifrasDeSucursal $c): ?int => $c->completadosAnteriores),
            activos: $suma(static fn (CifrasDeSucursal $c): ?int => $c->activos),
            atrasados: $suma(static fn (CifrasDeSucursal $c): ?int => $c->atrasados),
            porCobrarCentavos: $suma(static fn (CifrasDeSucursal $c): ?int => $c->porCobrarCentavos),
            stockBajo: $suma(static fn (CifrasDeSucursal $c): ?int => $c->stockBajo),
            sucursalesConAtrasos: count(array_filter($leidas, static fn (CifrasDeSucursal $c): bool => ($c->atrasados ?? 0) > 0)),
        );
    }

    public function variacionDeVentas(): ?int
    {
        return Indicador::cambio($this->ventasCentavos, $this->ventasAnterioresCentavos);
    }

    public function variacionDeCompletados(): ?int
    {
        return Indicador::cambio($this->completados, $this->completadosAnteriores);
    }
}
