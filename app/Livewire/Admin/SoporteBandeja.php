<?php

namespace App\Livewire\Admin;

use App\Enums\EstadoDeTicket;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\Ticket;
use App\Services\Soporte\AtencionDeTickets;
use App\Services\Soporte\BandejaDeTickets;
use App\Services\Soporte\BandejaFechas;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Bandeja de soporte: los tickets que los talleres le escriben a Crokis, con
 * sus números, el filtro por estado y por quién los atiende, y el buscador de
 * la topbar. Es de solo lectura: cada fila lleva a su ticket.
 *
 * Carga diferida: responde de una vez con el skeleton y la lista llega en una
 * segunda petición. Exige `admin.soporte.ver`.
 */
#[Lazy]
#[Layout('components.layouts.admin', [
    'seccion' => 'soporte',
    'subtitulo' => 'Bandeja de tickets',
    'tituloCorto' => 'Soporte',
    'buscador' => 'Buscar ticket, taller o asunto',
    'buscadorEtiqueta' => 'Buscar ticket',
])]
class SoporteBandeja extends Component
{
    private const PERMISO_VER = 'admin.soporte.ver';

    /** Lo que se escribió en el buscador de la topbar. */
    #[Url(as: 'q', except: '')]
    public string $busqueda = '';

    /** TODOS o el valor de un estado. Se valida al leerlo: viene de la URL. */
    #[Url(except: BandejaDeTickets::TODOS)]
    public string $estado = BandejaDeTickets::TODOS;

    /** TODOS, MIOS, SIN_ASIGNAR o el uuid de quien atiende. Se valida al leerlo. */
    #[Url(except: BandejaDeTickets::TODOS)]
    public string $asignacion = BandejaDeTickets::TODOS;

    #[Locked]
    public int $limite = BandejaDeTickets::POR_PAGINA;

    public function boot(): void
    {
        $this->authorize(self::PERMISO_VER);
    }

    public function placeholder(): View
    {
        return view('livewire.admin.soporte-bandeja-cargando');
    }

    public function filtrarPorEstado(string $estado): void
    {
        $this->estado = $estado;
        $this->limite = BandejaDeTickets::POR_PAGINA;
    }

    public function verMas(): void
    {
        $this->limite += BandejaDeTickets::POR_PAGINA;
    }

    /**
     * Una búsqueda o una asignación nueva vuelven a la primera página.
     */
    public function updatedBusqueda(): void
    {
        $this->limite = BandejaDeTickets::POR_PAGINA;
    }

    public function updatedAsignacion(): void
    {
        $this->limite = BandejaDeTickets::POR_PAGINA;
    }

    public function render(BandejaDeTickets $bandeja, AtencionDeTickets $atencion): View
    {
        $usuario = $this->usuario();
        $resumen = $bandeja->resumen();
        $agentes = $atencion->agentes()->reject(fn (Usuario $agente): bool => $agente->is($usuario));

        $estado = EstadoDeTicket::tryFrom($this->estado)?->value ?? BandejaDeTickets::TODOS;
        $asignacion = $this->asignacionValida($agentes);

        $pagina = $resumen['total'] === 0
            ? ['tickets' => new Collection, 'hayMas' => false]
            : $bandeja->listar($usuario, $estado, $asignacion, $this->busqueda, $this->limite);

        return view('livewire.admin.soporte-bandeja', [
            'vacio' => $resumen['total'] === 0,
            'resumen' => $resumen,
            'chips' => $this->chips($resumen),
            'estado' => $estado,
            'asignacion' => $asignacion,
            'opcionesDeAsignacion' => $this->opcionesDeAsignacion($usuario, $agentes),
            'filas' => $pagina['tickets']->map(fn (Ticket $ticket): array => $this->fila($ticket, $usuario))->all(),
            'hayMas' => $pagina['hayMas'],
        ]);
    }

    /**
     * Los chips de estado con cuántos tickets tiene cada uno en toda la bandeja.
     *
     * @param  array{total: int, abiertos: int, enProgreso: int, resueltos: int}  $resumen
     * @return list<array{clave: string, etiqueta: string, punto: string|null, total: int}>
     */
    private function chips(array $resumen): array
    {
        return [
            ['clave' => BandejaDeTickets::TODOS, 'etiqueta' => 'Todos', 'punto' => null, 'total' => $resumen['total']],
            ...array_map(static fn (EstadoDeTicket $estado): array => [
                'clave' => $estado->value,
                'etiqueta' => $estado->etiqueta(),
                'punto' => $estado->colores()['punto'],
                'total' => match ($estado) {
                    EstadoDeTicket::Abierto => $resumen['abiertos'],
                    EstadoDeTicket::EnProgreso => $resumen['enProgreso'],
                    EstadoDeTicket::Resuelto => $resumen['resueltos'],
                },
            ], EstadoDeTicket::cases()),
        ];
    }

    private function usuario(): Usuario
    {
        return Auth::user();
    }

    /**
     * Lo que se pide en la URL solo vale si es una opción de la lista.
     *
     * @param  Collection<int, Usuario>  $agentes
     */
    private function asignacionValida(Collection $agentes): string
    {
        $fijas = [BandejaDeTickets::ASIGNACION_MIOS, BandejaDeTickets::ASIGNACION_SIN_ASIGNAR];

        return in_array($this->asignacion, $fijas, true) || $agentes->contains('uuid', $this->asignacion)
            ? $this->asignacion
            : BandejaDeTickets::TODOS;
    }

    /**
     * @param  Collection<int, Usuario>  $agentes  los demás de quienes atienden
     * @return array<string, string>
     */
    private function opcionesDeAsignacion(Usuario $usuario, Collection $agentes): array
    {
        return [
            BandejaDeTickets::TODOS => 'Toda la bandeja',
            BandejaDeTickets::ASIGNACION_MIOS => "Míos ({$usuario->nombre})",
            BandejaDeTickets::ASIGNACION_SIN_ASIGNAR => 'Sin asignar',
            ...$agentes->mapWithKeys(fn (Usuario $agente): array => [$agente->uuid => "De {$agente->nombre}"])->all(),
        ];
    }

    /**
     * Lo que la vista necesita de cada ticket, ya resuelto.
     *
     * @return array<string, mixed>
     */
    private function fila(Ticket $ticket, Usuario $usuario): array
    {
        $viejo = $ticket->estado->estaEnCurso() && $ticket->created_at->lte(now()->subDay());
        $asignado = $ticket->asignadoA;

        return [
            'uuid' => $ticket->uuid,
            'numero' => $ticket->numeroVisible(),
            'asunto' => $ticket->asunto,
            'taller' => $ticket->taller->nombre,
            'autor' => $ticket->autor?->nombre ?? 'Persona del taller',
            'ultimo' => $this->ultimoMensaje($ticket->ultimoMensaje, $usuario),
            'estado' => $ticket->estado,
            'prioridad' => $ticket->prioridad,
            'asignado' => $asignado?->nombre,
            'asignadoIniciales' => $asignado?->iniciales(),
            'fecha' => BandejaFechas::relativa($ticket->created_at),
            'viejo' => $viejo,
            // Un ticket abierto que nadie atiende se marca con un fondo apenas cálido.
            'sinAtender' => $ticket->estado === EstadoDeTicket::Abierto && $asignado === null,
            'url' => route('admin.soporte.ticket', $ticket),
        ];
    }

    /**
     * La vista previa de la fila: lo último que se escribió, con «Vos:» si fue quien mira.
     */
    private function ultimoMensaje(?MensajeTicket $mensaje, Usuario $usuario): string
    {
        if ($mensaje === null) {
            return '';
        }

        $texto = Str::limit(preg_replace('/\s+/u', ' ', $mensaje->texto) ?? '', 140, '…');

        return match (true) {
            $mensaje->esDelTaller() => $texto,
            $mensaje->autor_id === $usuario->getKey() => "Vos: {$texto}",
            default => ($mensaje->autor?->primerNombre() ?? 'Crokis').": {$texto}",
        };
    }
}
