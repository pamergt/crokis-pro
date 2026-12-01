<?php

namespace App\Services\Reportes;

use App\Models\Plataforma\Taller;

/**
 * Si el plan del taller incluye reportes (`incluye_reportes` del plan de su
 * suscripción vigente). Sin suscripción vigente no los incluye, igual que
 * el plan gratis.
 */
final class AccesoAReportes
{
    public function incluidoEnElPlan(Taller $taller): bool
    {
        return (bool) $taller->suscripcionVigente()->with('plan')->first()?->plan?->incluye_reportes;
    }
}
