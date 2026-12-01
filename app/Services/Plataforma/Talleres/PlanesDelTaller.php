<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Los planes que el equipo de Crokis puede asignar a un taller (también los
 * ocultos al público) y cómo se abre la suscripción de cada uno.
 */
final class PlanesDelTaller
{
    public const DIAS_DE_PRUEBA = 30;

    /** Sufijo de la opción del alta que pide la prueba de 30 días: «pro:prueba». */
    private const SUFIJO_DE_PRUEBA = ':prueba';

    /**
     * Todos los planes, en el orden del panel.
     *
     * @return Collection<int, Plan>
     */
    public function todos(): Collection
    {
        return Plan::query()->orderBy('orden')->orderBy('id')->get();
    }

    /**
     * Opciones del selector de «Crear taller»: cada plan y, para los de pago,
     * su versión con la prueba de 30 días. Clave de la opción → etiqueta.
     *
     * @return array<string, string>
     */
    public function opcionesDeAlta(): array
    {
        $opciones = [];

        foreach ($this->todos() as $plan) {
            $etiqueta = FormatoDeTaller::etiquetaDePlan($plan);
            $opciones[$plan->clave] = $etiqueta;

            if (! $plan->esGratis()) {
                $opciones[$plan->clave.self::SUFIJO_DE_PRUEBA] = "{$etiqueta} (prueba ".self::DIAS_DE_PRUEBA.' días)';
            }
        }

        return $opciones;
    }

    /**
     * La opción elegida en el alta: el plan y su ciclo.
     *
     * @return array{0: Plan, 1: string}
     *
     * @throws ValidationException si la opción no existe
     */
    public function resolverOpcion(string $opcion): array
    {
        $prueba = str_ends_with($opcion, self::SUFIJO_DE_PRUEBA);
        $plan = $this->todos()->firstWhere('clave', $prueba ? substr($opcion, 0, -strlen(self::SUFIJO_DE_PRUEBA)) : $opcion);

        if ($plan === null || ($prueba && $plan->esGratis())) {
            throw ValidationException::withMessages(['plan' => 'Ese plan no existe.']);
        }

        return [$plan, $prueba ? 'prueba' : self::cicloPredeterminado($plan)];
    }

    /**
     * Los ciclos que admite un plan: el gratis no cobra; los de pago se
     * cobran por mes o por año, o arrancan con la prueba de 30 días.
     *
     * @return list<string>
     */
    public static function ciclosDe(Plan $plan): array
    {
        return $plan->esGratis() ? ['sin_cobro'] : ['mensual', 'anual', 'prueba'];
    }

    public static function cicloPredeterminado(Plan $plan): string
    {
        return self::ciclosDe($plan)[0];
    }

    /**
     * Abre la suscripción vigente de un taller. Quien llama cierra antes la
     * anterior: solo puede haber una vigente por taller.
     *
     * @throws ValidationException si el ciclo no es de ese plan
     */
    public function abrir(Taller $taller, Plan $plan, string $ciclo): Suscripcion
    {
        if (! in_array($ciclo, self::ciclosDe($plan), true)) {
            throw ValidationException::withMessages(['ciclo' => 'Ese ciclo no corresponde al plan.']);
        }

        $hoy = now()->startOfDay();

        [$estado, $monto, $proximoCobro, $terminaLaPrueba] = match ($ciclo) {
            'prueba' => [EstadoSuscripcion::Prueba, 0, $hoy->copy()->addDays(self::DIAS_DE_PRUEBA), $hoy->copy()->addDays(self::DIAS_DE_PRUEBA)],
            'sin_cobro' => [EstadoSuscripcion::AlDia, 0, null, null],
            'anual' => [EstadoSuscripcion::Pendiente, $plan->precio_anual_centavos, $hoy, null],
            default => [EstadoSuscripcion::Pendiente, $plan->precio_mensual_centavos, $hoy, null],
        };

        return Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'ciclo' => $ciclo,
            'estado' => $estado,
            'monto_centavos' => $monto,
            'inicia_el' => $hoy,
            'proximo_cobro_el' => $proximoCobro,
            'prueba_termina_el' => $terminaLaPrueba,
            'vigente' => true,
        ]);
    }
}
