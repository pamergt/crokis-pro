<?php

namespace App\Livewire\Taller\Pedidos;

use App\Enums\TipoCliente;
use App\Enums\TipoProducto;
use App\Livewire\Taller\Pedidos\Concerns\SubeArchivos;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Ventas\Cliente;
use App\Services\Catalogo\DatosDeServicio;
use App\Services\Catalogo\GestorDeCategorias;
use App\Services\Catalogo\GestorDeServicios;
use App\Services\Catalogo\PrecioDeServicio;
use App\Services\Clientes\RegistroDeClientes;
use App\Services\Pedidos\ArteDelPedido;
use App\Services\Pedidos\DesgloseDeTotal;
use App\Services\Pedidos\ImpuestoDelPedido;
use App\Services\Pedidos\RegistradorDePedidos;
use App\Services\Produccion\FechaSugeridaDeEntrega;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * Pedidos → Crear: cliente (existente o nuevo), producto del catálogo con
 * las características de su categoría, tallas, arte, fecha, forma de
 * entrega y precio. «Crear pedido» y «Guardar como borrador» pasan por
 * `RegistradorDePedidos`, que es quien congela el precio y numera.
 *
 * El precio de catálogo sale de `PrecioDeServicio` (escala según la
 * cantidad); el subtotal es cantidad × lo que se aplica y el total le suma el
 * IVA y el redondeo que pide el taller (`ImpuestoDelPedido`, el mismo cálculo
 * que usa el registro). Lo que se muestra es una estimación: lo que vale es lo
 * que calcula el servidor al registrar.
 */
#[Layout('components.layouts.taller', ['seccion' => 'pedidos', 'titulo' => 'Nuevo pedido', 'subtitulo' => 'Registrá un pedido nuevo'])]
class Crear extends Component
{
    use SubeArchivos;

    /** Valor de la última opción de los selectores: abre la ventana para crear. */
    public const OPCION_NUEVA = '__nueva';

    public string $clienteUuid = '';

    public string $categoriaUuid = '';

    public string $servicioUuid = '';

    public string $descripcion = '';

    public string $cantidad = '';

    /** @var array<string, string> clave de la característica → valor */
    public array $caracteristicas = [];

    /** @var array<int, string> posición de la talla en las que ofrece el servicio → piezas (si está la clave, la talla está elegida) */
    public array $tallas = [];

    public string $fechaEntrega = '';

    public string $formaEntrega = 'taller';

    public string $anticipo = '';

    public bool $ajustarPrecio = false;

    public int $precioEspecialCentavos = 0;

    /** @var list<TemporaryUploadedFile> */
    public array $arte = [];

    /** Si la persona ya eligió la fecha, cambiar de servicio no la pisa. */
    #[Locked]
    public bool $fechaElegida = false;

    public bool $creandoCliente = false;

    /** @var array{nombre: string, telefono: string, tipo: string} */
    public array $nuevoCliente = ['nombre' => '', 'telefono' => '', 'tipo' => 'empresa'];

    public bool $creandoCategoria = false;

    /** @var array{categoria: string, servicio: string, tipo: string} */
    public array $nuevaCategoria = ['categoria' => '', 'servicio' => '', 'tipo' => 'otro'];

    public int $nuevoPrecioCentavos = 0;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('pedidos.gestionar');
    }

    public function mount(): void
    {
        $this->categoriaUuid = (string) $this->categorias->first()?->uuid;
        $this->elegirPrimerServicio();
    }

    // --- Datos de los selectores -------------------------------------------

    /**
     * @return Collection<int, Cliente>
     */
    #[Computed]
    public function clientes(): Collection
    {
        return Cliente::query()->orderBy('nombre')->get(['id', 'uuid', 'nombre']);
    }

    #[Computed]
    public function cliente(): ?Cliente
    {
        return Str::isUuid($this->clienteUuid) ? Cliente::query()->where('uuid', $this->clienteUuid)->first() : null;
    }

    /**
     * Categorías con al menos un servicio activo: una sin servicios no se puede cotizar.
     *
     * @return Collection<int, Categoria>
     */
    #[Computed]
    public function categorias(): Collection
    {
        return Categoria::query()
            ->whereHas('servicios', fn ($servicios) => $servicios->where('activo', true))
            ->orderBy('orden')->orderBy('nombre')
            ->get(['id', 'uuid', 'nombre']);
    }

    /**
     * Los servicios activos de la categoría elegida.
     *
     * @return Collection<int, Servicio>
     */
    #[Computed]
    public function servicios(): Collection
    {
        $categoria = Str::isUuid($this->categoriaUuid) ? $this->categorias->firstWhere('uuid', $this->categoriaUuid) : null;

        return $categoria === null
            ? new Collection
            : Servicio::query()->where('categoria_id', $categoria->getKey())->where('activo', true)->orderBy('nombre')->get(['id', 'uuid', 'nombre']);
    }

    #[Computed]
    public function servicio(): ?Servicio
    {
        return Str::isUuid($this->servicioUuid)
            ? Servicio::query()->where('uuid', $this->servicioUuid)->where('activo', true)
                ->with(['categoria.tecnica', 'categoria.caracteristicas', 'escalas'])->first()
            : null;
    }

    /**
     * Las máquinas de la técnica del servicio («Pulpo 8 o Pulpo 6»).
     */
    #[Computed]
    public function maquinas(): string
    {
        $tecnicaId = $this->servicio?->categoria?->tecnica_id;

        $nombres = $tecnicaId === null ? [] : Maquina::query()->where('tecnica_id', $tecnicaId)->where('activa', true)->orderBy('id')
            ->get(['nombre', 'nombre_corto'])->map(fn (Maquina $maquina): string => $maquina->nombre_corto ?? $maquina->nombre)->all();

        return $nombres === [] ? 'Sin máquina asignada' : implode(' o ', $nombres);
    }

    /**
     * Las tallas que ofrece el servicio; si no declaró ninguna, las de su tipo de producto.
     *
     * @return list<string>
     */
    #[Computed]
    public function tallasDisponibles(): array
    {
        $servicio = $this->servicio;

        if ($servicio === null) {
            return [];
        }

        return $servicio->tallas !== [] ? array_values($servicio->tallas) : $servicio->tipo()->tallas();
    }

    // --- Precio ------------------------------------------------------------

    /**
     * Precio de catálogo por pieza para la cantidad escrita (o la primera escala si todavía no hay).
     */
    #[Computed]
    public function precioCatalogo(): ?int
    {
        return $this->servicio === null ? null : app(PrecioDeServicio::class)->deCatalogo($this->servicio, max(1, (int) $this->cantidad));
    }

    /**
     * Lo que se cobra por pieza: el precio ajustado a mano o, si no, el de catálogo.
     */
    #[Computed]
    public function precioAplicado(): ?int
    {
        return $this->ajustarPrecio && $this->precioEspecialCentavos > 0 ? $this->precioEspecialCentavos : $this->precioCatalogo;
    }

    /**
     * Cantidad × precio aplicado, sin IVA ni redondeo (nulo mientras falte uno de los dos).
     */
    #[Computed]
    public function subtotal(): ?int
    {
        $cantidad = (int) $this->cantidad;

        return $cantidad > 0 && $this->precioAplicado !== null ? app(PrecioDeServicio::class)->total($cantidad, $this->precioAplicado) : null;
    }

    /**
     * El subtotal con el IVA y el redondeo de las preferencias del taller.
     */
    #[Computed]
    public function desglose(): ?DesgloseDeTotal
    {
        $taller = $this->tallerActual();

        return $this->subtotal === null || $taller === null ? null : app(ImpuestoDelPedido::class)->paraTaller($taller, $this->subtotal);
    }

    /**
     * Lo que debe el cliente: el que se registra al crear el pedido.
     */
    #[Computed]
    public function total(): ?int
    {
        return $this->desglose?->totalCentavos;
    }

    /**
     * El taller cobra el IVA aparte: el total lo muestra desglosado aunque todavía no haya cantidad.
     */
    #[Computed]
    public function separaIva(): bool
    {
        $taller = $this->tallerActual();

        return $taller !== null && app(ImpuestoDelPedido::class)->separaIva($taller);
    }

    /**
     * «IVA (12 %)», con el porcentaje del taller.
     */
    #[Computed]
    public function etiquetaDeIva(): string
    {
        return ImpuestoDelPedido::etiquetaDeIva((string) ($this->tallerActual()?->iva_porcentaje ?? ImpuestoDelPedido::PORCENTAJE_POR_OMISION));
    }

    /**
     * Cuánto se aparta el precio ajustado del de catálogo, en porcentaje (nulo si no hay con qué comparar).
     */
    #[Computed]
    public function variacion(): ?int
    {
        if (! $this->ajustarPrecio || $this->precioEspecialCentavos <= 0 || ($this->precioCatalogo ?? 0) <= 0) {
            return null;
        }

        return app(PrecioDeServicio::class)->variacionContraCatalogo($this->precioCatalogo, $this->precioEspecialCentavos);
    }

    // --- Cambios en el formulario ------------------------------------------

    public function updatedClienteUuid(string $valor): void
    {
        if ($valor === self::OPCION_NUEVA) {
            $this->clienteUuid = '';
            $this->abrirNuevoCliente();

            return;
        }

        unset($this->cliente);
        $this->ajustarPrecio = false;
        $this->precioEspecialCentavos = 0;
        $this->tomarPrecioDelCliente();
    }

    public function updatedCategoriaUuid(string $valor): void
    {
        if ($valor === self::OPCION_NUEVA) {
            // La lista queda donde estaba: la ventana crea la categoría y recién ahí se cambia.
            $this->categoriaUuid = (string) $this->servicio?->categoria?->uuid;
            $this->abrirNuevaCategoria();

            return;
        }

        unset($this->servicios);
        $this->elegirPrimerServicio();
    }

    public function updatedServicioUuid(): void
    {
        $this->reiniciarServicio();
    }

    public function alternarTalla(int $posicion): void
    {
        abort_unless(array_key_exists($posicion, $this->tallasDisponibles), 404);

        if (array_key_exists($posicion, $this->tallas)) {
            unset($this->tallas[$posicion]);
        } else {
            $this->tallas[$posicion] = '';
        }
    }

    public function alternarAjuste(): void
    {
        $this->ajustarPrecio = ! $this->ajustarPrecio;
        // Al ajustar, se parte del precio de catálogo.
        $this->precioEspecialCentavos = $this->ajustarPrecio ? ($this->precioCatalogo ?? 0) : 0;
    }

    public function quitarArte(int $posicion): void
    {
        unset($this->arte[$posicion]);
        $this->arte = array_values($this->arte);
    }

    // --- Ventanas: cliente nuevo y categoría nueva --------------------------

    public function abrirNuevoCliente(): void
    {
        $this->authorize('clientes.gestionar');

        $this->resetErrorBag();
        $this->nuevoCliente = ['nombre' => '', 'telefono' => '', 'tipo' => TipoCliente::Empresa->value];
        $this->creandoCliente = true;
    }

    public function cerrarNuevoCliente(): void
    {
        $this->creandoCliente = false;
        $this->resetErrorBag();
    }

    public function crearCliente(RegistroDeClientes $clientes): void
    {
        $this->authorize('clientes.gestionar');

        $cliente = $clientes->crear(Auth::user(), [
            'nombre' => $this->nuevoCliente['nombre'],
            'telefono' => $this->nuevoCliente['telefono'],
            'tipo' => $this->nuevoCliente['tipo'],
        ]);

        unset($this->clientes);
        $this->clienteUuid = $cliente->uuid;
        $this->creandoCliente = false;
        $this->resetErrorBag();
        $this->ajustarPrecio = false;
        $this->precioEspecialCentavos = 0;
    }

    public function abrirNuevaCategoria(): void
    {
        $this->authorize('catalogo.gestionar');

        $this->resetErrorBag();
        $this->nuevaCategoria = ['categoria' => '', 'servicio' => '', 'tipo' => TipoProducto::Otro->value];
        $this->nuevoPrecioCentavos = 0;
        $this->creandoCategoria = true;
    }

    public function cerrarNuevaCategoria(): void
    {
        $this->creandoCategoria = false;
        $this->resetErrorBag();
    }

    /**
     * Crea la categoría y su primer servicio con una escala de precio única
     * (el catálogo las completa después) y los deja elegidos en el pedido.
     */
    public function crearCategoria(GestorDeCategorias $categorias, GestorDeServicios $servicios): void
    {
        $this->authorize('catalogo.gestionar');

        $datos = $this->validate([
            'nuevaCategoria.categoria' => ['required', 'string', 'min:2', 'max:80'],
            'nuevaCategoria.servicio' => ['required', 'string', 'min:2', 'max:120'],
            'nuevaCategoria.tipo' => ['required', Rule::enum(TipoProducto::class)],
            'nuevoPrecioCentavos' => ['required', 'integer', 'min:1', 'max:99999999'],
        ], [
            'nuevaCategoria.categoria.*' => 'Poné el nombre de la categoría.',
            'nuevaCategoria.servicio.*' => 'Poné el nombre del primer servicio.',
            'nuevaCategoria.tipo.*' => 'Elegí un tipo de producto de la lista.',
            'nuevoPrecioCentavos.*' => 'Poné el precio unitario.',
        ]);

        $categoria = $categorias->crear($datos['nuevaCategoria']['categoria'], Auth::user());
        $tipo = TipoProducto::from($datos['nuevaCategoria']['tipo']);

        $servicio = $servicios->guardar(null, new DatosDeServicio(
            nombre: $datos['nuevaCategoria']['servicio'],
            categoria: GestorDeCategorias::CATEGORIA.$categoria->uuid,
            tipo: $tipo,
            sustrato: null,
            diasProduccion: 0,
            cantidadMinima: 1,
            activo: true,
            colores: [],
            tallas: $tipo->tallas(),
            valores: [],
            requiereMockup: true,
            cobrarTintaAdicional: false,
            respetarMinimo: false,
            escalas: [['desde' => 1, 'hasta' => null, 'precio' => $datos['nuevoPrecioCentavos']]],
        ), Auth::user());

        unset($this->categorias, $this->servicios);
        $this->categoriaUuid = $categoria->uuid;
        $this->servicioUuid = $servicio->uuid;
        $this->creandoCategoria = false;
        $this->reiniciarServicio();
    }

    // --- Registrar -----------------------------------------------------------

    public function crear(): void
    {
        $this->registrar(borrador: false);
    }

    public function guardarBorrador(): void
    {
        $this->registrar(borrador: true);
    }

    public function render(): View
    {
        return view('livewire.taller.pedidos.crear', [
            'puedeCrearClientes' => Auth::user()->can('clientes.gestionar'),
            'puedeCrearCategorias' => Auth::user()->can('catalogo.gestionar'),
            'tiposDeCliente' => TipoCliente::opciones(),
            'tiposDeProducto' => collect(TipoProducto::cases())->mapWithKeys(fn (TipoProducto $tipo): array => [$tipo->value => $tipo->etiqueta()])->all(),
        ]);
    }

    private function registrar(bool $borrador): void
    {
        $this->authorize('pedidos.gestionar');

        $this->validarFormulario($borrador);

        $servicio = $this->servicio ?? throw ValidationException::withMessages(['servicioUuid' => 'Elegí un servicio del catálogo.']);
        $cliente = $this->cliente ?? throw ValidationException::withMessages(['clienteUuid' => 'Elegí un cliente.']);
        $tecnica = $servicio->categoria?->tecnica?->nombre ?? $servicio->categoria?->nombre;

        $renglon = [
            'servicio' => $servicio,
            'cantidad' => (int) $this->cantidad,
            'descripcion' => trim($this->descripcion),
            'tecnica_detalle' => $tecnica,
            'especificacion' => $this->especificacion($servicio),
            'tallas' => $this->tallasElegidas(),
            // Lo que se ve en pantalla es lo que se cobra: se pasa siempre el precio aplicado.
            'precio_especial_centavos' => $this->precioAplicado,
        ];

        $pedido = app(RegistradorDePedidos::class)->registrar(
            Auth::user(), $cliente, [$renglon], CarbonImmutable::parse($this->fechaEntrega), $this->formaEntrega,
            borrador: $borrador, anticipo: $this->anticipo,
        );

        $aviso = $borrador
            ? "Guardamos el borrador {$pedido->etiquetaNumero()}. Completalo y registralo cuando el cliente confirme."
            : "Creamos el pedido {$pedido->etiquetaNumero()}.";

        if ($this->arte !== []) {
            try {
                app(ArteDelPedido::class)->guardar($pedido, $pedido->items()->firstOrFail(), $this->arte, Auth::user(), dejarRegistro: false);
            } catch (Throwable $error) {
                // El pedido ya existe: no se pierde por un archivo. Se avisa y se sube desde el detalle.
                report($error);
                $aviso .= ' No pudimos guardar el arte: subilo de nuevo desde el detalle.';
            }
        }

        session()->flash('aviso', $aviso);

        $this->redirectRoute('taller.pedidos.detalle', $pedido);
    }

    private function validarFormulario(bool $borrador): void
    {
        // Validator no toca los errores del componente: los de un intento anterior se quitan acá.
        $this->resetErrorBag();

        $reglas = [
            'clienteUuid' => ['required', 'uuid'],
            'servicioUuid' => ['required', 'uuid'],
            'descripcion' => ['required', 'string', 'max:255'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:1000000'],
            'caracteristicas.*' => ['nullable', 'string', 'max:120'],
            'tallas.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'fechaEntrega' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->hoy()->toDateString()],
            'formaEntrega' => ['required', Rule::in(RegistradorDePedidos::ENTREGAS)],
            'anticipo' => ['nullable', 'string', 'max:40'],
            'precioEspecialCentavos' => ['integer', 'min:0', 'max:99999999'],
            'arte' => ['array', 'max:10'],
            'arte.*' => ArteDelPedido::reglas(),
        ];

        $validador = Validator::make($this->all(), $reglas, [
            'clienteUuid.*' => 'Elegí un cliente.',
            'servicioUuid.*' => 'Elegí un servicio del catálogo.',
            'descripcion.required' => 'Escribí cómo le vas a decir al cliente lo que pidió.',
            'descripcion.max' => 'La descripción no puede tener más de :max caracteres.',
            'cantidad.required' => 'Poné cuántas piezas lleva el pedido.',
            'cantidad.integer' => 'La cantidad se escribe con números enteros.',
            'cantidad.min' => 'La cantidad tiene que ser al menos 1.',
            'cantidad.max' => 'Esa cantidad es demasiado grande.',
            'caracteristicas.*.max' => 'Ese dato no puede tener más de :max caracteres.',
            'tallas.*.*' => 'Escribí las piezas de cada talla con números enteros.',
            'fechaEntrega.required' => 'Elegí la fecha de entrega.',
            'fechaEntrega.date_format' => 'Elegí una fecha válida.',
            'fechaEntrega.after_or_equal' => 'La fecha de entrega no puede ser anterior a hoy.',
            'formaEntrega.*' => 'Elegí cómo se entrega el pedido.',
            'anticipo.max' => 'El anticipo no puede tener más de :max caracteres.',
            'arte.max' => 'Subí hasta 10 archivos por pedido.',
            'arte.*.max' => 'Cada archivo puede pesar hasta '.(ArteDelPedido::MAXIMO_KB / 1024).' MB.',
            'arte.*.extensions' => 'El arte tiene que ser un vector (AI, EPS, SVG, CDR), PNG, JPG o PDF.',
            'arte.*.file' => 'No pudimos leer ese archivo. Volvé a elegirlo.',
        ]);

        $validador->after(function ($validador) use ($borrador): void {
            if ($borrador || $this->tallasDisponibles === []) {
                return;
            }

            $suma = array_sum(array_map('intval', $this->tallas));

            if ($this->tallas === []) {
                $validador->errors()->add('tallas', 'Elegí las tallas del pedido y escribí cuántas piezas lleva cada una.');
            } elseif ($suma !== (int) $this->cantidad) {
                $validador->errors()->add('tallas', "Las tallas suman {$suma} y el pedido es de ".(int) $this->cantidad.' piezas. Tienen que coincidir.');
            }
        });

        $validador->validate();
    }

    /**
     * Valor de cada característica de la categoría que la persona llenó.
     *
     * @return array<string, string>
     */
    private function especificacion(Servicio $servicio): array
    {
        $claves = $servicio->categoria?->caracteristicas->pluck('clave')->all() ?? [];

        return array_filter(
            array_map(fn ($valor): string => trim((string) $valor), array_intersect_key($this->caracteristicas, array_flip($claves))),
            fn (string $valor): bool => $valor !== '',
        );
    }

    /**
     * Talla → piezas, solo de las tallas elegidas con piezas.
     *
     * @return array<string, int>
     */
    private function tallasElegidas(): array
    {
        $elegidas = [];

        foreach ($this->tallas as $posicion => $piezas) {
            if ((int) $piezas > 0 && isset($this->tallasDisponibles[$posicion])) {
                $elegidas[$this->tallasDisponibles[$posicion]] = (int) $piezas;
            }
        }

        return $elegidas;
    }

    private function elegirPrimerServicio(): void
    {
        $this->servicioUuid = (string) $this->servicios->first()?->uuid;
        $this->reiniciarServicio();
    }

    /**
     * Al cambiar de servicio se parte de cero: otras características, otras tallas, otro precio.
     */
    private function reiniciarServicio(): void
    {
        unset($this->servicio, $this->tallasDisponibles, $this->maquinas, $this->precioCatalogo, $this->precioAplicado, $this->subtotal, $this->desglose, $this->total, $this->variacion);

        // Parte de lo que el catálogo definió para el servicio (puede ir vacío).
        $this->caracteristicas = $this->servicio === null ? [] : array_map('strval', $this->servicio->valores_caracteristicas);
        $this->tallas = [];
        $this->ajustarPrecio = false;
        $this->precioEspecialCentavos = 0;
        $this->tomarPrecioDelCliente();

        $this->sugerirFecha();
    }

    /**
     * Mientras nadie elija la fecha, se sugiere la que permite la carga real del taller (sus máquinas,
     * su horario y lo ya programado); sin datos para estimarla, los días de producción del servicio.
     */
    private function sugerirFecha(): void
    {
        if ($this->fechaElegida || $this->servicio === null) {
            return;
        }

        try {
            $fecha = app(FechaSugeridaDeEntrega::class)->para($this->servicio, max(1, (int) $this->cantidad));
        } catch (Throwable $error) {
            report($error);
            $fecha = $this->hoy()->addWeekdays(max(1, (int) $this->servicio->dias_produccion));
        }

        $this->fechaEntrega = $fecha->toDateString();
    }

    /**
     * La cantidad cambia las horas de producción y con ellas la fecha sugerida.
     */
    public function updatedCantidad(): void
    {
        $this->sugerirFecha();
    }

    /**
     * Si el cliente ya tiene un precio acordado para este servicio, el pedido parte de ese.
     */
    private function tomarPrecioDelCliente(): void
    {
        if ($this->servicio === null || $this->cliente === null) {
            return;
        }

        $especial = app(PrecioDeServicio::class)->especialDelCliente($this->servicio, $this->cliente);

        if ($especial !== null) {
            $this->ajustarPrecio = true;
            $this->precioEspecialCentavos = $especial;
        }
    }

    /**
     * Cada vez que la persona cambia la fecha se deja de sugerirla.
     */
    public function updatedFechaEntrega(): void
    {
        $this->fechaElegida = true;
    }

    private function tallerActual(): ?Taller
    {
        return app(ContextoTaller::class)->taller();
    }

    private function hoy(): CarbonImmutable
    {
        $taller = app(ContextoTaller::class)->taller();

        return $taller instanceof Taller
            ? CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'))->startOfDay()
            : CarbonImmutable::now()->startOfDay();
    }
}
