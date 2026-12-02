<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Suscripcion;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lo que el equipo le hace a la suscripción en curso de un taller: cancelarla
 * o marcarla como pagada. Cambiar de plan es de `CambioDePlan`. Quien llama ya
 * comprobó el permiso `admin.planes.gestionar`; cada acción es transaccional y
 * deja su registro en la bitácora (`plan.suscripcion_*`).
 */
final class GestorDeSuscripciones
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly AvisosDePlan $avisos,
    ) {}

    /**
     * @throws ValidationException si ya está cancelada o ya no es la vigente
     */
    public function cancelar(Suscripcion $suscripcion, Usuario $actor): void
    {
        DB::transaction(function () use ($suscripcion, $actor): void {
            $suscripcion = $this->vigente($suscripcion);

            if ($suscripcion->estado === EstadoSuscripcion::Cancelada) {
                throw ValidationException::withMessages(['suscripcion' => 'Esa suscripción ya está cancelada.']);
            }

            $suscripcion->forceFill([
                'estado' => EstadoSuscripcion::Cancelada,
                'cancelada_at' => now(),
                'proximo_cobro_el' => null,
            ])->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.suscripcion_cancelada',
                "Canceló la suscripción de {$suscripcion->taller->nombre}",
                sujeto: $suscripcion,
                actor: $actor,
                tallerId: $suscripcion->taller_id,
            );
        });
    }

    /**
     * El taller pagó: la suscripción vuelve a estar al día, el próximo cobro
     * pasa al ciclo siguiente, se saldan sus facturas pendientes y se le avisa
     * al Dueño. Con eso se levanta la mora y el taller vuelve a poder editar.
     *
     * @throws ValidationException si el pago no estaba pendiente
     */
    public function marcarPagada(Suscripcion $suscripcion, Usuario $actor): void
    {
        $pagada = DB::transaction(function () use ($suscripcion, $actor): Suscripcion {
            $suscripcion = $this->vigente($suscripcion);

            if ($suscripcion->estado !== EstadoSuscripcion::Pendiente) {
                throw ValidationException::withMessages(['suscripcion' => 'Solo se marca como pagada una suscripción con el pago pendiente.']);
            }

            $suscripcion->forceFill([
                'estado' => EstadoSuscripcion::AlDia,
                'proximo_cobro_el' => $this->siguienteCobro($suscripcion),
            ])->save();

            Factura::query()
                ->where('suscripcion_id', $suscripcion->getKey())
                ->where('estado', 'pendiente')
                ->update(['estado' => 'pagada', 'pagada_at' => now()]);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.suscripcion_pagada',
                "Marcó como pagada la suscripción de {$suscripcion->taller->nombre}",
                sujeto: $suscripcion,
                actor: $actor,
                tallerId: $suscripcion->taller_id,
            );

            return $suscripcion->load('plan');
        });

        $this->avisos->alTaller(
            $pagada->taller,
            'plan.pago_confirmado',
            "Crokis confirmó tu pago de {$pagada->plan->nombre}. Tu suscripción está al día y tu próximo cobro es el ".$pagada->proximo_cobro_el?->isoFormat('D [de] MMMM [de] YYYY').'.',
            TonoNotificacion::Exito,
            ['suscripcion' => $pagada->uuid],
            porCorreo: true,
        );
    }

    /**
     * La suscripción con su fila bloqueada. Solo la vigente se puede tocar: una anterior es historial.
     *
     * @throws ValidationException
     */
    private function vigente(Suscripcion $suscripcion): Suscripcion
    {
        $actual = Suscripcion::query()->with('taller')->lockForUpdate()->find($suscripcion->getKey());

        if ($actual === null || ! $actual->vigente) {
            throw ValidationException::withMessages(['suscripcion' => 'Esa suscripción ya no es la vigente del taller.']);
        }

        return $actual;
    }

    /**
     * Un ciclo después del cobro vencido; si ya pasó más de un ciclo, un ciclo desde hoy.
     */
    private function siguienteCobro(Suscripcion $suscripcion): ?Carbon
    {
        $anual = $suscripcion->ciclo === CicloDeSuscripcion::Anual->value;
        $avanzar = fn (Carbon $fecha): Carbon => $anual ? $fecha->copy()->addYearNoOverflow() : $fecha->copy()->addMonthNoOverflow();

        if ($suscripcion->ciclo === CicloDeSuscripcion::SinCobro->value) {
            return null;
        }

        $siguiente = $avanzar($suscripcion->proximo_cobro_el ?? today());

        return $siguiente->lte(today()) ? $avanzar(today()) : $siguiente;
    }
}
