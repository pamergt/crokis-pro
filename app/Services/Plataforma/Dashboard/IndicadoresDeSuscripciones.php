<?php

namespace App\Services\Plataforma\Dashboard;

/**
 * Los ingresos recurrentes y las suscripciones por plan del dashboard.
 */
final readonly class IndicadoresDeSuscripciones
{
    /**
     * @param  list<SuscripcionesDelPlan>  $porPlan  en el orden de los planes; solo los que tienen alguna
     */
    public function __construct(
        /** Ingresos recurrentes mensuales en centavos (MRR), a precio de lista y sin IVA. */
        public int $ingresoRecurrenteCentavos,
        public array $porPlan,
    ) {}
}
