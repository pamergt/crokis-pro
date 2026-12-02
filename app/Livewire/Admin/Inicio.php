<?php

namespace App\Livewire\Admin;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Auditoria\Bitacora;
use App\Services\Plataforma\Dashboard\ConsultaDeInicio;
use App\Services\Plataforma\Dashboard\PresentadorDeInicio;
use App\Support\Navegacion\Menu;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inicio del panel de Crokis: cómo va la plataforma (talleres, invitaciones,
 * tickets, suscripciones y altas) para quien entró.
 *
 * Carga diferida: la página responde de una vez con el skeleton y los números
 * llegan en una segunda petición. Ver exige `admin.inicio.ver`, que tiene todo
 * el equipo interno; reenviar una invitación exige `admin.talleres.gestionar`.
 * Los enlaces a otros módulos solo se dibujan si la persona puede entrar a ellos.
 */
#[Lazy]
#[Layout('components.layouts.admin', [
    'seccion' => 'inicio',
    'subtitulo' => 'Dashboard global',
    'tituloCorto' => 'Inicio',
    'buscador' => 'Buscar taller, NIT o correo',
    'buscadorEtiqueta' => 'Buscar taller',
])]
class Inicio extends Component
{
    use AuthorizesRequests;

    private const PERMISO_VER = 'admin.inicio.ver';

    private const PERMISO_GESTIONAR_TALLERES = 'admin.talleres.gestionar';

    /**
     * Uuids de los talleres a los que se les reenvió la invitación durante esta visita.
     *
     * @var list<string>
     */
    #[Locked]
    public array $reenviados = [];

    /** Motivo por el que no se pudo reenviar la última invitación. */
    #[Locked]
    public ?string $aviso = null;

    public function boot(): void
    {
        $this->authorize(self::PERMISO_VER);
    }

    /**
     * El skeleton: solo lo que se sabe sin consultar los números.
     */
    public function placeholder(): View
    {
        return view('livewire.admin.inicio-cargando', ['urlCrear' => $this->urlParaCrear($this->enlaces())]);
    }

    public function render(ConsultaDeInicio $consulta, PresentadorDeInicio $presentador): View
    {
        $enlaces = $this->enlaces();
        $ahora = CarbonImmutable::now();

        $comun = [
            'urlCrear' => $this->urlParaCrear($enlaces),
            'puedeReenviar' => Auth::user()->can(self::PERMISO_GESTIONAR_TALLERES),
            // «Ver todo el registro» lleva a Configuración, donde vive la auditoría.
            'urlRegistro' => Auth::user()->can('admin.auditoria.ver') ? ($enlaces['configuracion'] ?? null) : null,
        ];

        try {
            $resumen = $consulta->resumen($ahora);
        } catch (QueryException|LostConnectionException $error) {
            // Una base caída no tumba la pantalla: la tarjeta de error ofrece reintentar.
            report($error);

            return view('livewire.admin.inicio', [...$comun, 'pantalla' => 'error', 'contexto' => null]);
        }

        return view('livewire.admin.inicio', [
            ...$comun,
            'pantalla' => $resumen->estaVacio() ? 'vacio' : 'datos',
            'contexto' => $presentador->contexto($resumen),
            'resumen' => $resumen,
            'indicadores' => $presentador->indicadores($resumen, $enlaces),
            'grafica' => $presentador->grafica($resumen->altas, $ahora),
            'suscripcionesPorPlan' => $presentador->suscripcionesPorPlan($resumen->suscripciones),
            'filtros' => $resumen->actividad->filtros(),
            'tarjetasDeSoporte' => $presentador->tarjetasDeSoporte($resumen->soporte),
            'notaDeSoporte' => $presentador->notaDeSoporte($resumen->soporte),
            'ahora' => $ahora,
        ]);
    }

    /**
     * Manda de nuevo la invitación al dueño de un taller que no activó su cuenta.
     */
    public function reenviar(string $uuid, GestorInvitaciones $invitaciones, Bitacora $bitacora): void
    {
        $this->authorize(self::PERMISO_GESTIONAR_TALLERES);
        $this->aviso = null;

        abort_unless(Str::isUuid($uuid), Response::HTTP_NOT_FOUND);

        $taller = Taller::query()->where('uuid', $uuid)->where('estado', EstadoTaller::Pendiente)->first();
        $dueno = $taller?->membresias()
            ->with('usuario')
            ->where('es_principal', true)
            ->where('estado', EstadoMembresia::Pendiente)
            ->first()?->usuario;

        // El taller pudo activarse mientras la pantalla seguía abierta.
        if ($taller === null || $dueno === null) {
            $this->aviso = 'Ese taller ya no está esperando activación.';

            return;
        }

        try {
            $invitaciones->reenviar($dueno, $taller, Auth::user());
        } catch (ValidationException $excepcion) {
            $this->aviso = (string) Arr::first(Arr::flatten($excepcion->errors()));

            return;
        }

        $bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'taller.invitacion_reenviada',
            "Reenvió la invitación de {$taller->nombre}",
            "Dueño: {$dueno->correo}",
            sujeto: $taller,
            tallerId: $taller->getKey(),
        );

        $this->reenviados = array_values(array_unique([...$this->reenviados, $taller->uuid]));
    }

    /**
     * Los módulos a los que puede entrar la persona: id → dirección.
     *
     * @return array<string, string>
     */
    private function enlaces(): array
    {
        /** @var Usuario $usuario */
        $usuario = Auth::user();

        return collect(Menu::para('admin', $usuario)['principal'])->pluck('url', 'id')->all();
    }

    /**
     * A dónde lleva «Crear taller»: al alta del módulo Talleres, solo si la persona puede crear.
     *
     * @param  array<string, string>  $enlaces
     */
    private function urlParaCrear(array $enlaces): ?string
    {
        if (! Auth::user()->can(self::PERMISO_GESTIONAR_TALLERES)) {
            return null;
        }

        return Route::has('admin.talleres.crear') ? route('admin.talleres.crear') : ($enlaces['talleres'] ?? null);
    }
}
