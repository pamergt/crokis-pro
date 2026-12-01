<?php

namespace App\Livewire\Admin\Configuracion;

use App\Models\Plataforma\FeatureFlag;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Services\Plataforma\Configuracion\GestorDeFeatureFlags;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Configuración → Feature flags: las funciones de la plataforma. Encender y apagar
 * se hace en modo edición y se aplica con «Guardar»; el alcance de cada función
 * (a qué talleres les llega) se cambia en su propia ventana.
 */
#[Lazy]
class Flags extends Component
{
    use EdicionDeConfiguracion;

    public const MODAL = 'alcance';

    private const LARGO_BUSQUEDA = 80;

    /** Talleres que ofrece la búsqueda de la ventana de alcance. */
    private const SUGERENCIAS = 6;

    public string $busqueda = '';

    /** @var array<string, bool> clave → encendida, en el borrador */
    public array $encendidos = [];

    /** Ventana abierta: `MODAL` o ninguna. */
    #[Locked]
    public ?string $modal = null;

    /** Clave de la función cuyo alcance se edita. */
    #[Locked]
    public ?string $flagClave = null;

    public string $alcance = FeatureFlag::ALCANCE_TODOS;

    /** @var list<string> claves de los planes elegidos */
    public array $planes = [];

    /** @var list<string> uuid de los talleres elegidos */
    public array $talleres = [];

    public string $buscarTaller = '';

    public function mount(): void
    {
        $this->cargar();
    }

    public function placeholder(): View
    {
        return view('livewire.admin.configuracion.cargando');
    }

    /**
     * Enciende o apaga una función en el borrador.
     */
    public function alternar(string $clave): void
    {
        $this->authorize('admin.configuracion.gestionar');

        $flag = $this->flag($clave);

        if ($this->editando) {
            $this->encendidos[$clave] = ! ($this->encendidos[$clave] ?? $flag->encendido);
        }
    }

    public function guardar(GestorDeFeatureFlags $flags): void
    {
        if (! $this->exigirEdicion()) {
            return;
        }

        $flags->aplicarEstados(
            array_map('boolval', array_intersect_key($this->encendidos, FeatureFlag::query()->pluck('clave', 'clave')->all())),
            Auth::user(),
        );

        $this->cerrarEdicion();
    }

    // --- Ventana de alcance ---------------------------------------------------

    public function abrirAlcance(string $clave): void
    {
        $this->authorize('admin.configuracion.gestionar');

        $flag = FeatureFlag::query()->with('planes:id,clave')->with('talleres:id,uuid')->where('clave', $clave)->first() ?? abort(404);

        if (! $this->editando) {
            return;
        }

        $this->cerrarVentana();

        $this->modal = self::MODAL;
        $this->flagClave = $flag->clave;
        $this->alcance = $flag->alcance;
        $this->planes = $flag->planes->pluck('clave')->all();
        $this->talleres = $flag->talleres->pluck('uuid')->all();
    }

    public function guardarAlcance(GestorDeFeatureFlags $flags): void
    {
        $this->authorize('admin.configuracion.gestionar');

        if ($this->modal !== self::MODAL || $this->flagClave === null) {
            return;
        }

        $this->validate([
            'alcance' => ['required', Rule::in(array_keys(FeatureFlag::ALCANCES))],
        ], ['alcance' => 'Elegí uno de los alcances de la lista.']);

        $flags->definirAlcance($this->flag($this->flagClave), $this->alcance, $this->planes, $this->talleres, Auth::user());

        $this->cerrarVentana();
    }

    public function agregarTaller(string $uuid): void
    {
        $this->authorize('admin.configuracion.gestionar');

        if ($this->modal !== self::MODAL || ! Str::isUuid($uuid) || ! Taller::query()->where('uuid', $uuid)->exists()) {
            return;
        }

        $this->talleres = array_values(array_unique([...$this->talleres, $uuid]));
        $this->buscarTaller = '';
        $this->resetValidation('talleres');
    }

    public function quitarTaller(string $uuid): void
    {
        $this->authorize('admin.configuracion.gestionar');

        $this->talleres = array_values(array_diff($this->talleres, [$uuid]));
    }

    public function cerrarVentana(): void
    {
        $this->reset('modal', 'flagClave', 'alcance', 'planes', 'talleres', 'buscarTaller');
        $this->resetValidation();
    }

    public function render(): View
    {
        $texto = mb_substr(trim($this->busqueda), 0, self::LARGO_BUSQUEDA);
        $todas = $this->todas();
        $lista = FeatureFlag::query()
            ->with('planes:id,nombre')
            ->withCount('talleres')
            ->when($texto !== '', fn ($consulta) => $consulta->buscar($texto))
            ->orderBy('id')
            ->get();

        return view('livewire.admin.configuracion.flags', [
            'lista' => $lista,
            'encendidas' => $todas->filter(fn (FeatureFlag $flag): bool => $this->encendidos[$flag->clave] ?? $flag->encendido)->count(),
            'total' => $todas->count(),
            'puedeGestionar' => Auth::user()->can('admin.configuracion.gestionar'),
            'talleresTotal' => $this->cantidadDeTalleres(),
            'alcances' => FeatureFlag::ALCANCES,
            'ventana' => $this->ventana(),
        ]);
    }

    protected function cargar(): void
    {
        $this->encendidos = $this->todas()->mapWithKeys(static fn (FeatureFlag $flag): array => [$flag->clave => $flag->encendido])->all();
        $this->cerrarVentana();
    }

    /**
     * @return Collection<int, FeatureFlag>
     */
    private function todas(): Collection
    {
        return FeatureFlag::query()->orderBy('id')->get();
    }

    private function flag(string $clave): FeatureFlag
    {
        return FeatureFlag::query()->where('clave', $clave)->first() ?? abort(404);
    }

    /**
     * Lo que necesita la ventana de alcance: la función, los planes, los talleres elegidos y los que se sugieren.
     *
     * @return array{etiqueta: string, clave: string, planes: Collection<int, Plan>, elegidos: Collection<int, Taller>, sugeridos: Collection<int, Taller>}|null
     */
    private function ventana(): ?array
    {
        if ($this->modal !== self::MODAL || $this->flagClave === null) {
            return null;
        }

        $flag = $this->flag($this->flagClave);
        $texto = mb_substr(trim($this->buscarTaller), 0, self::LARGO_BUSQUEDA);

        return [
            'etiqueta' => $flag->etiqueta,
            'clave' => $flag->clave,
            'planes' => Plan::query()->orderBy('orden')->get(['id', 'clave', 'nombre']),
            'elegidos' => Taller::query()->whereIn('uuid', array_filter($this->talleres, Str::isUuid(...)))->orderBy('nombre')->get(['id', 'uuid', 'nombre']),
            'sugeridos' => $texto === '' ? new Collection : Taller::query()
                ->where('nombre', 'ilike', '%'.addcslashes($texto, '\\%_').'%')
                ->whereNotIn('uuid', array_filter($this->talleres, Str::isUuid(...)))
                ->orderBy('nombre')
                ->limit(self::SUGERENCIAS)
                ->get(['id', 'uuid', 'nombre']),
        ];
    }
}
