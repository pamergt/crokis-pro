<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoDeSolicitud;
use App\Enums\EstadoSuscripcion;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use App\Services\Auditoria\Bitacora;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * El lado del taller del flujo «subir de plan» (flujo E), mientras no hay
 * pasarela de pagos: el taller **solicita** el cambio y el equipo de Crokis
 * confirma el pago a mano (`ConfirmacionDeSolicitudes`).
 *
 * La solicitud es una suscripción con `vigente = false` y `solicitud_estado =
 * abierta`, con su plan, ciclo, cupón y una factura pendiente. El plan vigente
 * del taller no se toca hasta que el equipo confirme. Hay una sola solicitud
 * abierta por taller (índice único y bloqueo del taller). El monto sale siempre
 * del servidor: del plan, el ciclo y el cupón, nunca de lo que mande el navegador.
 *
 * Quien llama ya comprobó `facturacion.gestionar`. Estas acciones no se hacen
 * dentro de una sesión de «Entrar como este taller».
 */
final class SolicitudesDePlan
{
    /** Ciclos que un taller puede pedir: `prueba` y `sin_cobro` son del equipo de Crokis. */
    public const CICLOS = [CicloDeSuscripcion::Mensual, CicloDeSuscripcion::Anual];

    private const FALLOS_DE_CUPON = 10;

    private const SEGUNDOS_DE_FALLOS = 600;

    public function __construct(
        private readonly CambioDePlan $cambio,
        private readonly CalculadoraDeDescuento $descuentos,
        private readonly ValidadorDeCupones $cupones,
        private readonly OfertaDePlanes $oferta,
        private readonly GestorSesiones $sesiones,
        private readonly AvisosDePlan $avisos,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * La solicitud abierta del taller, con su plan, su cupón y su factura pendiente.
     */
    public function abierta(Taller $taller): ?Suscripcion
    {
        return Suscripcion::query()
            ->where('taller_id', $taller->getKey())
            ->solicitudesAbiertas()
            ->with(['plan', 'cupon', 'facturas' => fn ($facturas) => $facturas->where('estado', 'pendiente')])
            ->first();
    }

    /**
     * Los planes de pago que el taller puede pedir: los visibles. Con la oferta
     * «Solo Gratis» no hay ninguno.
     *
     * @return Collection<int, Plan>
     */
    public function planesSolicitables(): Collection
    {
        if ($this->oferta->soloGratis()) {
            return new Collection;
        }

        return Plan::query()->dePago()->where('visible', true)->ordenados()->get();
    }

    /**
     * El primer cobro de un plan en un ciclo, con el cupón puesto (si hay).
     */
    public function cobro(Plan $plan, CicloDeSuscripcion $ciclo, ?Cupon $cupon): PrimerCobro
    {
        $precio = $this->cambio->montoDelCiclo($plan, $ciclo);

        return PrimerCobro::de($precio, $cupon === null ? $precio : $this->descuentos->aplicar($plan, $cupon, $ciclo));
    }

    /**
     * Lo que vería el taller antes de confirmar: el primer cobro con el cupón puesto y, si el
     * cupón no sirve (por ejemplo, no aplica al plan que cambió), el motivo. No cuenta intentos.
     *
     * @return array{cobro: PrimerCobro, cupon: ?Cupon, errorCupon: ?string}
     */
    public function vistaPrevia(Plan $plan, CicloDeSuscripcion $ciclo, ?string $codigo): array
    {
        $cupon = null;
        $error = null;

        if (filled($codigo)) {
            try {
                $cupon = $this->cupones->paraPlan((string) $codigo, $plan);
            } catch (ValidationException $excepcion) {
                $error = $excepcion->errors()['cupon'][0] ?? null;
            }
        }

        return ['cobro' => $this->cobro($plan, $ciclo, $cupon), 'cupon' => $cupon, 'errorCupon' => $error];
    }

    /**
     * Valida un código de cupón para un plan. Pasados unos cuantos intentos
     * fallidos seguidos frena al taller un rato: así nadie adivina códigos.
     *
     * @throws ValidationException
     */
    public function validarCupon(Taller $taller, Plan $plan, string $codigo, bool $bloquear = false): Cupon
    {
        $clave = 'cupon-de-solicitud:'.$taller->getKey();

        if (RateLimiter::tooManyAttempts($clave, self::FALLOS_DE_CUPON)) {
            $minutos = max(1, (int) ceil(RateLimiter::availableIn($clave) / 60));

            throw ValidationException::withMessages(['cupon' => "Probaste muchos códigos seguidos. Esperá {$minutos} ".($minutos === 1 ? 'minuto' : 'minutos').' y volvé a intentarlo.']);
        }

        try {
            return $this->cupones->paraPlan($codigo, $plan, $bloquear);
        } catch (ValidationException $excepcion) {
            RateLimiter::hit($clave, self::SEGUNDOS_DE_FALLOS);

            throw $excepcion;
        }
    }

    /**
     * Crea la solicitud: la suscripción pendiente, su factura pendiente y los avisos.
     *
     * @param  string  $planUuid  uuid del plan pedido
     * @param  string  $ciclo  `mensual` o `anual`
     * @param  string|null  $codigoCupon  código del cupón, o nulo/vacío si no hay
     *
     * @throws ValidationException con los campos `plan`, `ciclo`, `cupon` y `solicitud`
     */
    public function solicitar(Taller $taller, Usuario $actor, string $planUuid, string $ciclo, ?string $codigoCupon): Suscripcion
    {
        $this->sesiones->exigirSesionPropia(request());

        $ciclo = CicloDeSuscripcion::tryFrom($ciclo);

        if (! in_array($ciclo, self::CICLOS, true)) {
            throw ValidationException::withMessages(['ciclo' => 'Elegí si lo querés mensual o anual.']);
        }

        $solicitud = DB::transaction(function () use ($taller, $actor, $planUuid, $ciclo, $codigoCupon): Suscripcion {
            $this->cambio->bloquearTaller($taller);

            $plan = $this->planSolicitable($planUuid);
            $this->cambio->exigirCombinacion($plan, $ciclo);
            $this->exigirQueSeaUnCambio($taller, $plan, $ciclo);

            if ($this->abierta($taller) !== null) {
                throw $this->yaHaySolicitud();
            }

            $cupon = filled($codigoCupon) ? $this->validarCupon($taller, $plan, (string) $codigoCupon, bloquear: true) : null;
            $cobro = $this->cobro($plan, $ciclo, $cupon);

            try {
                $solicitud = $this->crear($taller, $actor, $plan, $ciclo, $cupon, $cobro);
            } catch (UniqueConstraintViolationException) {
                throw $this->yaHaySolicitud();
            }

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.solicitud_creada',
                "Pidió pasar {$taller->nombre} a {$plan->nombre}",
                'Ciclo: '.$ciclo->etiqueta().'. Total del primer cobro: '.Quetzales::formato($cobro->totalCentavos, compacto: false).($cupon !== null ? ". Cupón {$cupon->codigo}." : '.'),
                $solicitud,
                [
                    'plan' => $plan->clave,
                    'ciclo' => $ciclo->value,
                    'cupon' => $cupon?->codigo,
                    'subtotal_centavos' => $cobro->subtotalCentavos,
                    'total_centavos' => $cobro->totalCentavos,
                ],
                $actor,
                $taller->getKey(),
            );

            return $solicitud;
        });

        $this->avisar($taller, $solicitud);

        return $solicitud;
    }

    /**
     * El taller retira su solicitud abierta: queda cancelada y su factura anulada.
     *
     * @throws ValidationException si no hay una solicitud abierta
     */
    public function cancelar(Taller $taller, Usuario $actor): void
    {
        $this->sesiones->exigirSesionPropia(request());

        $solicitud = DB::transaction(function () use ($taller, $actor): Suscripcion {
            $this->cambio->bloquearTaller($taller);

            $solicitud = Suscripcion::query()
                ->where('taller_id', $taller->getKey())
                ->solicitudesAbiertas()
                ->with('plan')
                ->lockForUpdate()
                ->first() ?? throw ValidationException::withMessages(['solicitud' => 'No tenés ninguna solicitud en revisión.']);

            $solicitud->forceFill([
                'estado' => EstadoSuscripcion::Cancelada,
                'cancelada_at' => now(),
                'solicitud_estado' => EstadoDeSolicitud::Cancelada,
                'solicitud_resuelta_at' => now(),
            ])->save();

            Factura::query()->where('suscripcion_id', $solicitud->getKey())->where('estado', 'pendiente')->update(['estado' => 'anulada']);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.solicitud_cancelada',
                "Retiró su solicitud de pasar {$taller->nombre} a {$solicitud->plan->nombre}",
                sujeto: $solicitud,
                actor: $actor,
                tallerId: $taller->getKey(),
            );

            return $solicitud;
        });

        $this->avisos->alEquipo(
            'plan.solicitud_cancelada',
            "{$taller->nombre} retiró su solicitud de pasar a {$solicitud->plan->nombre}.",
            datos: ['taller' => $taller->uuid, 'suscripcion' => $solicitud->uuid],
        );
    }

    /**
     * @throws ValidationException
     */
    private function planSolicitable(string $uuid): Plan
    {
        if ($this->oferta->soloGratis()) {
            throw ValidationException::withMessages(['plan' => 'Por ahora no hay planes de pago disponibles.']);
        }

        return (Str::isUuid($uuid) ? Plan::query()->dePago()->where('visible', true)->where('uuid', $uuid)->first() : null)
            ?? throw ValidationException::withMessages(['plan' => 'Ese plan no está disponible. Elegí uno de la lista.']);
    }

    /**
     * El plan vigente aparece marcado y no se puede pedir de nuevo con el mismo ciclo.
     *
     * @throws ValidationException
     */
    private function exigirQueSeaUnCambio(Taller $taller, Plan $plan, CicloDeSuscripcion $ciclo): void
    {
        $actual = Suscripcion::query()->where('taller_id', $taller->getKey())->vigentes()->first();

        if ($actual !== null
            && $actual->estado !== EstadoSuscripcion::Cancelada
            && $actual->plan_id === $plan->getKey()
            && $actual->ciclo === $ciclo->value) {
            throw ValidationException::withMessages(['plan' => 'Ya tenés ese plan con ese ciclo de cobro.']);
        }
    }

    private function yaHaySolicitud(): ValidationException
    {
        return ValidationException::withMessages(['solicitud' => 'Ya tenés una solicitud en revisión. Cancelala o esperá a que Crokis la confirme.']);
    }

    private function crear(Taller $taller, Usuario $actor, Plan $plan, CicloDeSuscripcion $ciclo, ?Cupon $cupon, PrimerCobro $cobro): Suscripcion
    {
        $solicitud = Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'cupon_id' => $cupon?->getKey(),
            'ciclo' => $ciclo->value,
            'estado' => EstadoSuscripcion::Pendiente,
            'monto_centavos' => $cobro->precioCentavos,
            'vigente' => false,
            'inicia_el' => today(),
        ]);

        $solicitud->forceFill([
            'solicitada_at' => now(),
            'solicitada_por_id' => $actor->getKey(),
            'solicitud_estado' => EstadoDeSolicitud::Abierta,
        ])->save();

        Factura::query()->create([
            'taller_id' => $taller->getKey(),
            'suscripcion_id' => $solicitud->getKey(),
            'fecha' => today(),
            'concepto' => Str::limit("{$plan->nombre} — plan ".Str::lower($ciclo->etiqueta()), 160, ''),
            'nit' => $taller->nit,
            'subtotal_centavos' => $cobro->subtotalCentavos,
            'iva_centavos' => $cobro->ivaCentavos,
            'total_centavos' => $cobro->totalCentavos,
            'estado' => 'pendiente',
        ]);

        return $solicitud;
    }

    private function avisar(Taller $taller, Suscripcion $solicitud): void
    {
        $solicitud->loadMissing('plan');
        $ciclo = Str::lower(CicloDeSuscripcion::from($solicitud->ciclo)->etiqueta());

        $this->avisos->alEquipo(
            'plan.solicitud_nueva',
            "{$taller->nombre} pidió pasar a {$solicitud->plan->nombre}, {$ciclo}: pago pendiente.",
            TonoNotificacion::Aviso,
            ['taller' => $taller->uuid, 'suscripcion' => $solicitud->uuid],
        );

        $this->avisos->alTaller(
            $taller,
            'plan.solicitud_recibida',
            "Recibimos tu solicitud para pasar a {$solicitud->plan->nombre}, {$ciclo}. Cuando Crokis confirme tu pago, el plan se activa.",
            TonoNotificacion::Info,
            ['suscripcion' => $solicitud->uuid],
        );
    }
}
