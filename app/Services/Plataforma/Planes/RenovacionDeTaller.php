<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Services\Auditoria\Bitacora;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lo que `crokis:renovar-suscripciones` hace con UN taller en un día. Quien
 * llama ya fijó el ámbito del taller (`ContextoTaller::comoTaller`).
 *
 * Según la suscripción vigente:
 *
 *  - al día, de ciclo mensual o anual, con el cobro de hoy (o atrasado): genera
 *    la factura del periodo, pendiente de pago, y pasa la suscripción a «Pago
 *    pendiente». El próximo cobro NO se mueve: lo adelanta `marcarPagada`;
 *  - al día y con el cobro en los próximos 3 días: un aviso previo, una sola vez;
 *  - en prueba y con la prueba terminada: pasa al ciclo mensual y factura el
 *    primer cobro, con el precio mensual del plan;
 *  - con el pago pendiente y ya vencido: un aviso de mora, una sola vez.
 *
 * El precio sale del plan en el ciclo (la tarifa nueva llega en la renovación) y
 * el cupón de la suscripción descuenta lo que su tipo dice, con
 * {@see CalculadoraDeDescuento}. Si el cobro sale en cero (meses gratis) la factura
 * queda pagada y la suscripción al día: no hay nada que confirmar. Todo cambio de
 * estado se hace con el taller y la suscripción bloqueados, así que dos corridas a
 * la vez no facturan dos veces; la base lo refuerza con un índice único por periodo.
 */
final class RenovacionDeTaller
{
    /** Con cuántos días de anticipación se avisa de que se acerca el cobro. */
    public const DIAS_DE_AVISO_PREVIO = 3;

    private const FORMATO_DE_FECHA = 'D [de] MMMM [de] YYYY';

    private const TABLA_DE_AVISOS = 'plataforma.avisos_de_cobro';

    public function __construct(
        private readonly CambioDePlan $cambio,
        private readonly CalculadoraDeDescuento $descuentos,
        private readonly AvisosDePlan $avisos,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * @param  CarbonImmutable  $hoy  el día del taller, a las 00:00 en su zona horaria
     */
    public function revisar(Taller $taller, CarbonImmutable $hoy): ResumenDeRenovacion
    {
        $suscripcion = Suscripcion::query()
            ->where('taller_id', $taller->getKey())
            ->vigentes()
            ->with(['plan', 'cupon'])
            ->first();

        if ($suscripcion === null || ! $this->cobra($suscripcion)) {
            return new ResumenDeRenovacion;
        }

        return match ($suscripcion->estado) {
            EstadoSuscripcion::Prueba => $this->alTerminarLaPrueba($taller, $suscripcion, $hoy),
            EstadoSuscripcion::AlDia => $this->alRenovar($taller, $suscripcion, $hoy),
            EstadoSuscripcion::Pendiente => $this->enMora($taller, $suscripcion, $hoy),
            default => new ResumenDeRenovacion,
        };
    }

    /**
     * Solo cobran los planes de pago en ciclo mensual, anual o de prueba; el Gratis y las cortesías no.
     */
    private function cobra(Suscripcion $suscripcion): bool
    {
        return ! $suscripcion->plan->esGratis()
            && in_array($suscripcion->ciclo, [CicloDeSuscripcion::Mensual->value, CicloDeSuscripcion::Anual->value, CicloDeSuscripcion::Prueba->value], true);
    }

    private function alRenovar(Taller $taller, Suscripcion $suscripcion, CarbonImmutable $hoy): ResumenDeRenovacion
    {
        if ($suscripcion->proximo_cobro_el === null || $suscripcion->ciclo === CicloDeSuscripcion::Prueba->value) {
            return new ResumenDeRenovacion;
        }

        $dias = $this->diasDesde($hoy, $suscripcion->proximo_cobro_el);

        return match (true) {
            $dias <= 0 => $this->facturar($taller, $suscripcion, $hoy, finDePrueba: false),
            $dias <= self::DIAS_DE_AVISO_PREVIO => $this->avisarQueSeRenueva($taller, $suscripcion),
            default => new ResumenDeRenovacion,
        };
    }

    private function alTerminarLaPrueba(Taller $taller, Suscripcion $suscripcion, CarbonImmutable $hoy): ResumenDeRenovacion
    {
        if ($suscripcion->ciclo !== CicloDeSuscripcion::Prueba->value
            || $suscripcion->prueba_termina_el === null
            || $this->diasDesde($hoy, $suscripcion->prueba_termina_el) > 0) {
            return new ResumenDeRenovacion;
        }

        return $this->facturar($taller, $suscripcion, $hoy, finDePrueba: true);
    }

    private function enMora(Taller $taller, Suscripcion $suscripcion, CarbonImmutable $hoy): ResumenDeRenovacion
    {
        if ($suscripcion->proximo_cobro_el === null || $this->diasDesde($hoy, $suscripcion->proximo_cobro_el) >= 0) {
            return new ResumenDeRenovacion;
        }

        $vencio = $suscripcion->proximo_cobro_el;

        $nuevo = DB::transaction(function () use ($taller, $suscripcion, $vencio): bool {
            if (! $this->anotarAviso($taller, $suscripcion, 'mora', $vencio)) {
                return false;
            }

            $this->avisos->alTaller(
                $taller,
                'plan.pago_vencido',
                "El pago de {$suscripcion->plan->nombre} venció el ".$vencio->isoFormat(self::FORMATO_DE_FECHA).'. Regularizalo hasta el '
                    .$vencio->copy()->addDays(MoraDelTaller::DIAS_DE_GRACIA)->isoFormat(self::FORMATO_DE_FECHA).' para no perder la edición de tu taller.',
                TonoNotificacion::Alerta,
                ['suscripcion' => $suscripcion->uuid],
                porCorreo: true,
            );

            return true;
        });

        return new ResumenDeRenovacion(avisosDeMora: $nuevo ? 1 : 0);
    }

    private function avisarQueSeRenueva(Taller $taller, Suscripcion $suscripcion): ResumenDeRenovacion
    {
        $ciclo = CicloDeSuscripcion::from($suscripcion->ciclo);
        $cobro = $this->cobro($suscripcion, $ciclo, $suscripcion->proximo_cobro_el);

        if ($cobro === null) {
            return new ResumenDeRenovacion(omitidas: 1);
        }

        $nuevo = DB::transaction(function () use ($taller, $suscripcion, $cobro): bool {
            if (! $this->anotarAviso($taller, $suscripcion, 'previo', $suscripcion->proximo_cobro_el)) {
                return false;
            }

            $this->avisos->alTaller(
                $taller,
                'plan.renovacion_proxima',
                'Tu plan se renueva el '.$suscripcion->proximo_cobro_el->isoFormat(self::FORMATO_DE_FECHA).' por '.Quetzales::formato($cobro->totalCentavos, compacto: false).'.',
                TonoNotificacion::Info,
                ['suscripcion' => $suscripcion->uuid],
                porCorreo: true,
            );

            return true;
        });

        return new ResumenDeRenovacion(avisosPrevios: $nuevo ? 1 : 0);
    }

    /**
     * Genera la factura del cobro que toca y deja la suscripción lista para que Crokis confirme el pago.
     */
    private function facturar(Taller $taller, Suscripcion $suscripcion, CarbonImmutable $hoy, bool $finDePrueba): ResumenDeRenovacion
    {
        $resultado = DB::transaction(function () use ($taller, $suscripcion, $hoy, $finDePrueba): ?array {
            $this->cambio->bloquearTaller($taller);

            $actual = Suscripcion::query()->with(['plan', 'cupon'])->lockForUpdate()->find($suscripcion->getKey());
            $vence = $this->vencimiento($actual, $finDePrueba);

            // Otra corrida pudo adelantarse: solo se factura lo que sigue vigente, en su estado y ya vencido.
            if ($vence === null
                || ! $actual->vigente
                || $actual->estado !== ($finDePrueba ? EstadoSuscripcion::Prueba : EstadoSuscripcion::AlDia)
                || $this->diasDesde($hoy, $vence) > 0
                || Factura::query()->where('suscripcion_id', $actual->getKey())->where('periodo_inicia_el', $vence->toDateString())->where('estado', '!=', 'anulada')->exists()) {
                return null;
            }

            $ciclo = $finDePrueba ? CicloDeSuscripcion::Mensual : CicloDeSuscripcion::from($actual->ciclo);
            $cobro = $this->cobro($actual, $ciclo, $vence);

            if ($cobro === null) {
                return ['omitida' => true];
            }

            $factura = $this->crearFactura($taller, $actual, $ciclo, $cobro, $hoy, $vence, $finDePrueba);
            $sinCobro = $cobro->totalCentavos === 0;

            $actual->forceFill([
                'ciclo' => $ciclo->value,
                'monto_centavos' => $cobro->precioCentavos,
                'proximo_cobro_el' => $sinCobro ? $this->cambio->proximoCobro($ciclo, $vence) : $vence,
                'estado' => $sinCobro ? EstadoSuscripcion::AlDia : EstadoSuscripcion::Pendiente,
            ])->save();

            $this->anotarFactura($taller, $actual, $factura, $cobro, $finDePrueba, $sinCobro);

            return ['factura' => $factura, 'suscripcion' => $actual, 'cobro' => $cobro, 'sinCobro' => $sinCobro];
        });

        if ($resultado === null) {
            return new ResumenDeRenovacion;
        }

        if (isset($resultado['omitida'])) {
            return new ResumenDeRenovacion(omitidas: 1);
        }

        /** @var Factura $factura */
        $factura = $resultado['factura'];

        if (! $resultado['sinCobro']) {
            $this->avisarDeLaFactura($taller, $resultado['suscripcion'], $factura);
        }

        return new ResumenDeRenovacion(
            facturas: $resultado['sinCobro'] ? 0 : 1,
            pruebasTerminadas: $finDePrueba ? 1 : 0,
            sinCobro: $resultado['sinCobro'] ? 1 : 0,
            talleresFacturados: $resultado['sinCobro'] ? [] : [$taller->nombre],
        );
    }

    /**
     * El día en que vence el cobro: el próximo cobro de la suscripción o, al terminar la prueba, el día en que terminó.
     */
    private function vencimiento(?Suscripcion $suscripcion, bool $finDePrueba): ?Carbon
    {
        if ($suscripcion === null) {
            return null;
        }

        return $finDePrueba
            ? ($suscripcion->prueba_termina_el ?? $suscripcion->proximo_cobro_el)
            : $suscripcion->proximo_cobro_el;
    }

    /**
     * Lo que se cobra en un ciclo con el cupón puesto; nulo si el plan no tiene precio en ese ciclo
     * (por ejemplo, perdió su precio anual): no hay qué facturar y se deja para que alguien lo revise.
     */
    private function cobro(Suscripcion $suscripcion, CicloDeSuscripcion $ciclo, Carbon $fecha): ?PrimerCobro
    {
        $precio = $this->cambio->montoDelCiclo($suscripcion->plan, $ciclo);

        if ($precio === 0) {
            return null;
        }

        $subtotal = $suscripcion->cupon === null ? $precio : $this->descuentos->aplicar($suscripcion, $suscripcion->cupon, $ciclo, $fecha);

        return PrimerCobro::de($precio, $subtotal);
    }

    private function crearFactura(Taller $taller, Suscripcion $suscripcion, CicloDeSuscripcion $ciclo, PrimerCobro $cobro, CarbonImmutable $hoy, Carbon $vence, bool $finDePrueba): Factura
    {
        $descuenta = $cobro->descuentoCentavos() > 0;

        $factura = Factura::query()->create([
            'taller_id' => $taller->getKey(),
            'suscripcion_id' => $suscripcion->getKey(),
            'fecha' => $hoy->toDateString(),
            'concepto' => Str::limit("{$suscripcion->plan->nombre} — ".($finDePrueba ? 'primer cobro del plan ' : 'renovación del plan ').Str::lower($ciclo->etiqueta()), 160, ''),
            'nit' => $taller->nit,
            'periodo_inicia_el' => $vence->toDateString(),
            'periodo_termina_el' => $this->cambio->proximoCobro($ciclo, $vence)->subDay()->toDateString(),
            'descuento_centavos' => $cobro->descuentoCentavos(),
            'cupon_codigo' => $descuenta ? $suscripcion->cupon?->codigo : null,
            'subtotal_centavos' => $cobro->subtotalCentavos,
            'iva_centavos' => $cobro->ivaCentavos,
            'total_centavos' => $cobro->totalCentavos,
            'estado' => $cobro->totalCentavos === 0 ? 'pagada' : 'pendiente',
            'pagada_at' => $cobro->totalCentavos === 0 ? now() : null,
        ]);

        // El número lo da la base: se vuelve a leer para tenerlo.
        return $factura->refresh();
    }

    private function anotarFactura(Taller $taller, Suscripcion $suscripcion, Factura $factura, PrimerCobro $cobro, bool $finDePrueba, bool $sinCobro): void
    {
        $evento = match (true) {
            $finDePrueba => 'plan.prueba_terminada',
            $sinCobro => 'plan.renovacion_sin_cobro',
            default => 'plan.factura_generada',
        };

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_PLAN,
            $evento,
            match ($evento) {
                'plan.prueba_terminada' => "Terminó la prueba de {$taller->nombre}: factura {$factura->numeroImpreso()} del primer cobro",
                'plan.renovacion_sin_cobro' => "Renovó la suscripción de {$taller->nombre} sin costo: factura {$factura->numeroImpreso()}",
                default => "Generó el comprobante de cobro {$factura->numeroImpreso()} de {$taller->nombre}",
            },
            "{$suscripcion->plan->nombre}. Periodo: {$factura->periodo_inicia_el->toDateString()} al {$factura->periodo_termina_el->toDateString()}. Total: ".Quetzales::formato($cobro->totalCentavos, compacto: false).'.',
            $factura,
            [
                'plan' => $suscripcion->plan->clave,
                'ciclo' => $suscripcion->ciclo,
                'subtotal_centavos' => $cobro->subtotalCentavos,
                'total_centavos' => $cobro->totalCentavos,
                'cupon' => $factura->cupon_codigo,
            ],
            tallerId: $taller->getKey(),
        );
    }

    private function avisarDeLaFactura(Taller $taller, Suscripcion $suscripcion, Factura $factura): void
    {
        $this->avisos->alTaller(
            $taller,
            'plan.factura_generada',
            "Ya está el comprobante de cobro {$factura->numeroImpreso()} de {$suscripcion->plan->nombre} por ".Quetzales::formato($factura->total_centavos, compacto: false)
                .'. Vence el '.$factura->periodo_inicia_el->isoFormat(self::FORMATO_DE_FECHA).'.',
            TonoNotificacion::Aviso,
            ['suscripcion' => $suscripcion->uuid, 'factura' => $factura->uuid],
            porCorreo: true,
        );
    }

    /**
     * Deja constancia del aviso y dice si es nuevo: la restricción única de la tabla decide, así que
     * dos corridas a la vez no avisan dos veces.
     */
    private function anotarAviso(Taller $taller, Suscripcion $suscripcion, string $tipo, Carbon $cobroEl): bool
    {
        return DB::table(self::TABLA_DE_AVISOS)
            ->insertOrIgnoreReturning(
                [['taller_id' => $taller->getKey(), 'suscripcion_id' => $suscripcion->getKey(), 'tipo' => $tipo, 'cobro_el' => $cobroEl->toDateString()]],
                ['id'],
                ['suscripcion_id', 'tipo', 'cobro_el'],
            )
            ->isNotEmpty();
    }

    /**
     * Días del día `$fecha` respecto de `$hoy` (negativos si ya pasó), sin zonas horarias de por medio.
     */
    private function diasDesde(CarbonImmutable $hoy, Carbon $fecha): int
    {
        return (int) CarbonImmutable::parse($hoy->toDateString(), 'UTC')->diffInDays(CarbonImmutable::parse($fecha->toDateString(), 'UTC'), false);
    }
}
