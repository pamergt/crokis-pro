<?php

namespace App\Livewire\Admin;

use App\Enums\EstadoDeTicket;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\Ticket;
use App\Services\Soporte\AtencionDetalleDeTicket;
use App\Services\Soporte\AtencionDeTickets;
use App\Services\Soporte\RespuestasRapidas;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un ticket de soporte: el hilo con el taller, su ficha, y lo que el equipo
 * hace con él (responder, cambiar el estado, asignarlo).
 *
 * Ver exige `admin.soporte.ver`; responder, cambiar el estado y asignar exigen
 * `admin.soporte.atender`, también si se llama el método a mano. Las reglas
 * viven en {@see AtencionDeTickets}.
 */
#[Layout('components.layouts.admin', [
    'seccion' => 'soporte',
    'tituloCorto' => 'Soporte',
    'buscador' => 'Buscar ticket, taller o asunto',
    'buscadorEtiqueta' => 'Buscar ticket',
])]
class SoporteTicket extends Component
{
    use AuthorizesRequests;

    private const PERMISO_VER = 'admin.soporte.ver';

    private const PERMISO_ATENDER = AtencionDeTickets::PERMISO_ATENDER;

    /** Uuid del ticket: lo único que viaja del navegador, nunca el id numérico. */
    #[Locked]
    public string $ticket = '';

    /** La respuesta que se está escribiendo. */
    public string $borrador = '';

    /** Motivo por el que no se pudo cambiar el estado o la asignación. */
    #[Locked]
    public ?string $aviso = null;

    public function boot(): void
    {
        $this->authorize(self::PERMISO_VER);
    }

    public function mount(string $ticket, AtencionDetalleDeTicket $detalle): void
    {
        abort_unless(Str::isUuid($ticket), Response::HTTP_NOT_FOUND);

        // Un ticket que no existe es un 404 desde la primera carga.
        $detalle->ver($ticket);

        $this->ticket = $ticket;
    }

    public function responder(bool $resolver, AtencionDeTickets $atencion): void
    {
        $this->authorize(self::PERMISO_ATENDER);
        $this->aviso = null;

        $atencion->responder($this->ticket, $this->usuario(), $this->borrador, $resolver);

        $this->reset('borrador');
    }

    public function cambiarEstado(string $estado, AtencionDeTickets $atencion): void
    {
        $this->authorize(self::PERMISO_ATENDER);

        $this->sobreElTicket(fn () => $atencion->cambiarEstado(
            $this->ticket,
            $this->usuario(),
            EstadoDeTicket::tryFrom($estado) ?? throw ValidationException::withMessages(['estado' => 'Ese estado no existe.']),
        ));
    }

    /**
     * @param  string  $agente  uuid de quien lo atiende; vacío lo deja sin asignar
     */
    public function asignar(string $agente, AtencionDeTickets $atencion): void
    {
        $this->authorize(self::PERMISO_ATENDER);

        $this->sobreElTicket(fn () => $atencion->asignar($this->ticket, $this->usuario(), $agente === '' ? null : $agente));
    }

    /**
     * La búsqueda de la topbar no filtra un ticket: lleva a la bandeja con ese texto.
     */
    public function buscarEnLaBandeja(string $texto): void
    {
        $texto = trim($texto);

        $this->redirectRoute('admin.soporte', $texto === '' ? [] : ['q' => $texto], navigate: true);
    }

    public function render(AtencionDetalleDeTicket $detalle, AtencionDeTickets $atencion): View
    {
        $ficha = $detalle->ver($this->ticket);
        $ticket = $ficha['ticket'];
        $puedeAtender = $this->usuario()->can(self::PERMISO_ATENDER);

        return view('livewire.admin.soporte-ticket', [
            ...$ficha,
            'puedeAtender' => $puedeAtender,
            'estados' => EstadoDeTicket::cases(),
            'opcionesDeAsignacion' => $this->opcionesDeAsignacion($ticket, $atencion),
            'respuestasRapidas' => RespuestasRapidas::todas(),
            'urlDeTalleres' => Route::has('admin.talleres') ? route('admin.talleres') : route('admin.modulo', ['modulo' => 'talleres']),
            'puedeEntrarComo' => $this->usuario()->can('admin.talleres.entrar_como'),
        ])->layoutData(['subtitulo' => "Ticket {$ticket->numeroVisible()}"]);
    }

    /**
     * «Sin asignar» y quienes pueden atender; si quien lo tiene ya no puede,
     * sigue apareciendo para que el select diga la verdad.
     *
     * @return array<string, string>
     */
    private function opcionesDeAsignacion(Ticket $ticket, AtencionDeTickets $atencion): array
    {
        $opciones = ['' => 'Sin asignar'];

        foreach ($atencion->agentes() as $agente) {
            $opciones[$agente->uuid] = $agente->nombre;
        }

        if ($ticket->asignadoA !== null) {
            $opciones[$ticket->asignadoA->uuid] ??= $ticket->asignadoA->nombre;
        }

        return $opciones;
    }

    private function usuario(): Usuario
    {
        return Auth::user();
    }

    /**
     * Ejecuta un cambio sobre el ticket. Si una regla lo impide, muestra el
     * motivo en vez de dejar el select a medias.
     */
    private function sobreElTicket(Closure $cambio): void
    {
        $this->aviso = null;

        try {
            $cambio();
        } catch (ValidationException $excepcion) {
            $this->aviso = (string) collect($excepcion->errors())->flatten()->first();
        }
    }
}
