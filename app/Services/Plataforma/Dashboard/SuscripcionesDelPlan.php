<?php

namespace App\Services\Plataforma\Dashboard;

/**
 * Cuántas suscripciones en curso tiene un plan.
 */
final readonly class SuscripcionesDelPlan
{
    public function __construct(
        public string $plan,
        public int $cantidad,
    ) {}
}
