<?php

namespace App\Livewire\Admin\Configuracion;

use App\Models\Plataforma\Transportista;
use App\Services\Plataforma\Configuracion\GestorDeTransportistas;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Configuración → Transportistas: la lista global que consumen todos los talleres
 * en Entregas. Encender y apagar se hace en modo edición y se aplica con «Guardar»;
 * agregar, editar y borrar un transportista tiene su propia ventana.
 */
#[Lazy]
class Transportistas extends Component
{
    use EdicionDeConfiguracion;

    public const MODAL = 'transportista';

    private const LARGO_BUSQUEDA = 80;

    private const MENSAJES = [
        'nombre.required' => 'Poné el nombre del transportista.',
        'nombre.min' => 'El nombre es muy corto.',
        'nombre.max' => 'El nombre no puede tener más de :max caracteres.',
        'cobertura.max' => 'La cobertura no puede tener más de :max caracteres.',
        'prefijo.regex' => 'Solo letras, números y guion (por ejemplo CE-).',
        'prefijo.max' => 'El prefijo no puede tener más de :max caracteres.',
        'rastreo.max' => 'El rastreo no puede tener más de :max caracteres.',
    ];

    public string $busqueda = '';

    /** @var array<string, bool> clave → disponible, en el borrador */
    public array $estados = [];

    /** Ventana abierta: `MODAL` o ninguna. */
    #[Locked]
    public ?string $modal = null;

    /** Clave del transportista que se edita en la ventana; nula = uno nuevo. */
    #[Locked]
    public ?string $editandoClave = null;

    public string $nombre = '';

    public string $cobertura = '';

    public string $prefijo = '';

    public string $rastreo = '';

    /** Motivo por el que no se pudo hacer la última acción. */
    #[Locked]
    public ?string $aviso = null;

    public function mount(): void
    {
        $this->cargar();
    }

    public function placeholder(): View
    {
        return view('livewire.admin.configuracion.cargando');
    }

    /**
     * Enciende o apaga un transportista en el borrador. El fijo no se apaga.
     */
    public function alternar(string $clave): void
    {
        $this->authorize('admin.configuracion.gestionar');

        $transportista = $this->transportista($clave);

        if (! $this->editando || $transportista->es_fijo) {
            return;
        }

        $this->estados[$clave] = ! ($this->estados[$clave] ?? $transportista->activo);
    }

    public function guardar(GestorDeTransportistas $transportistas): void
    {
        if (! $this->exigirEdicion()) {
            return;
        }

        $this->aviso = null;

        try {
            $transportistas->aplicarEstados($this->estadosDelBorrador(), Auth::user());
        } catch (ValidationException $error) {
            $this->aviso = (string) collect($error->errors())->flatten()->first();

            return;
        }

        $this->cerrarEdicion();
    }

    // --- Ventana de un transportista ----------------------------------------

    public function agregar(): void
    {
        $this->authorize('admin.configuracion.gestionar');

        if ($this->editando) {
            $this->abrirVentana(null);
        }
    }

    public function editarTransportista(string $clave): void
    {
        $this->authorize('admin.configuracion.gestionar');

        $transportista = $this->transportista($clave);

        if ($this->editando) {
            $this->abrirVentana($transportista);
        }
    }

    public function guardarTransportista(GestorDeTransportistas $transportistas): void
    {
        $this->authorize('admin.configuracion.gestionar');

        if ($this->modal !== self::MODAL) {
            return;
        }

        $this->nombre = trim($this->nombre);
        $this->cobertura = trim($this->cobertura);
        $this->prefijo = mb_strtoupper(trim($this->prefijo));
        $this->rastreo = trim($this->rastreo);

        $actual = $this->editandoClave !== null ? $this->transportista($this->editandoClave) : null;

        $datos = $this->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:80', function (string $atributo, mixed $valor, Closure $fallar) use ($actual): void {
                if (! $this->nombreLibre((string) $valor, $actual)) {
                    $fallar('Ya hay un transportista con ese nombre.');
                }
            }],
            'cobertura' => ['nullable', 'string', 'max:120'],
            'prefijo' => ['nullable', 'string', 'max:12', 'regex:/^[A-Z0-9\-]+$/'],
            'rastreo' => ['nullable', 'string', 'max:160'],
        ], self::MENSAJES);

        $columnas = [
            'nombre' => $datos['nombre'],
            'cobertura' => $datos['cobertura'] ?: null,
            'prefijo_guia' => $datos['prefijo'] ?: null,
            'rastreo' => $datos['rastreo'] ?: null,
        ];

        if ($actual === null) {
            $nuevo = $transportistas->crear($columnas, Auth::user());
            $this->estados[$nuevo->clave] = true;
        } else {
            $transportistas->actualizar($actual, $columnas, Auth::user());
        }

        $this->cerrarVentana();
    }

    public function eliminar(GestorDeTransportistas $transportistas): void
    {
        $this->authorize('admin.configuracion.gestionar');

        if ($this->modal !== self::MODAL || $this->editandoClave === null) {
            return;
        }

        $transportista = $this->transportista($this->editandoClave);

        try {
            $transportistas->eliminar($transportista, Auth::user());
        } catch (ValidationException $error) {
            $this->addError('transportista', (string) collect($error->errors())->flatten()->first());

            return;
        }

        unset($this->estados[$transportista->clave]);
        $this->cerrarVentana();
    }

    public function cerrarVentana(): void
    {
        $this->reset('modal', 'editandoClave', 'nombre', 'cobertura', 'prefijo', 'rastreo');
        $this->resetValidation();
    }

    public function render(): View
    {
        $texto = mb_substr(trim($this->busqueda), 0, self::LARGO_BUSQUEDA);
        $todos = $this->todos();
        $disponibles = $todos->filter(fn (Transportista $t): bool => $this->estados[$t->clave] ?? $t->activo)->count();

        $lista = Transportista::query()
            ->conTalleres()
            ->when($texto !== '', fn ($consulta) => $consulta->buscar($texto))
            ->enOrden()
            ->get();

        return view('livewire.admin.configuracion.transportistas', [
            'lista' => $lista,
            'disponibles' => $disponibles,
            'total' => $todos->count(),
            'puedeGestionar' => Auth::user()->can('admin.configuracion.gestionar'),
            'talleres' => $this->cantidadDeTalleres(),
            'ventana' => $this->ventana(),
        ]);
    }

    protected function cargar(): void
    {
        $this->estados = $this->todos()->mapWithKeys(static fn (Transportista $t): array => [$t->clave => $t->activo])->all();
        $this->aviso = null;
        $this->cerrarVentana();
    }

    /**
     * @return Collection<int, Transportista>
     */
    private function todos(): Collection
    {
        return Transportista::query()->enOrden()->get();
    }

    private function transportista(string $clave): Transportista
    {
        return Transportista::query()->where('clave', $clave)->first() ?? abort(404);
    }

    /**
     * El borrador sin lo fijo (que siempre está disponible) y sin claves que ya no existen.
     *
     * @return array<string, bool>
     */
    private function estadosDelBorrador(): array
    {
        return array_map('boolval', array_intersect_key(
            $this->estados,
            $this->todos()->pluck('clave', 'clave')->all(),
        ));
    }

    /**
     * Datos de la ventana abierta: si se edita uno (con cuántos talleres lo usan) o se agrega.
     *
     * @return array{nuevo: bool, nombre: string, fijo: bool, puedeBorrar: bool}|null
     */
    private function ventana(): ?array
    {
        if ($this->modal !== self::MODAL) {
            return null;
        }

        $transportista = $this->editandoClave !== null ? $this->transportista($this->editandoClave) : null;

        return [
            'nuevo' => $transportista === null,
            'nombre' => $transportista?->nombre ?? '',
            'fijo' => $transportista?->es_fijo ?? false,
            'puedeBorrar' => $transportista !== null && ! $transportista->es_fijo && $transportista->envios()->doesntExist(),
        ];
    }

    private function abrirVentana(?Transportista $transportista): void
    {
        $this->cerrarVentana();

        $this->modal = self::MODAL;
        $this->editandoClave = $transportista?->clave;
        $this->nombre = $transportista?->nombre ?? '';
        $this->cobertura = $transportista?->cobertura ?? '';
        $this->prefijo = $transportista?->prefijo_guia ?? '';
        $this->rastreo = $transportista?->rastreo ?? '';
    }

    private function nombreLibre(string $nombre, ?Transportista $actual): bool
    {
        return ! Transportista::query()
            ->whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])
            ->when($actual !== null, fn ($consulta) => $consulta->whereKeyNot($actual->getKey()))
            ->exists();
    }
}
