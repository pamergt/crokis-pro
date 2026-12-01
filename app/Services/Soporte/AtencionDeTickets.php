<?php

namespace App\Services\Soporte;

use App\Enums\EstadoDeTicket;
use App\Enums\EstadoUsuario;
use App\Enums\OrigenDeMensaje;
use App\Enums\TipoUsuario;
use App\Enums\TonoNotificacion;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\Ticket;
use App\Notifications\Soporte\RespuestaDeSoporte;
use App\Services\Auditoria\Bitacora;
use App\Services\Comunicacion\Notificador;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Lo que el equipo de Crokis hace con un ticket: responder, cambiar su estado
 * y asignarlo. Quien llama ya comprobó `admin.soporte.atender`. Cada acción
 * lee el ticket con `lockForUpdate` dentro de una transacción, para que dos
 * personas atendiéndolo a la vez no se pisen, y queda en la bitácora.
 */
final class AtencionDeTickets
{
    public const PERMISO_ATENDER = 'admin.soporte.atender';

    public const LARGO_MAXIMO_DE_LA_RESPUESTA = 5000;

    /** Aviso de la campana del taller; es el nombre con el que la persona lo configura. */
    public const AVISO_RESPUESTA = 'respuesta_soporte';

    public const TIPO_DE_AVISO = 'soporte.respuesta';

    public const EVENTO_RESPONDIDO = 'soporte.respondido';

    public const EVENTO_ESTADO = 'soporte.estado';

    public const EVENTO_ASIGNADO = 'soporte.asignado';

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Notificador $notificador,
    ) {}

    /**
     * Las cuentas internas activas que pueden atender tickets: las únicas a
     * quienes se asigna uno.
     *
     * @return Collection<int, Usuario>
     */
    public function agentes(): Collection
    {
        return Usuario::query()
            ->where('tipo', TipoUsuario::Interno)
            ->where('estado', EstadoUsuario::Activo)
            ->whereHas('rolInterno.permisos', fn (Builder $permisos) => $permisos->where('clave', self::PERMISO_ATENDER))
            ->orderBy('id')
            ->get();
    }

    /**
     * Agrega la respuesta al hilo. El ticket pasa a «En progreso» (o a
     * «Resuelto» si `$resolver`), queda a nombre de quien responde si nadie lo
     * tenía y, la primera vez, se anota cuándo se contestó. Después le avisa
     * a quien escribió: campana y correo.
     *
     * @throws ValidationException si la respuesta está vacía o es muy larga
     */
    public function responder(string $uuid, Usuario $agente, string $respuesta, bool $resolver): Ticket
    {
        $texto = Validator::make(
            ['respuesta' => trim($respuesta)],
            ['respuesta' => ['required', 'string', 'max:'.self::LARGO_MAXIMO_DE_LA_RESPUESTA]],
            [
                'respuesta.required' => 'Escribí la respuesta antes de enviarla.',
                'respuesta.max' => 'La respuesta no puede tener más de :max caracteres.',
            ],
        )->validate()['respuesta'];

        $ticket = DB::transaction(function () use ($uuid, $agente, $texto, $resolver): Ticket {
            $ticket = $this->bloquear($uuid);
            $estadoAntes = $ticket->estado;
            $asignadoAntes = $ticket->asignado_a_id;
            $ahora = now();

            MensajeTicket::query()->create([
                'taller_id' => $ticket->taller_id,
                'ticket_id' => $ticket->getKey(),
                'origen' => OrigenDeMensaje::Crokis,
                'autor_id' => $agente->getKey(),
                'texto' => $texto,
            ]);

            $ticket->forceFill([
                'estado' => $resolver ? EstadoDeTicket::Resuelto : EstadoDeTicket::EnProgreso,
                'resuelto_at' => $resolver ? $ahora : null,
                'asignado_a_id' => $asignadoAntes ?? $agente->getKey(),
                'primera_respuesta_at' => $ticket->primera_respuesta_at ?? $ahora,
            ])->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_INTERNO,
                self::EVENTO_RESPONDIDO,
                "Respondió el ticket {$ticket->numeroVisible()}".($resolver ? ' y lo resolvió' : ''),
                sujeto: $ticket,
                datos: [
                    'numero' => $ticket->numero,
                    'estado_antes' => $estadoAntes->value,
                    'estado_despues' => $ticket->estado->value,
                    'asignado_antes' => $asignadoAntes,
                    'asignado_despues' => $ticket->asignado_a_id,
                ],
                actor: $agente,
                tallerId: $ticket->taller_id,
            );

            return $ticket;
        });

        $this->avisarAlAutor($ticket, $texto);

        return $ticket;
    }

    /**
     * Cambia el estado: «Resuelto» fija cuándo se resolvió y reabrirlo lo borra.
     */
    public function cambiarEstado(string $uuid, Usuario $agente, EstadoDeTicket $nuevo): Ticket
    {
        return DB::transaction(function () use ($uuid, $agente, $nuevo): Ticket {
            $ticket = $this->bloquear($uuid);
            $antes = $ticket->estado;

            if ($antes === $nuevo) {
                return $ticket;
            }

            $ticket->forceFill([
                'estado' => $nuevo,
                'resuelto_at' => $nuevo === EstadoDeTicket::Resuelto ? now() : null,
            ])->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_INTERNO,
                self::EVENTO_ESTADO,
                "Cambió el ticket {$ticket->numeroVisible()} de {$antes->etiqueta()} a {$nuevo->etiqueta()}",
                sujeto: $ticket,
                datos: ['numero' => $ticket->numero, 'antes' => $antes->value, 'despues' => $nuevo->value],
                actor: $agente,
                tallerId: $ticket->taller_id,
            );

            return $ticket;
        });
    }

    /**
     * Asigna el ticket a quien lo atiende, o lo deja sin asignar con `null`.
     *
     * @param  string|null  $agenteUuid  uuid de una persona de {@see agentes()}
     *
     * @throws ValidationException si esa persona no puede atender tickets
     */
    public function asignar(string $uuid, Usuario $actor, ?string $agenteUuid): Ticket
    {
        $agente = $agenteUuid === null ? null : $this->agentes()->firstWhere('uuid', $agenteUuid);

        if ($agenteUuid !== null && $agente === null) {
            throw ValidationException::withMessages(['asignado' => 'Esa persona no puede atender tickets.']);
        }

        return DB::transaction(function () use ($uuid, $actor, $agente): Ticket {
            $ticket = $this->bloquear($uuid);
            $antes = $ticket->asignado_a_id;

            if ($antes === $agente?->getKey()) {
                return $ticket;
            }

            $ticket->forceFill(['asignado_a_id' => $agente?->getKey()])->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_INTERNO,
                self::EVENTO_ASIGNADO,
                $agente === null
                    ? "Dejó sin asignar el ticket {$ticket->numeroVisible()}"
                    : "Asignó el ticket {$ticket->numeroVisible()} a {$agente->nombre}",
                sujeto: $ticket,
                datos: ['numero' => $ticket->numero, 'antes' => $antes, 'despues' => $agente?->getKey()],
                actor: $actor,
                tallerId: $ticket->taller_id,
            );

            return $ticket;
        });
    }

    private function bloquear(string $uuid): Ticket
    {
        return Ticket::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();
    }

    /**
     * La respuesta ya quedó guardada: si un aviso falla, se reporta y la
     * pantalla sigue (no se deshace lo que el equipo escribió).
     */
    private function avisarAlAutor(Ticket $ticket, string $respuesta): void
    {
        $autor = $ticket->load('autor')->autor;

        if ($autor === null) {
            return;
        }

        $this->sinInterrumpir(fn () => $this->notificador->avisar(
            $autor,
            self::TIPO_DE_AVISO,
            "Respondimos tu consulta {$ticket->numeroVisible()}",
            TonoNotificacion::Info,
            tallerId: $ticket->taller_id,
            url: route('taller.ayuda'),
            datos: ['ticket' => $ticket->uuid, 'numero' => $ticket->numero],
            aviso: self::AVISO_RESPUESTA,
        ));

        // El correo es la contestación a su propia consulta: no se apaga desde «Mi cuenta».
        if ($autor->estado !== EstadoUsuario::Desactivado) {
            $this->sinInterrumpir(fn () => $autor->notify(new RespuestaDeSoporte($ticket->numero, $ticket->taller_id, $respuesta)));
        }
    }

    private function sinInterrumpir(Closure $aviso): void
    {
        try {
            $aviso();
        } catch (Throwable $excepcion) {
            report($excepcion);
        }
    }
}
