<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El único camino para cambiarle el plan a un taller, desde donde se haga
 * (el listado de Suscripciones o el detalle del taller).
 *
 * El cambio cierra la suscripción en curso (queda como historial, con
 * `vigente = false`) y abre otra, todo en una transacción y con bitácora
 * (`plan.suscripcion_cambiada`). Quien llama ya comprobó su permiso: este
 * servicio no lo mira, porque tanto Planes como Talleres lo usan.
 *
 * La suscripción nueva arranca hoy y se arma según el ciclo:
 *
 *  - gratuito: solo `sin_cobro`, monto 0, sin próximo cobro;
 *  - mensual y anual: al día, con el precio del plan (el anual cobra el año
 *    completo) y el próximo cobro dentro de un mes o de un año;
 *  - prueba: en prueba 30 días, con el precio mensual a cobrar al terminar;
 *  - sin cobro en un plan de pago: una cortesía, monto 0.
 *
 * Un plan oculto se puede asignar (es para eso); uno eliminado no. Con la
 * oferta «Solo Gratis» no se asignan planes de pago. No se revisa si el taller
 * cabe en los límites del plan nuevo, ni se aplica un cupón: no hay cobro real.
 */
final class CambioDePlan
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly OfertaDePlanes $oferta,
    ) {}

    /**
     * @throws ValidationException
     */
    public function cambiar(Taller $taller, Plan $plan, string $ciclo, Usuario $actor): Suscripcion
    {
        $ciclo = CicloDeSuscripcion::tryFrom($ciclo)
            ?? throw ValidationException::withMessages(['ciclo' => 'Ese ciclo de cobro no existe.']);

        return DB::transaction(function () use ($taller, $plan, $ciclo, $actor): Suscripcion {
            $plan = Plan::query()->find($plan->getKey()) ?? throw ValidationException::withMessages(['plan' => 'Ese plan ya no existe.']);
            $this->exigirCombinacion($plan, $ciclo);

            $actual = Suscripcion::query()
                ->where('taller_id', $taller->getKey())
                ->vigentes()
                ->with('plan')
                ->lockForUpdate()
                ->first();

            if ($actual !== null
                && $actual->estado !== EstadoSuscripcion::Cancelada
                && $actual->plan_id === $plan->getKey()
                && $actual->ciclo === $ciclo->value) {
                throw ValidationException::withMessages(['plan' => 'El taller ya tiene ese plan con ese ciclo de cobro.']);
            }

            $actual?->forceFill(['vigente' => false])->save();

            $hoy = today();
            $nueva = Suscripcion::query()->create([
                'taller_id' => $taller->getKey(),
                'plan_id' => $plan->getKey(),
                'ciclo' => $ciclo->value,
                'estado' => $ciclo === CicloDeSuscripcion::Prueba ? EstadoSuscripcion::Prueba : EstadoSuscripcion::AlDia,
                'monto_centavos' => match ($ciclo) {
                    CicloDeSuscripcion::Anual => $plan->precio_anual_centavos,
                    CicloDeSuscripcion::SinCobro => 0,
                    default => $plan->precio_mensual_centavos,
                },
                'vigente' => true,
                'inicia_el' => $hoy,
                'proximo_cobro_el' => match ($ciclo) {
                    CicloDeSuscripcion::Mensual => $hoy->copy()->addMonthNoOverflow(),
                    CicloDeSuscripcion::Anual => $hoy->copy()->addYearNoOverflow(),
                    CicloDeSuscripcion::Prueba => $hoy->copy()->addDays(CicloDeSuscripcion::DIAS_DE_PRUEBA),
                    CicloDeSuscripcion::SinCobro => null,
                },
                'prueba_termina_el' => $ciclo === CicloDeSuscripcion::Prueba ? $hoy->copy()->addDays(CicloDeSuscripcion::DIAS_DE_PRUEBA) : null,
            ]);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.suscripcion_cambiada',
                "Cambió el plan de {$taller->nombre} a {$plan->nombre}",
                'Ciclo: '.$ciclo->etiqueta(),
                $nueva,
                [
                    'plan_anterior' => $actual?->plan?->clave,
                    'plan_nuevo' => $plan->clave,
                    'ciclo' => $ciclo->value,
                    'monto_centavos' => $nueva->monto_centavos,
                ],
                $actor,
                $taller->getKey(),
            );

            return $nueva;
        });
    }

    /**
     * @throws ValidationException
     */
    private function exigirCombinacion(Plan $plan, CicloDeSuscripcion $ciclo): void
    {
        if ($plan->esGratis()) {
            if ($ciclo !== CicloDeSuscripcion::SinCobro) {
                throw ValidationException::withMessages(['ciclo' => 'Un plan gratuito no cobra: el ciclo es «Sin cobro».']);
            }

            return;
        }

        if ($this->oferta->soloGratis()) {
            throw ValidationException::withMessages(['plan' => 'Con la oferta «Solo Gratis» no se asignan planes de pago.']);
        }

        if ($ciclo === CicloDeSuscripcion::Anual && $plan->precio_anual_centavos === 0) {
            throw ValidationException::withMessages(['ciclo' => 'Este plan no tiene precio anual: poné uno en el plan o elegí el ciclo mensual.']);
        }
    }
}
