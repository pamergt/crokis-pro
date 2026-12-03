<?php

namespace App\Services\Sucursales;

/**
 * Lo que la persona ve de una sucursal. Una cifra nula es «—»: su rol no
 * tiene el permiso que la respalda, el plan no incluye reportes o todavía
 * no hay con qué calcularla (sin horario de producción, no hay capacidad).
 * Lo que es nulo no se suma a los totales del grupo.
 */
final readonly class CifrasDeSucursal
{
    /**
     * @param  int|null  $capacidad  Porcentaje de las horas de producción de la semana que ya están programadas.
     * @param  bool  $planSinReportes  Tiene `reportes.ver`, pero el plan de la sucursal no incluye reportes.
     * @param  bool  $ocultaAlgo  Alguna cifra falta por permiso o por plan (no por falta de datos).
     */
    public function __construct(
        public ?int $ventasCentavos,
        public ?int $ventasAnterioresCentavos,
        public ?int $completados,
        public ?int $completadosAnteriores,
        public ?int $activos,
        public ?int $atrasados,
        public ?int $porCobrarCentavos,
        public ?int $capacidad,
        public ?int $stockBajo,
        public bool $puedeVerReportes,
        public bool $planSinReportes,
        public bool $ocultaAlgo,
    ) {}
}
