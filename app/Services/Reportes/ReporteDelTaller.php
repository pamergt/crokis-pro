<?php

namespace App\Services\Reportes;

use App\Enums\RangoDeReporte;
use App\Models\Plataforma\Taller;
use Carbon\CarbonImmutable;

/**
 * Arma el reporte de un taller para un rango. Solo lee: cada sección es una
 * consulta agregada sobre las tablas del taller, sin cargar pedidos.
 *
 * `$conMontos` es el permiso `pedidos.ver_precios`: sin él, lo que habla de
 * dinero ni se calcula.
 */
final class ReporteDelTaller
{
    public function __construct(
        private readonly VentasDelPeriodo $ventas,
        private readonly DesgloseDeVentas $desglose,
        private readonly UsoDeMaquinas $maquinas,
    ) {}

    /**
     * El día de hoy en la zona horaria del taller.
     */
    public function hoy(Taller $taller): CarbonImmutable
    {
        return CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'))->startOfDay();
    }

    public function generar(Taller $taller, RangoDeReporte $rango, bool $conMontos): Reporte
    {
        $periodo = $rango->periodo($this->hoy($taller));
        $ventas = $this->ventas->resumen($taller, $periodo, $rango->agrupacion(), $conMontos);

        if ($ventas->sinDatos()) {
            return new Reporte($rango, $periodo, $conMontos);
        }

        return new Reporte(
            rango: $rango,
            periodo: $periodo,
            conMontos: $conMontos,
            ventas: $ventas,
            tecnicas: $this->desglose->porTecnica($taller, $periodo, $conMontos),
            maquinas: $this->maquinas->calcular($taller, $periodo),
            servicios: $conMontos ? $this->desglose->topDeServicios($taller, $periodo) : [],
            origen: $conMontos ? $this->desglose->origen($taller, $periodo) : null,
        );
    }
}
