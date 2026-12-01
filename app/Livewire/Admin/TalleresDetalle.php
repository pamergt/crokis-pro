<?php

namespace App\Livewire\Admin;

use App\Enums\EstadoTaller;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorImpersonacion;
use App\Services\Plataforma\Planes\CambioDePlan;
use App\Services\Plataforma\Talleres\ActivacionDelDueno;
use App\Services\Plataforma\Talleres\DetalleDelTaller;
use App\Services\Plataforma\Talleres\EstadoDelTaller;
use App\Services\Plataforma\Talleres\PlanesDelTaller;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * La ficha de un taller para el equipo de Crokis: datos, equipo, plan, uso y
 * actividad, con las acciones sobre él.
 *
 * Ver exige `admin.talleres.ver`. Suspender, reactivar, cambiar el plan y
 * reenviar el enlace exigen `admin.talleres.gestionar`; entrar como el taller,
 * `admin.talleres.entrar_como`. Las reglas viven en los servicios.
 */
#[Layout('components.layouts.admin', [
    'seccion' => 'talleres',
    'tituloCorto' => 'Talleres',
])]
class TalleresDetalle extends Component
{
    use AuthorizesRequests;

    public const MODAL_SUSPENDER = 'suspender';

    public const MODAL_PLAN = 'plan';

    public const MODAL_ENTRAR = 'entrar';

    private const PERMISO_VER = 'admin.talleres.ver';

    private const PERMISO_GESTIONAR = 'admin.talleres.gestionar';

    private const PERMISO_ENTRAR = 'admin.talleres.entrar_como';

    /** Largo del motivo de una entrada como el taller (lo mismo que exige GestorImpersonacion). */
    private const MOTIVO_DE_ENTRADA_MINIMO = 5;

    private const MOTIVO_DE_ENTRADA_MAXIMO = 200;

    /** Uuid del taller que se está mirando. */
    #[Locked]
    public string $uuid = '';

    /** Modal abierto: uno de MODAL_* o ninguno. */
    #[Locked]
    public ?string $modal = null;

    // Campos de los modales.
    public string $motivo = '';

    public string $plan = '';

    public string $ciclo = '';

    /** El enlace de activación se reenvió durante esta visita. */
    #[Locked]
    public bool $reenviado = false;

    /** Por qué no se pudo hacer la última acción de la ficha. */
    #[Locked]
    public ?string $aviso = null;

    public function boot(): void
    {
        $this->authorize(self::PERMISO_VER);
    }

    /**
     * Con `?entrar=1` (el enlace «Entrar como este taller» de un ticket) la
     * ficha abre el modal de entrada, si la persona puede entrar como el
     * taller; si no, el parámetro se ignora.
     */
    public function mount(Taller $taller, Request $peticion): void
    {
        $this->uuid = $taller->uuid;

        if ($peticion->boolean('entrar') && $this->actor()->can(self::PERMISO_ENTRAR)) {
            $this->modal = self::MODAL_ENTRAR;
        }
    }

    // --- Suspender y reactivar ---------------------------------------------

    public function abrirSuspension(): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $this->abrirModal(self::MODAL_SUSPENDER);
    }

    public function suspender(EstadoDelTaller $estados): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $this->validate(
            ['motivo' => ['required', 'string', 'min:'.EstadoDelTaller::MOTIVO_MINIMO, 'max:'.EstadoDelTaller::MOTIVO_MAXIMO]],
            ['motivo' => 'Contá por qué lo suspendés (entre '.EstadoDelTaller::MOTIVO_MINIMO.' y '.EstadoDelTaller::MOTIVO_MAXIMO.' caracteres).'],
        );

        $estados->suspender($this->taller(), $this->motivo, $this->actor());

        $this->cerrarModal();
    }

    public function reactivar(EstadoDelTaller $estados): void
    {
        $this->sobreLaFicha(self::PERMISO_GESTIONAR, fn () => $estados->reactivar($this->taller(), $this->actor()));
    }

    // --- Cambiar plan ------------------------------------------------------

    public function abrirCambioDePlan(PlanesDelTaller $planes): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $actual = Suscripcion::query()->where('taller_id', $this->taller()->getKey())->where('vigente', true)->first();
        $plan = $planes->todos()->firstWhere('id', $actual?->plan_id) ?? $planes->todos()->first();

        $this->abrirModal(self::MODAL_PLAN);
        $this->plan = (string) $plan?->clave;
        $this->ciclo = $actual?->ciclo ?? '';
    }

    /**
     * Elegir otro plan deja el ciclo que le toca: el primero que admite.
     */
    public function updatedPlan(PlanesDelTaller $planes): void
    {
        $plan = $planes->todos()->firstWhere('clave', $this->plan);

        if ($plan !== null && ! in_array($this->ciclo, PlanesDelTaller::ciclosDe($plan), true)) {
            $this->ciclo = PlanesDelTaller::cicloPredeterminado($plan);
        }
    }

    public function cambiarPlan(CambioDePlan $cambio, PlanesDelTaller $planes): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $plan = $planes->todos()->firstWhere('clave', $this->plan);

        if ($plan === null) {
            throw ValidationException::withMessages(['plan' => 'Ese plan no existe.']);
        }

        if (! in_array($this->ciclo, PlanesDelTaller::ciclosDe($plan), true)) {
            throw ValidationException::withMessages(['ciclo' => 'Ese ciclo no corresponde al plan.']);
        }

        $cambio->cambiar($this->taller(), $plan, $this->ciclo, $this->actor());

        $this->cerrarModal();
    }

    // --- Activación del dueño ----------------------------------------------

    public function reenviarEnlace(ActivacionDelDueno $activacion): void
    {
        $this->sobreLaFicha(self::PERMISO_GESTIONAR, function () use ($activacion): void {
            $activacion->reenviar($this->taller(), $this->actor());

            $this->reenviado = true;
        });
    }

    // --- Entrar como el taller ---------------------------------------------

    public function abrirEntrada(): void
    {
        $this->authorize(self::PERMISO_ENTRAR);

        $this->abrirModal(self::MODAL_ENTRAR);
    }

    public function entrarComo(Request $peticion): void
    {
        $this->authorize(self::PERMISO_ENTRAR);

        $this->validate(
            ['motivo' => ['required', 'string', 'min:'.self::MOTIVO_DE_ENTRADA_MINIMO, 'max:'.self::MOTIVO_DE_ENTRADA_MAXIMO]],
            ['motivo' => 'Contá en pocas palabras por qué entrás (entre '.self::MOTIVO_DE_ENTRADA_MINIMO.' y '.self::MOTIVO_DE_ENTRADA_MAXIMO.' caracteres).'],
        );

        // El servicio cambia la identidad de la sesión: la página se recarga entera, no se navega.
        // Se pide al contenedor en el momento (y no como parámetro tipado) porque la clase es final y las pruebas la reemplazan.
        $this->redirect(app(GestorImpersonacion::class)->iniciar($this->actor(), $this->taller(), $this->motivo, $peticion));
    }

    public function cerrarModal(): void
    {
        $this->reset('modal', 'motivo', 'plan', 'ciclo');
        $this->resetValidation();
    }

    // --- Datos de la pantalla ----------------------------------------------

    public function render(DetalleDelTaller $detalle, PlanesDelTaller $planes): View
    {
        $taller = $this->taller();
        $ficha = $detalle->de($taller);
        $usuario = $this->actor();
        $catalogo = $this->modal === self::MODAL_PLAN ? $planes->todos() : null;

        return view('livewire.admin.talleres-detalle', [
            'ficha' => $ficha,
            'alerta' => $this->aviso !== null ? ['tono' => 'peligro', 'texto' => $this->aviso] : $ficha->aviso($this->reenviado),
            'puedeGestionar' => $usuario->can(self::PERMISO_GESTIONAR),
            'puedeEntrar' => $usuario->can(self::PERMISO_ENTRAR),
            'suspendido' => $taller->estado === EstadoTaller::Suspendido,
            'planes' => $catalogo,
            'planElegido' => $catalogo?->firstWhere('clave', $this->plan),
            'quienEntra' => $this->modal === self::MODAL_ENTRAR
                ? ['nombre' => $usuario->nombre, 'rol' => (string) $usuario->rolInterno?->nombre]
                : null,
        ])->layoutData(['subtitulo' => $taller->nombre]);
    }

    /**
     * El taller de esta ficha, por su uuid. El navegador nunca manda un id numérico.
     */
    private function taller(): Taller
    {
        return Taller::query()->where('uuid', $this->uuid)->firstOrFail();
    }

    private function actor(): Usuario
    {
        return Auth::user();
    }

    /**
     * Ejecuta una acción sobre el taller. Si una regla de negocio la impide,
     * muestra el motivo en vez de dejar la ficha a medias.
     */
    private function sobreLaFicha(string $permiso, Closure $accion): void
    {
        $this->authorize($permiso);
        $this->aviso = null;

        try {
            $accion();
        } catch (ValidationException $excepcion) {
            $this->aviso = (string) Arr::first(Arr::flatten($excepcion->errors()));
        }
    }

    private function abrirModal(string $modal): void
    {
        $this->cerrarModal();
        $this->aviso = null;
        $this->modal = $modal;
    }
}
