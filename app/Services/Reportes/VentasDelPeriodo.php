<?php

namespace App\Services\Reportes;

use App\Models\Plataforma\Taller;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Lo facturado y entregado por día en el periodo y en el anterior, de una
 * sola consulta agregada (un renglón por día, nunca los pedidos). De ahí
 * salen las cifras, la serie de la gráfica y el mejor día.
 *
 * «A tiempo» es haber entregado el día de `fecha_entrega` o antes.
 */
final class VentasDelPeriodo
{
    public function resumen(Taller $taller, PeriodoDeReporte $periodo, Agrupacion $agrupacion, bool $conMontos): ResumenDeVentas
    {
        $anterior = $periodo->anterior();
        $dias = $this->porDia($taller, $anterior, $periodo, $conMontos);

        $actual = $this->totales($dias, $periodo);
        $previo = $this->totales($dias, $anterior);

        return new ResumenDeVentas(
            pedidos: $actual['pedidos'],
            ventasCentavos: $conMontos ? $actual['ventas'] : null,
            aTiempo: $actual['a_tiempo'],
            pedidosAnteriores: $previo['pedidos'],
            ventasAnterioresCentavos: $conMontos ? $previo['ventas'] : null,
            aTiempoAnteriores: $previo['a_tiempo'],
            serie: $conMontos ? $this->serie($dias, $periodo, $agrupacion) : null,
        );
    }

    /**
     * Una fila por día con entregas, desde el inicio del periodo anterior
     * hasta el final del actual: fecha local → pedidos, ventas y a tiempo.
     *
     * @return Collection<string, array{pedidos: int, ventas: int, a_tiempo: int}>
     */
    private function porDia(Taller $taller, PeriodoDeReporte $desde, PeriodoDeReporte $hasta, bool $conMontos): Collection
    {
        $zona = $taller->zona_horaria ?? config('app.timezone');

        return ConsultaDeCompletados::pedidos($taller, $desde->desde(), $hasta->hasta())
            ->selectRaw('(p.entregado_at at time zone ?)::date as dia', [$zona])
            ->selectRaw('count(*) as pedidos')
            ->selectRaw('count(*) filter (where (p.entregado_at at time zone ?)::date <= p.fecha_entrega) as a_tiempo', [$zona])
            ->when($conMontos, static fn ($consulta) => $consulta->selectRaw('sum(p.total_centavos - p.iva_centavos) as ventas'))
            ->groupBy('dia')
            ->get()
            ->mapWithKeys(static fn (object $fila): array => [$fila->dia => [
                'pedidos' => (int) $fila->pedidos,
                'ventas' => (int) ($fila->ventas ?? 0),
                'a_tiempo' => (int) $fila->a_tiempo,
            ]]);
    }

    /**
     * @param  Collection<string, array{pedidos: int, ventas: int, a_tiempo: int}>  $dias
     * @return array{pedidos: int, ventas: int, a_tiempo: int}
     */
    private function totales(Collection $dias, PeriodoDeReporte $periodo): array
    {
        $tramo = $this->tramo($dias, $periodo->inicio, $periodo->fin);

        return [
            'pedidos' => (int) $tramo->sum('pedidos'),
            'ventas' => (int) $tramo->sum('ventas'),
            'a_tiempo' => (int) $tramo->sum('a_tiempo'),
        ];
    }

    /**
     * @param  Collection<string, array{pedidos: int, ventas: int, a_tiempo: int}>  $dias
     * @return Collection<string, array{pedidos: int, ventas: int, a_tiempo: int}>
     */
    private function tramo(Collection $dias, CarbonImmutable $inicio, CarbonImmutable $fin): Collection
    {
        return $dias->filter(static fn (array $dia, string $fecha): bool => $fecha >= $inicio->toDateString() && $fecha <= $fin->toDateString());
    }

    /**
     * @param  Collection<string, array{pedidos: int, ventas: int, a_tiempo: int}>  $dias
     */
    private function serie(Collection $dias, PeriodoDeReporte $periodo, Agrupacion $agrupacion): SerieDeVentas
    {
        $actual = [];
        $anterior = [];
        $etiquetas = [];

        foreach ($this->cortes($periodo, $agrupacion) as [$desde, $hasta, $etiqueta]) {
            $etiquetas[] = $etiqueta;
            $actual[] = (int) $this->tramo($dias, $desde, $hasta)->sum('ventas');
            // El mismo tramo, un periodo atrás: cada punto se compara con su equivalente.
            $anterior[] = (int) $this->tramo($dias, $desde->subDays($periodo->dias), $hasta->subDays($periodo->dias))->sum('ventas');
        }

        $delPeriodo = $this->tramo($dias, $periodo->inicio, $periodo->fin);

        return new SerieDeVentas(
            agrupacion: $agrupacion,
            etiquetas: $etiquetas,
            actual: $actual,
            anterior: $anterior,
            mejorDiaCentavos: (int) ($delPeriodo->max('ventas') ?? 0),
            promedioDiarioCentavos: (int) round($delPeriodo->sum('ventas') / $periodo->dias),
            totalAnteriorCentavos: (int) array_sum($anterior),
        );
    }

    /**
     * Los tramos de la gráfica: [desde, hasta, etiqueta]. Las semanas son
     * semanas de calendario (lunes a domingo) y los meses, meses de
     * calendario; el primero y el último se recortan al periodo.
     *
     * @return list<array{CarbonImmutable, CarbonImmutable, string}>
     */
    private function cortes(PeriodoDeReporte $periodo, Agrupacion $agrupacion): array
    {
        $cortes = [];

        for ($desde = $periodo->inicio; $desde->lessThanOrEqualTo($periodo->fin); $desde = $hasta->addDay()) {
            $hasta = match ($agrupacion) {
                Agrupacion::DiaDeLaSemana, Agrupacion::DiaDelMes => $desde,
                Agrupacion::Semana => $desde->endOfWeek()->startOfDay(),
                Agrupacion::Mes => $desde->endOfMonth()->startOfDay(),
            };
            $hasta = $hasta->min($periodo->fin);

            $cortes[] = [$desde, $hasta, match ($agrupacion) {
                Agrupacion::DiaDeLaSemana => PeriodoDeReporte::DIAS[$desde->dayOfWeek],
                Agrupacion::DiaDelMes => $desde->day.' '.PeriodoDeReporte::MESES[$desde->month - 1],
                Agrupacion::Semana => 'Sem '.$desde->isoWeek,
                Agrupacion::Mes => ucfirst(PeriodoDeReporte::MESES[$desde->month - 1]),
            }];
        }

        return $cortes;
    }
}
