<?php

namespace App\Livewire\Taller;

use App\Enums\TipoProducto;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Services\Catalogo\CatalogoDelTaller;
use App\Services\Catalogo\DatosDeServicio;
use App\Services\Catalogo\EscalasDeServicio;
use App\Services\Catalogo\GestorDeCategorias;
use App\Services\Catalogo\GestorDeServicios;
use App\Services\Catalogo\VistaPreviaDeCotizacion;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Catálogo → editor de un servicio: datos, escalas de precio, opciones,
 * estado y la vista previa «cómo queda en la cotización».
 *
 * Quien tiene `catalogo.ver` puede abrirlo y probar cantidades, pero solo
 * `catalogo.gestionar` lo puede cambiar: cada acción lo comprueba de nuevo.
 * Todo se escribe en el formulario y se guarda de una vez con «Guardar cambios».
 */
class CatalogoServicio extends Component
{
    /** Valor del selector de categoría que abre la ventana «Nueva categoría». */
    public const NUEVA_CATEGORIA = 'nueva';

    private const MENSAJES = [
        'nombre.required' => 'Poné el nombre del servicio.',
        'nombre.min' => 'El nombre tiene que tener al menos :min letras.',
        'nombre.max' => 'El nombre no puede tener más de :max caracteres.',
        'categoria.required' => 'Elegí una categoría.',
        'tipo.required' => 'Elegí el tipo de producto.',
        'tipo.enum' => 'Elegí el tipo de producto de la lista.',
        'sustrato.max' => 'El detalle del sustrato no puede tener más de :max caracteres.',
        'valores.*.max' => 'Ese valor no puede tener más de :max caracteres.',
        'dias.required' => 'Poné cuántos días hábiles toma producirlo.',
        'dias.integer' => 'Los días de producción son un número entero.',
        'dias.min' => 'Los días de producción no pueden ser negativos.',
        'dias.max' => 'Los días de producción no pueden pasar de :max.',
        'minimo.required' => 'Poné la cantidad mínima.',
        'minimo.integer' => 'La cantidad mínima es un número entero.',
        'minimo.min' => 'La cantidad mínima es de al menos 1 pieza.',
        'minimo.max' => 'La cantidad mínima es demasiado grande.',
        'escalas.required' => 'Agregá al menos una escala de precio.',
        'escalas.min' => 'Agregá al menos una escala de precio.',
        'escalas.max' => 'Un servicio puede tener hasta :max escalas de precio.',
        'escalas.*.desde.required' => 'Poné desde cuántas piezas aplica cada escala.',
        'escalas.*.desde.integer' => 'El «desde» de cada escala es un número entero.',
        'escalas.*.desde.min' => 'El «desde» de cada escala es de al menos 1 pieza.',
        'escalas.*.desde.max' => 'Una de las cantidades es demasiado grande.',
        'escalas.*.hasta.integer' => 'El «hasta» de cada escala es un número entero (o dejalo vacío si no tiene tope).',
        'escalas.*.hasta.max' => 'Una de las cantidades es demasiado grande.',
        'escalas.*.hasta.gte' => 'El «hasta» no puede ser menor que el «desde».',
        'escalas.*.precio.min' => 'Poné el precio de cada escala.',
        'colores.*.in' => 'Elegí los colores de la lista.',
        'tallas.*.in' => 'Elegí las tallas de la lista.',
        'estado.in' => 'Elegí si el servicio queda activo o pausado.',
        'nuevaCategoria.required' => 'Escribí el nombre de la categoría.',
        'nuevaCategoria.min' => 'El nombre de la categoría tiene que tener al menos :min letras.',
        'nuevaCategoria.max' => 'El nombre de la categoría no puede tener más de :max caracteres.',
    ];

    /** Uuid del servicio que se edita; nulo cuando se crea uno nuevo. */
    #[Locked]
    public ?string $servicioUuid = null;

    public string $nombre = '';

    /** «c:{uuid}» de una categoría del taller o «t:{clave}» de una técnica sin categoría todavía. */
    public string $categoria = '';

    public string $tipo = 'playera';

    public string $sustrato = '';

    /** @var array<string, string> clave de la característica → valor */
    public array $valores = [];

    public string $dias = '';

    public string $minimo = '';

    /** @var list<array{desde: string, hasta: string, precio: int}> */
    public array $escalas = [];

    /** @var list<string> */
    public array $colores = [];

    /** @var list<string> */
    public array $tallas = [];

    public bool $requiereMockup = true;

    public bool $cobrarTintaAdicional = false;

    public bool $respetarMinimo = false;

    /** «activo» o «pausado». */
    public string $estado = 'activo';

    /** Cantidad con la que se prueba la vista previa. */
    public string $cantidadPrueba = '100';

    /** Ventana «Nueva categoría» abierta. */
    #[Locked]
    public bool $creandoCategoria = false;

    public string $nuevaCategoria = '';

    /** Ventana «Características de …» abierta. */
    #[Locked]
    public bool $configurandoCaracteristicas = false;

    /** La selección de categoría y el tipo de antes del cambio, para volver atrás si el valor no sirve. */
    private string $categoriaAnterior = '';

    private string $tipoAnterior = '';

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('catalogo.ver');
    }

    public function mount(CatalogoDelTaller $catalogo, ?Servicio $servicio = null): void
    {
        if ($servicio === null) {
            $this->authorize('catalogo.gestionar');
            $this->nuevo($catalogo);

            return;
        }

        $this->servicioUuid = $servicio->uuid;
        $this->cargar($servicio->load(['categoria', 'escalas']));
    }

    // --- Cambios en el formulario ------------------------------------------

    public function updatingCategoria(): void
    {
        $this->categoriaAnterior = $this->categoria;
    }

    /**
     * «+ Crear categoría nueva…» no es una categoría: abre la ventana y el
     * selector se queda donde estaba.
     */
    public function updatedCategoria(string $valor, CatalogoDelTaller $catalogo): void
    {
        $this->authorize('catalogo.gestionar');

        if ($valor === self::NUEVA_CATEGORIA) {
            $this->categoria = $this->categoriaAnterior;
            $this->nuevaCategoria = '';
            $this->resetValidation('nuevaCategoria');
            $this->creandoCategoria = true;

            return;
        }

        if (! in_array($valor, array_column($catalogo->opcionesDeCategoria(), 'valor'), true)) {
            $this->categoria = $this->categoriaAnterior;

            return;
        }

        if ($this->servicioUuid === null) {
            $this->sugerirTipo($catalogo);
        }
    }

    public function updatingTipo(): void
    {
        $this->tipoAnterior = $this->tipo;
    }

    /**
     * Cambiar el tipo descarta las tallas que el nuevo tipo no tiene.
     */
    public function updatedTipo(string $valor): void
    {
        $this->authorize('catalogo.gestionar');

        $tipo = TipoProducto::tryFrom($valor);

        if ($tipo === null) {
            $this->tipo = $this->tipoAnterior;

            return;
        }

        $this->tallas = array_values(array_intersect($this->tallas, $tipo->tallas()));
    }

    public function agregarEscala(EscalasDeServicio $escalas): void
    {
        $this->authorize('catalogo.gestionar');

        if (count($this->escalas) >= EscalasDeServicio::MAXIMO) {
            return;
        }

        $this->escalas[] = ['desde' => (string) $escalas->siguienteDesde($this->escalas), 'hasta' => '', 'precio' => 0];
    }

    public function quitarEscala(int $posicion): void
    {
        $this->authorize('catalogo.gestionar');

        unset($this->escalas[$posicion]);

        $this->escalas = array_values($this->escalas);
        $this->resetValidation('escalas');
    }

    // --- Ventanas ----------------------------------------------------------

    public function cerrarVentana(): void
    {
        $this->creandoCategoria = false;
        $this->configurandoCaracteristicas = false;
        $this->resetValidation('nuevaCategoria');
    }

    /**
     * Crea la categoría (o reutiliza la que ya se llama así) y la deja elegida.
     */
    public function crearCategoria(GestorDeCategorias $categorias): void
    {
        $this->authorize('catalogo.gestionar');

        $this->nuevaCategoria = trim($this->nuevaCategoria);
        $this->validate(['nuevaCategoria' => ['required', 'string', 'min:2', 'max:80']], self::MENSAJES);

        $creada = $categorias->crear($this->nuevaCategoria, Auth::user());

        $this->categoria = GestorDeCategorias::CATEGORIA.$creada->uuid;
        $this->nuevaCategoria = '';
        $this->creandoCategoria = false;
    }

    /**
     * Abre «Características de …». Si la categoría todavía es una técnica sin
     * crear, se crea ahora: marcar características es actuar sobre una categoría.
     */
    public function configurarCaracteristicas(GestorDeCategorias $categorias): void
    {
        $this->authorize('catalogo.gestionar');

        $this->categoria = GestorDeCategorias::CATEGORIA.$categorias->resolver($this->categoria, Auth::user())->uuid;
        $this->configurandoCaracteristicas = true;
    }

    public function alternarCaracteristica(string $clave, CatalogoDelTaller $catalogo, GestorDeCategorias $categorias): void
    {
        $this->authorize('catalogo.gestionar');

        $categoria = $catalogo->categoriaDe($this->categoria) ?? abort(404);

        $categorias->alternarCaracteristica($categoria, $clave, Auth::user());
    }

    // --- Guardar y eliminar ------------------------------------------------

    public function guardar(GestorDeServicios $servicios): void
    {
        $this->authorize('catalogo.gestionar');

        $this->nombre = trim($this->nombre);
        $this->sustrato = trim($this->sustrato);
        $this->valores = array_map(static fn (mixed $valor): string => is_string($valor) ? trim($valor) : '', $this->valores);

        $tipo = TipoProducto::tryFrom($this->tipo) ?? TipoProducto::Otro;

        $this->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:120'],
            'categoria' => ['required', 'string', 'max:60'],
            'tipo' => ['required', Rule::enum(TipoProducto::class)],
            'sustrato' => ['nullable', 'string', 'max:160'],
            'valores' => ['array', 'max:20'],
            'valores.*' => ['nullable', 'string', 'max:120'],
            'dias' => ['required', 'integer', 'min:0', 'max:365'],
            'minimo' => ['required', 'integer', 'min:1', 'max:1000000'],
            'escalas' => ['required', 'array', 'min:1', 'max:'.EscalasDeServicio::MAXIMO],
            'escalas.*.desde' => ['required', 'integer', 'min:1', 'max:99999999'],
            'escalas.*.hasta' => ['nullable', 'integer', 'max:99999999', 'gte:escalas.*.desde'],
            'escalas.*.precio' => ['integer', 'min:1', 'max:'.VistaPreviaDeCotizacion::PRECIO_MAXIMO_CENTAVOS],
            'colores' => ['array', 'max:'.count(Servicio::COLORES)],
            'colores.*' => ['string', Rule::in(array_keys(Servicio::COLORES))],
            'tallas' => ['array', 'max:'.count($tipo->tallas())],
            'tallas.*' => ['string', Rule::in($tipo->tallas())],
            'estado' => ['required', Rule::in(['activo', 'pausado'])],
        ], self::MENSAJES);

        $servicio = $servicios->guardar($this->servicio(), new DatosDeServicio(
            nombre: $this->nombre,
            categoria: $this->categoria,
            tipo: $tipo,
            sustrato: $this->sustrato === '' ? null : $this->sustrato,
            diasProduccion: (int) $this->dias,
            cantidadMinima: (int) $this->minimo,
            activo: $this->estado === 'activo',
            colores: $this->colores,
            tallas: $this->tallas,
            valores: $this->valores,
            requiereMockup: $this->requiereMockup,
            cobrarTintaAdicional: $this->cobrarTintaAdicional,
            respetarMinimo: $this->respetarMinimo,
            escalas: array_map(static fn (array $escala): array => [
                'desde' => (int) $escala['desde'],
                'hasta' => trim((string) $escala['hasta']) === '' ? null : (int) $escala['hasta'],
                'precio' => (int) $escala['precio'],
            ], $this->escalas),
        ), Auth::user());

        session()->put('catalogo.aviso', $this->servicioUuid === null ? "Creaste el servicio «{$servicio->nombre}»." : "Guardaste los cambios de «{$servicio->nombre}».");

        $this->redirectRoute('taller.catalogo');
    }

    public function eliminar(GestorDeServicios $servicios): void
    {
        $this->authorize('catalogo.gestionar');

        $servicios->eliminar($this->servicio() ?? abort(404), Auth::user());

        session()->put('catalogo.aviso', "Eliminaste el servicio «{$this->nombre}».");

        $this->redirectRoute('taller.catalogo');
    }

    // --- Dibujo ------------------------------------------------------------

    public function render(CatalogoDelTaller $catalogo, VistaPreviaDeCotizacion $vistaPrevia): View
    {
        $tipo = TipoProducto::tryFrom($this->tipo) ?? TipoProducto::Otro;
        $opciones = $catalogo->opcionesDeCategoria();
        $categoria = $catalogo->categoriaDe($this->categoria);
        $etiquetaDeCategoria = collect($opciones)->firstWhere('valor', $this->categoria)['etiqueta'] ?? '';

        return view('livewire.taller.catalogo-servicio', [
            'nuevo' => $this->servicioUuid === null,
            'puedeGestionar' => Auth::user()->can('catalogo.gestionar'),
            'opcionesDeCategoria' => $opciones,
            'nuevaCategoriaValor' => self::NUEVA_CATEGORIA,
            'etiquetaDeCategoria' => $etiquetaDeCategoria,
            'tipos' => TipoProducto::cases(),
            'tipoActual' => $tipo,
            'colorDeMuestra' => Servicio::COLORES,
            'caracteristicas' => $catalogo->caracteristicasDe($this->categoria),
            'opcionesDeCaracteristicas' => $this->configurandoCaracteristicas && $categoria !== null ? $catalogo->opcionesDeCaracteristicas($categoria) : [],
            'serviciosDeLaCategoria' => $categoria === null ? 0 : $catalogo->totalDeServicios($categoria),
            'erroresDeEscalas' => $this->erroresDeEscalas(),
            'vistaPrevia' => $vistaPrevia->para($this->escalas, $this->cantidadPrueba, $this->minimo, $this->dias, $this->respetarMinimo),
        ])->layout('components.layouts.taller', [
            'seccion' => 'catalogo',
            'titulo' => $this->servicioUuid === null ? 'Nuevo servicio' : 'Editar servicio',
            'subtitulo' => $etiquetaDeCategoria,
        ]);
    }

    // --- Internos ----------------------------------------------------------

    private function servicio(): ?Servicio
    {
        return $this->servicioUuid === null
            ? null
            : Servicio::query()->where('uuid', $this->servicioUuid)->firstOrFail();
    }

    private function nuevo(CatalogoDelTaller $catalogo): void
    {
        $this->categoria = $catalogo->opcionesDeCategoria()[0]['valor'] ?? '';
        $this->sugerirTipo($catalogo);
        $this->escalas = [
            ['desde' => '1', 'hasta' => '49', 'precio' => 0],
            ['desde' => '50', 'hasta' => '', 'precio' => 0],
        ];
    }

    /**
     * Un servicio nuevo de una técnica de imprenta arranca como material impreso (sin tallas) y no como
     * playera; al pasar a una categoría que no es de imprenta vuelve al tipo de siempre.
     */
    private function sugerirTipo(CatalogoDelTaller $catalogo): void
    {
        $sugerido = TipoProducto::sugeridoPara($catalogo->tecnicaDe($this->categoria));

        if ($sugerido !== null) {
            $this->tipo = $sugerido->value;
        } elseif ($this->tipo === TipoProducto::Impreso->value) {
            $this->tipo = TipoProducto::Playera->value;
        }

        $this->tallas = array_values(array_intersect($this->tallas, (TipoProducto::tryFrom($this->tipo) ?? TipoProducto::Otro)->tallas()));
    }

    private function cargar(Servicio $servicio): void
    {
        $this->nombre = $servicio->nombre;
        $this->categoria = GestorDeCategorias::CATEGORIA.$servicio->categoria->uuid;
        $this->tipo = $servicio->tipo_producto;
        $this->sustrato = (string) $servicio->sustrato;
        $this->valores = $servicio->valores_caracteristicas;
        $this->dias = (string) $servicio->dias_produccion;
        $this->minimo = (string) $servicio->cantidad_minima;
        $this->escalas = $servicio->escalas
            ->map(static fn (EscalaPrecio $escala): array => ['desde' => (string) $escala->desde, 'hasta' => (string) $escala->hasta, 'precio' => $escala->precio_centavos])
            ->all();
        $this->colores = $servicio->colores;
        $this->tallas = $servicio->tallas;
        $this->requiereMockup = $servicio->requiere_mockup;
        $this->cobrarTintaAdicional = $servicio->cobrar_tinta_adicional;
        $this->respetarMinimo = $servicio->respetar_minimo;
        $this->estado = $servicio->activo ? 'activo' : 'pausado';
    }

    /**
     * Los mensajes de las escalas, sin repetir, para listarlos debajo de ellas.
     *
     * @return list<string>
     */
    private function erroresDeEscalas(): array
    {
        return collect($this->getErrorBag()->messages())
            ->filter(static fn (array $mensajes, string $campo): bool => str_starts_with($campo, 'escalas'))
            ->flatten()
            ->unique()
            ->values()
            ->all();
    }
}
