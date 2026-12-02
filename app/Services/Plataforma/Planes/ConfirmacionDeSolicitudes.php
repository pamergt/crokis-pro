<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoDeSolicitud;
use App\Enums\EstadoSuscripcion;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Suscripcion;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * El lado de Crokis del flujo «subir de plan» sin pasarela: el equipo confirma a
 * mano el pago de una solicitud de un taller (`SolicitudesDePlan`) o la rechaza.
 *
 * Activar cierra la suscripción vigente del taller (queda de historial, como en
 * `CambioDePlan`), deja la solicitud como la vigente y al día con su próximo
 * cobro, salda su factura, consume un uso del cupón y avisa al taller. Rechazar
 * la cierra con su motivo, anula la factura y avisa. Todo en una transacción con
 * el taller y la solicitud bloqueados: pulsar dos veces no consume dos usos.
 *
 * Quien llama ya comprobó `admin.planes.gestionar`.
 */
final class ConfirmacionDeSolicitudes
{
    public const MOTIVO_MINIMO = 5;

    public const MOTIVO_MAXIMO = 200;

    public function __construct(
        private readonly CambioDePlan $cambio,
        private readonly AvisosDePlan $avisos,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * @throws ValidationException si la solicitud ya no está abierta o ya no se puede asignar su plan
     */
    public function activar(Suscripcion $solicitud, Usuario $actor): Suscripcion
    {
        $activada = DB::transaction(function () use ($solicitud, $actor): Suscripcion {
            $taller = $this->cambio->bloquearTaller($solicitud->taller_id);
            $solicitud = $this->abierta($solicitud);

            $plan = $solicitud->plan;
            $ciclo = CicloDeSuscripcion::from($solicitud->ciclo);

            if ($plan->trashed()) {
                throw ValidationException::withMessages(['solicitud' => 'El plan de esta solicitud ya no existe. Rechazala para avisarle al taller.']);
            }

            $this->cambio->exigirCombinacion($plan, $ciclo);
            $this->consumirCupon($solicitud);

            $anterior = $this->cambio->cerrarVigente($taller);
            $hoy = today();

            $solicitud->forceFill([
                'vigente' => true,
                'estado' => EstadoSuscripcion::AlDia,
                'monto_centavos' => $this->cambio->montoDelCiclo($plan, $ciclo),
                'inicia_el' => $hoy,
                'proximo_cobro_el' => $this->cambio->proximoCobro($ciclo, $hoy),
                'solicitud_estado' => EstadoDeSolicitud::Activada,
                'solicitud_resuelta_at' => now(),
            ])->save();

            Factura::query()
                ->where('suscripcion_id', $solicitud->getKey())
                ->where('estado', 'pendiente')
                ->update(['estado' => 'pagada', 'pagada_at' => now()]);

            $this->cambio->anotarCambio($taller, $plan, $ciclo, $solicitud, $anterior, $actor, 'Lo pidió el taller y el equipo confirmó el pago.');

            return $solicitud;
        });

        $this->avisos->alTaller(
            $activada->taller,
            'plan.solicitud_activada',
            "Crokis confirmó tu pago: tu taller ya está en {$activada->plan->nombre}, ".Str::lower(CicloDeSuscripcion::from($activada->ciclo)->etiqueta()).'.',
            TonoNotificacion::Exito,
            ['suscripcion' => $activada->uuid],
        );

        return $activada;
    }

    /**
     * @throws ValidationException si el motivo no sirve o la solicitud ya no está abierta
     */
    public function rechazar(Suscripcion $solicitud, string $motivo, Usuario $actor): void
    {
        $motivo = trim($motivo);

        if (mb_strlen($motivo) < self::MOTIVO_MINIMO || mb_strlen($motivo) > self::MOTIVO_MAXIMO) {
            throw ValidationException::withMessages([
                'motivo' => 'Contale al taller por qué (entre '.self::MOTIVO_MINIMO.' y '.self::MOTIVO_MAXIMO.' caracteres).',
            ]);
        }

        $rechazada = DB::transaction(function () use ($solicitud, $motivo, $actor): Suscripcion {
            $taller = $this->cambio->bloquearTaller($solicitud->taller_id);
            $solicitud = $this->abierta($solicitud);

            $solicitud->forceFill([
                'estado' => EstadoSuscripcion::Cancelada,
                'cancelada_at' => now(),
                'solicitud_estado' => EstadoDeSolicitud::Rechazada,
                'solicitud_motivo' => $motivo,
                'solicitud_resuelta_at' => now(),
            ])->save();

            Factura::query()->where('suscripcion_id', $solicitud->getKey())->where('estado', 'pendiente')->update(['estado' => 'anulada']);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.solicitud_rechazada',
                "Rechazó la solicitud de {$taller->nombre} para pasar a {$solicitud->plan->nombre}",
                "Motivo: {$motivo}",
                $solicitud,
                ['plan' => $solicitud->plan->clave, 'ciclo' => $solicitud->ciclo],
                $actor,
                $taller->getKey(),
            );

            return $solicitud;
        });

        $this->avisos->alTaller(
            $rechazada->taller,
            'plan.solicitud_rechazada',
            "Crokis no pudo confirmar tu solicitud para pasar a {$rechazada->plan->nombre}. Motivo: {$motivo}. Tu plan sigue igual.",
            TonoNotificacion::Aviso,
            ['suscripcion' => $rechazada->uuid],
        );
    }

    /**
     * La solicitud con su fila bloqueada y lista para resolverse.
     *
     * @throws ValidationException
     */
    private function abierta(Suscripcion $solicitud): Suscripcion
    {
        $actual = Suscripcion::query()->with(['plan', 'taller'])->lockForUpdate()->find($solicitud->getKey());

        if ($actual === null || ! $actual->esSolicitudAbierta()) {
            throw ValidationException::withMessages(['solicitud' => 'Esa solicitud ya no está abierta: otra persona del equipo o el propio taller la resolvió.']);
        }

        return $actual;
    }

    /**
     * Suma un uso al cupón de la solicitud, con su fila bloqueada y sin pasar de su límite.
     *
     * @throws ValidationException
     */
    private function consumirCupon(Suscripcion $solicitud): void
    {
        if ($solicitud->cupon_id === null) {
            return;
        }

        $cupon = Cupon::query()->lockForUpdate()->find($solicitud->cupon_id);

        if ($cupon === null) {
            return;
        }

        if ($cupon->estaAgotado()) {
            throw ValidationException::withMessages(['solicitud' => "El cupón {$cupon->codigo} ya no tiene usos disponibles. Rechazá la solicitud para que el taller la pida de nuevo sin él."]);
        }

        $cupon->forceFill(['usos' => $cupon->usos + 1])->save();
    }
}
