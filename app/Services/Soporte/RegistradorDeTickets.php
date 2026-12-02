<?php

namespace App\Services\Soporte;

use App\Enums\CanalDeTicket;
use App\Enums\EstadoDeTicket;
use App\Enums\EstadoUsuario;
use App\Enums\OrigenDeMensaje;
use App\Enums\PrioridadDeTicket;
use App\Enums\TemaDeTicket;
use App\Enums\TipoUsuario;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\Ticket;
use App\Services\Auditoria\Bitacora;
use App\Services\Comunicacion\Notificador;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * «Escribir a soporte»: abre el ticket de un taller con su primer mensaje y
 * avisa al equipo de Crokis que lo atiende. Quien llama ya comprobó el permiso
 * `ayuda.ver` (todos los roles del taller pueden escribir) y el taller del
 * contexto es el dueño del ticket.
 *
 * Cada persona puede abrir hasta cinco tickets por hora: es un freno contra el
 * envío repetido, no un límite de uso.
 */
final class RegistradorDeTickets
{
    public const LIMITE_POR_HORA = 5;

    public const LARGO_MAXIMO_DEL_ASUNTO = 200;

    public const LARGO_MAXIMO_DEL_DETALLE = 5000;

    public const CATEGORIA_BITACORA = 'soporte';

    public const AVISO_TICKET_NUEVO = 'soporte.ticket_nuevo';

    /** Quienes reciben el aviso de un ticket nuevo: las cuentas internas con este permiso. */
    public const PERMISO_DE_ATENCION = 'admin.soporte.atender';

    private const MENSAJES = [
        'tema.required' => 'Elegí sobre qué es tu consulta.',
        'tema.enum' => 'Elegí sobre qué es tu consulta.',
        'asunto.required' => 'Escribí el asunto para saber de qué se trata.',
        'asunto.max' => 'El asunto no puede tener más de :max caracteres.',
        'detalle.max' => 'El detalle no puede tener más de :max caracteres.',
    ];

    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly Bitacora $bitacora,
        private readonly Notificador $notificador,
    ) {}

    /**
     * @param  string  $tema  valor de {@see TemaDeTicket}
     * @param  string|null  $detalle  si viene, es el primer mensaje del ticket
     * @param  string  $pantallaOrigen  la pantalla desde la que escribió la persona
     *
     * @throws ValidationException cuando falta el asunto, algo es muy largo o ya llegó al límite por hora
     */
    public function abrir(Usuario $autor, string $tema, string $asunto, ?string $detalle, string $pantallaOrigen): Ticket
    {
        $taller = $this->contexto->taller() ?? throw new LogicException('No se puede escribir a soporte sin un taller en el contexto.');

        $datos = Validator::make(
            ['tema' => $tema, 'asunto' => trim($asunto), 'detalle' => trim((string) $detalle)],
            [
                'tema' => ['required', Rule::enum(TemaDeTicket::class)],
                'asunto' => ['required', 'string', 'max:'.self::LARGO_MAXIMO_DEL_ASUNTO],
                'detalle' => ['nullable', 'string', 'max:'.self::LARGO_MAXIMO_DEL_DETALLE],
            ],
            self::MENSAJES,
        )->validate();

        $clave = "soporte.ticket:{$autor->getKey()}";

        $ticket = RateLimiter::attempt(
            $clave,
            self::LIMITE_POR_HORA,
            fn (): Ticket => DB::transaction(fn (): Ticket => $this->crear($taller, $autor, $datos, $pantallaOrigen)),
            3600,
        );

        if ($ticket === false) {
            throw ValidationException::withMessages(['limite' => $this->mensajeDeLimite(RateLimiter::availableIn($clave))]);
        }

        return $ticket;
    }

    /**
     * «Soporte prioritario» es un beneficio del plan: sus tickets entran con prioridad alta.
     */
    private function tienePlanConSoportePrioritario(Taller $taller): bool
    {
        return (bool) $taller->suscripcionVigente()->with('plan')->first()?->plan?->incluye_soporte_prioritario;
    }

    /**
     * @param  array{tema: string, asunto: string, detalle: string|null}  $datos
     */
    private function crear(Taller $taller, Usuario $autor, array $datos, string $pantallaOrigen): Ticket
    {
        $ticket = Ticket::query()->create([
            'taller_id' => $taller->getKey(),
            'autor_id' => $autor->getKey(),
            'asunto' => $datos['asunto'],
            'tema' => TemaDeTicket::from($datos['tema']),
            'pantalla_origen' => mb_substr($pantallaOrigen, 0, 60),
            'estado' => EstadoDeTicket::Abierto,
            'prioridad' => $this->tienePlanConSoportePrioritario($taller) ? PrioridadDeTicket::Alta : PrioridadDeTicket::Media,
            'canal' => CanalDeTicket::Hilo,
        ]);

        // El número lo asigna la base con una secuencia: se lee de vuelta.
        $ticket->refresh();

        if (filled($datos['detalle'])) {
            MensajeTicket::query()->create([
                'taller_id' => $taller->getKey(),
                'ticket_id' => $ticket->getKey(),
                'origen' => OrigenDeMensaje::Taller,
                'autor_id' => $autor->getKey(),
                'texto' => $datos['detalle'],
            ]);
        }

        $this->bitacora->registrar(
            self::CATEGORIA_BITACORA,
            'soporte.ticket_creado',
            "Escribió a soporte: {$ticket->numeroVisible()} {$ticket->asunto}",
            sujeto: $ticket,
            datos: ['numero' => $ticket->numero, 'tema' => $ticket->tema->value, 'pantalla' => $ticket->pantalla_origen],
            actor: $autor,
            tallerId: $taller->getKey(),
        );

        $this->avisarAlEquipo($ticket, $taller);

        return $ticket;
    }

    private function avisarAlEquipo(Ticket $ticket, Taller $taller): void
    {
        $url = route('admin.soporte');

        foreach ($this->quienesAtienden() as $persona) {
            $this->notificador->avisar(
                $persona,
                self::AVISO_TICKET_NUEVO,
                "Ticket {$ticket->numeroVisible()} de {$taller->nombre}: {$ticket->asunto}",
                TonoNotificacion::Info,
                url: $url,
                datos: ['ticket' => $ticket->uuid, 'numero' => $ticket->numero, 'taller' => $taller->nombre],
            );
        }
    }

    /**
     * Las cuentas internas activas cuyo rol puede atender tickets. Son cuentas
     * de Crokis, sin taller: se buscan con el ámbito de la plataforma.
     *
     * @return Collection<int, Usuario>
     */
    private function quienesAtienden(): Collection
    {
        return $this->contexto->comoPlataforma(
            fn (): Collection => Usuario::query()
                ->where('tipo', TipoUsuario::Interno)
                ->where('estado', EstadoUsuario::Activo)
                ->whereHas('rolInterno.permisos', fn (Builder $permisos) => $permisos->where('clave', self::PERMISO_DE_ATENCION))
                ->orderBy('id')
                ->get(),
        );
    }

    private function mensajeDeLimite(int $segundos): string
    {
        $minutos = max(1, (int) ceil($segundos / 60));

        return 'Ya enviaste '.self::LIMITE_POR_HORA.' consultas en la última hora. '
            .'Podés escribir otra en '.$minutos.' '.($minutos === 1 ? 'minuto' : 'minutos').'; mientras tanto, te contestamos las que ya mandaste.';
    }
}
