<?php

namespace App\Services\Plataforma\Talleres;

use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambiar el plan de un taller: se cierra la suscripción vigente (queda de
 * historial) y se abre la nueva el mismo día. Quien llama ya comprobó el
 * permiso `admin.talleres.gestionar`.
 */
final class CambioDePlan
{
    public function __construct(
        private readonly PlanesDelTaller $planes,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * @throws ValidationException si el ciclo no es del plan o el taller ya está en ese plan y ciclo
     */
    public function cambiar(Taller $taller, Plan $plan, string $ciclo, Usuario $actor): Suscripcion
    {
        return DB::transaction(function () use ($taller, $plan, $ciclo, $actor): Suscripcion {
            // Se bloquea el taller para que dos cambios a la vez no dejen dos suscripciones vigentes.
            $taller = Taller::query()->whereKey($taller->getKey())->lockForUpdate()->firstOrFail();

            $actual = Suscripcion::query()
                ->with('plan')
                ->where('taller_id', $taller->getKey())
                ->where('vigente', true)
                ->first();

            if ($actual?->plan_id === $plan->getKey() && $actual->ciclo === $ciclo) {
                throw ValidationException::withMessages(['plan' => 'El taller ya tiene ese plan con ese ciclo.']);
            }

            // Se valida el ciclo antes de tocar la suscripción actual.
            if (! in_array($ciclo, PlanesDelTaller::ciclosDe($plan), true)) {
                throw ValidationException::withMessages(['ciclo' => 'Ese ciclo no corresponde al plan.']);
            }

            $actual?->forceFill(['vigente' => false])->save();

            $nueva = $this->planes->abrir($taller, $plan, $ciclo);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'taller.plan_cambiado',
                $actual === null ? "Asignó el plan {$plan->nombre}" : "Cambió el plan de {$actual->plan->nombre} a {$plan->nombre}",
                'Ciclo: '.Suscripcion::CICLOS[$ciclo],
                sujeto: $taller,
                datos: ['plan_anterior' => $actual?->plan->clave, 'plan_nuevo' => $plan->clave, 'ciclo' => $ciclo],
                actor: $actor,
                tallerId: $taller->getKey(),
            );

            return $nueva;
        });
    }
}
