<?php

namespace App\Services\Sucursales;

use App\Enums\RangoDeReporte;
use App\Models\Inventario\Insumo;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Finanzas\ConsultaDeCobros;
use App\Services\Finanzas\RangoDeCobros;
use App\Services\Pedidos\PlazoDeEntrega;
use App\Services\Produccion\CalendarioSemana;
use App\Services\Produccion\CargaDeProduccion;
use App\Services\Reportes\AccesoAReportes;
use App\Services\Reportes\VentasDelPeriodo;
use Carbon\CarbonImmutable;

/**
 * Lee las cifras de UNA sucursal con los mismos servicios que usan sus
 * pantallas (Reportes, Inicio, Finanzas, Inventario y Producción). Quien
 * llama ya fijó el ámbito de esa sucursal y la membresía de la persona
 * (`ContextoTaller::comoTaller`), así que el scope por taller, la seguridad
 * por fila y los permisos del rol que tiene ahí valen igual que dentro de ella.
 *
 * Cada cifra se lee solo si el rol de esa sucursal tiene el permiso que la
 * respalda; si no, queda nula. Son unas diez consultas agregadas, sin
 * importar cuánto crezca la sucursal.
 */
final class LectorDeSucursal
{
    public function __construct(
        private readonly AccesoAReportes $planes,
        private readonly VentasDelPeriodo $ventas,
        private readonly ConsultaDeCobros $cobros,
        private readonly CargaDeProduccion $produccion,
    ) {}

    public function leer(Taller $taller, Usuario $usuario, RangoDeReporte $rango): CifrasDeSucursal
    {
        $hoy = CalendarioSemana::hoyDe($taller);

        $veReportes = $usuario->can('reportes.ver');
        $planConReportes = $veReportes && $this->planes->incluidoEnElPlan($taller);
        $veMontos = $usuario->can('pedidos.ver_precios');
        $vePedidos = $usuario->can('pedidos.ver');
        $veCobros = $usuario->can('finanzas.ver');
        $veInventario = $usuario->can('inventario.ver');
        $veProduccion = $usuario->can('produccion.ver');

        $resumen = $planConReportes
            ? $this->ventas->resumen($taller, $rango->periodo($hoy), $rango->agrupacion(), $veMontos)
            : null;
        $pedidos = $vePedidos ? $this->pedidos($usuario, $hoy->toDateString()) : null;

        return new CifrasDeSucursal(
            ventasCentavos: $resumen?->ventasCentavos,
            ventasAnterioresCentavos: $resumen?->ventasAnterioresCentavos,
            completados: $resumen?->pedidos,
            completadosAnteriores: $resumen?->pedidosAnteriores,
            activos: $pedidos === null ? null : (int) $pedidos->activos,
            atrasados: $pedidos === null ? null : (int) $pedidos->atrasados,
            porCobrarCentavos: $veCobros ? $this->porCobrar($taller, $usuario) : null,
            capacidad: $veProduccion ? $this->capacidad($taller, $hoy) : null,
            stockBajo: $veInventario ? Insumo::query()->porReponer()->reorder()->count() : null,
            puedeVerReportes: $veReportes,
            planSinReportes: $veReportes && ! $planConReportes,
            ocultaAlgo: ! ($planConReportes && $veMontos && $vePedidos && $veCobros && $veInventario && $veProduccion),
        );
    }

    /**
     * Pedidos sin entregar y los que ya pasaron su fecha de entrega: la
     * misma cuenta que hace Inicio, de una sola pasada.
     *
     * @return object{activos: int, atrasados: int}
     */
    private function pedidos(Usuario $usuario, string $hoy): object
    {
        return Pedido::query()
            ->visiblesPara($usuario)
            ->pendientesDeEntrega()
            ->toBase()
            ->selectRaw('count(*) as activos, count(*) filter (where fecha_entrega < ?) as atrasados', [$hoy])
            ->first();
    }

    /**
     * Lo que falta cobrar en todo el historial de la sucursal, como lo suma Finanzas.
     */
    private function porCobrar(Taller $taller, Usuario $usuario): int
    {
        return $this->cobros->resumen($usuario, RangoDeCobros::Todo, PlazoDeEntrega::para($taller))->porCobrarCentavos;
    }

    /**
     * Qué parte de las horas de producción de esta semana ya está programada
     * («79 de 122 h ocupadas en el taller», la cabecera de Producción → Carga).
     * Sin horario de producción no hay contra qué medirla.
     */
    private function capacidad(Taller $taller, CarbonImmutable $hoy): ?int
    {
        $carga = $this->produccion->deLaSemana($taller, CalendarioSemana::de(null, $hoy));
        $horas = $carga->capacidadSemanal();

        return $horas > 0 ? (int) round($carga->horasProgramadas() / $horas * 100) : null;
    }
}
