<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El único camino para cambiarle el plan a un taller, desde donde se haga
 * (el listado de Suscripciones o el detalle del taller).
 *
 * El cambio cierra la suscripción en curso (queda como historial, con
 * `vigente = false`) y abre otra, todo en una transacción y con bitácora
 * (`taller.plan_cambiado`). Quien llama ya comprobó su permiso: este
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
 * Los pasos que comparten `ConfirmacionDeSolicitudes` (cuando el equipo confirma
 * el pago de una solicitud del taller) son públicos: `bloquearTaller`,
 * `cerrarVigente`, `proximoCobro`, `montoDelCiclo`, `anotarCambio` y
 * `exigirCombinacion`.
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
     * @param  string  $nota  se suma al detalle de la bitácora (por ejemplo, que lo pidió el propio taller)
     *
     * @throws ValidationException
     */
    public function cambiar(Taller $taller, Plan $plan, string $ciclo, Usuario $actor, string $nota = ''): Suscripcion
    {
        $ciclo = CicloDeSuscripcion::tryFrom($ciclo)
            ?? throw ValidationException::withMessages(['ciclo' => 'Ese ciclo de cobro no existe.']);

        return DB::transaction(function () use ($taller, $plan, $ciclo, $actor, $nota): Suscripcion {
            $plan = Plan::query()->find($plan->getKey()) ?? throw ValidationException::withMessages(['plan' => 'Ese plan ya no existe.']);
            $this->exigirCombinacion($plan, $ciclo);

            $this->bloquearTaller($taller);
            $actual = $this->vigenteBloqueada($taller);

            if ($actual !== null
                && $actual->estado !== EstadoSuscripcion::Cancelada
                && $actual->plan_id === $plan->getKey()
                && $actual->ciclo === $ciclo->value) {
                throw ValidationException::withMessages(['plan' => 'El taller ya tiene ese plan con ese ciclo de cobro.']);
            }

            $actual?->forceFill(['vigente' => false])->save();

            $nueva = $this->abrir($taller, $plan, $ciclo);

            $this->anotarCambio($taller, $plan, $ciclo, $nueva, $actual, $actor, $nota);

            return $nueva;
        });
    }

    /**
     * Serializa los cambios de plan de un taller: quien cierra su suscripción
     * vigente y abre otra lo hace con esta fila bloqueada, para que dos
     * cambios a la vez (el equipo, una solicitud que se activa) no choquen con
     * el índice de «una sola vigente». Solo dentro de una transacción.
     */
    public function bloquearTaller(Taller|int $taller): Taller
    {
        return Taller::query()->whereKey($taller instanceof Taller ? $taller->getKey() : $taller)->lockForUpdate()->firstOrFail();
    }

    /**
     * Cierra la suscripción vigente del taller (queda de historial) y la devuelve.
     * Solo dentro de una transacción, con el taller bloqueado.
     */
    public function cerrarVigente(Taller $taller): ?Suscripcion
    {
        $actual = $this->vigenteBloqueada($taller);
        $actual?->forceFill(['vigente' => false])->save();

        return $actual;
    }

    /**
     * Abre la suscripción de un taller en un plan y ciclo, sin cerrar ni anotar nada:
     * es el paso que comparten el cambio de plan y el alta de un taller nuevo.
     * Valida que la combinación de plan y ciclo se pueda asignar.
     *
     * @throws ValidationException
     */
    public function abrir(Taller $taller, Plan $plan, CicloDeSuscripcion $ciclo): Suscripcion
    {
        $this->exigirCombinacion($plan, $ciclo);

        $hoy = today();

        return Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'ciclo' => $ciclo->value,
            'estado' => $ciclo === CicloDeSuscripcion::Prueba ? EstadoSuscripcion::Prueba : EstadoSuscripcion::AlDia,
            'monto_centavos' => $this->montoDelCiclo($plan, $ciclo),
            'vigente' => true,
            'inicia_el' => $hoy,
            'proximo_cobro_el' => $this->proximoCobro($ciclo, $hoy),
            'prueba_termina_el' => $ciclo === CicloDeSuscripcion::Prueba ? $hoy->copy()->addDays(CicloDeSuscripcion::DIAS_DE_PRUEBA) : null,
        ]);
    }

    /**
     * Lo que cuesta un plan en un ciclo, sin IVA ni descuentos.
     */
    public function montoDelCiclo(Plan $plan, CicloDeSuscripcion $ciclo): int
    {
        return match ($ciclo) {
            CicloDeSuscripcion::Anual => $plan->precio_anual_centavos,
            CicloDeSuscripcion::SinCobro => 0,
            default => $plan->precio_mensual_centavos,
        };
    }

    /**
     * Cuándo se cobra de nuevo una suscripción que arranca en `$desde`.
     */
    public function proximoCobro(CicloDeSuscripcion $ciclo, Carbon $desde): ?Carbon
    {
        return match ($ciclo) {
            CicloDeSuscripcion::Mensual => $desde->copy()->addMonthNoOverflow(),
            CicloDeSuscripcion::Anual => $desde->copy()->addYearNoOverflow(),
            CicloDeSuscripcion::Prueba => $desde->copy()->addDays(CicloDeSuscripcion::DIAS_DE_PRUEBA),
            CicloDeSuscripcion::SinCobro => null,
        };
    }

    /**
     * La entrada de bitácora de un cambio de plan (`taller.plan_cambiado`), venga de donde venga.
     */
    public function anotarCambio(Taller $taller, Plan $plan, CicloDeSuscripcion $ciclo, Suscripcion $nueva, ?Suscripcion $anterior, Usuario $actor, string $nota = ''): void
    {
        $this->bitacora->registrar(
            Bitacora::CATEGORIA_PLAN,
            'taller.plan_cambiado',
            "Cambió el plan de {$taller->nombre} a {$plan->nombre}",
            'Ciclo: '.$ciclo->etiqueta().($nota !== '' ? '. '.$nota : ''),
            $nueva,
            [
                'plan_anterior' => $anterior?->plan?->clave,
                'plan_nuevo' => $plan->clave,
                'ciclo' => $ciclo->value,
                'monto_centavos' => $nueva->monto_centavos,
            ],
            $actor,
            $taller->getKey(),
        );
    }

    /**
     * Valida que un plan y un ciclo se puedan combinar y asignar.
     *
     * @throws ValidationException
     */
    public function exigirCombinacion(Plan $plan, CicloDeSuscripcion $ciclo): void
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

    private function vigenteBloqueada(Taller $taller): ?Suscripcion
    {
        return Suscripcion::query()
            ->where('taller_id', $taller->getKey())
            ->vigentes()
            ->with('plan')
            ->lockForUpdate()
            ->first();
    }
}
