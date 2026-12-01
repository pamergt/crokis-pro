<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use App\Services\Comunicacion\Notificador;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suspender y reactivar un taller. Mientras está suspendido su equipo no
 * puede entrar (ver EstablecerTallerActual); al reactivarlo vuelve al
 * estado en que estaba. Quien llama ya comprobó `admin.talleres.gestionar`.
 */
final class EstadoDelTaller
{
    public const MOTIVO_MINIMO = 5;

    public const MOTIVO_MAXIMO = 255;

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Notificador $notificador,
    ) {}

    /**
     * @throws ValidationException si el motivo no sirve o el taller ya está suspendido
     */
    public function suspender(Taller $taller, string $motivo, Usuario $actor): void
    {
        $motivo = trim($motivo);

        if (mb_strlen($motivo) < self::MOTIVO_MINIMO || mb_strlen($motivo) > self::MOTIVO_MAXIMO) {
            throw ValidationException::withMessages([
                'motivo' => 'Contá por qué lo suspendés (entre '.self::MOTIVO_MINIMO.' y '.self::MOTIVO_MAXIMO.' caracteres).',
            ]);
        }

        DB::transaction(function () use ($taller, $motivo, $actor): void {
            $taller = $this->bloquear($taller);

            if ($taller->estaSuspendido()) {
                throw ValidationException::withMessages(['estado' => 'El taller ya está suspendido.']);
            }

            $taller->forceFill([
                'estado_previo' => $taller->estado,
                'estado' => EstadoTaller::Suspendido,
                'suspendido_at' => now(),
                'motivo_suspension' => $motivo,
            ])->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'taller.suspendido',
                "Suspendió {$taller->nombre}",
                "Motivo: {$motivo}",
                sujeto: $taller,
                actor: $actor,
                tallerId: $taller->getKey(),
            );
        });
    }

    /**
     * @throws ValidationException si el taller no está suspendido
     */
    public function reactivar(Taller $taller, Usuario $actor): void
    {
        DB::transaction(function () use ($taller, $actor): void {
            $taller = $this->bloquear($taller);

            if (! $taller->estaSuspendido()) {
                throw ValidationException::withMessages(['estado' => 'El taller no está suspendido.']);
            }

            $dueno = $this->duenoPrincipal($taller);
            $destino = $this->estadoAlReactivar($taller, $dueno);

            $taller->forceFill([
                'estado' => $destino,
                'estado_previo' => null,
                'suspendido_at' => null,
                'motivo_suspension' => null,
            ])->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'taller.reactivado',
                "Reactivó {$taller->nombre}",
                'Vuelve a: '.$destino->etiqueta(),
                sujeto: $taller,
                actor: $actor,
                tallerId: $taller->getKey(),
            );

            if ($dueno?->estado === EstadoMembresia::Activo) {
                $this->notificador->avisar(
                    $dueno->usuario,
                    tipo: 'taller.reactivado',
                    titulo: "{$taller->nombre} volvió a estar activo: tu equipo ya puede entrar.",
                    tono: TonoNotificacion::Exito,
                    tallerId: $taller->getKey(),
                );
            }
        });
    }

    /**
     * El taller antes de suspenderse. Si estaba pendiente y mientras tanto su
     * dueño activó la cuenta, vuelve activo.
     */
    private function estadoAlReactivar(Taller $taller, ?Membresia $dueno): EstadoTaller
    {
        $previo = $taller->estado_previo;

        if ($previo === null || $previo === EstadoTaller::Suspendido) {
            return EstadoTaller::Activo;
        }

        return $previo === EstadoTaller::Pendiente && $dueno?->estado === EstadoMembresia::Activo
            ? EstadoTaller::Activo
            : $previo;
    }

    private function duenoPrincipal(Taller $taller): ?Membresia
    {
        return Membresia::query()
            ->with('usuario')
            ->where('taller_id', $taller->getKey())
            ->where('es_principal', true)
            ->first();
    }

    /**
     * El taller recién leído y bloqueado hasta el final de la transacción:
     * dos personas del equipo no pueden suspenderlo a la vez.
     */
    private function bloquear(Taller $taller): Taller
    {
        return Taller::query()->whereKey($taller->getKey())->lockForUpdate()->firstOrFail();
    }
}
