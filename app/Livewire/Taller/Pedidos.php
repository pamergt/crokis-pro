<?php

namespace App\Livewire\Taller;

use App\Enums\EstadoPedido;
use App\Models\Plataforma\Taller;
use App\Models\Ventas\Pedido;
use App\Services\Pedidos\ConsultaDePedidos;
use App\Services\Pedidos\FilaDePedido;
use App\Services\Pedidos\FlujoDelPedido;
use App\Services\Pedidos\PlazoDeEntrega;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Pedidos: la lista, el tablero con arrastre y (montada acá) la pestaña
 * Entregas. Cada persona ve los pedidos que su rol alcanza (todos o solo
 * los asignados); el servidor decide qué movimientos del tablero valen.
 *
 * Carga diferida: la página responde de una vez con el skeleton y los
 * pedidos llegan en una segunda petición.
 */
#[Lazy]
#[Layout('components.layouts.taller', ['seccion' => 'pedidos'])]
class Pedidos extends Component
{
    public const VISTAS = ['lista', 'tablero', 'entregas'];

    /** Filas que se piden por vez en la lista. */
    private const POR_VEZ = 30;

    /** Tarjetas que muestra cada columna del tablero. */
    private const POR_COLUMNA = 40;

    #[Locked]
    public string $vista = 'lista';

    #[Url(as: 'estado', except: 'todos')]
    public string $estado = 'todos';

    #[Url(as: 'fechas', except: 'todo')]
    public string $rango = 'todo';

    #[Url(as: 'q', except: '')]
    public string $busqueda = '';

    /** Uuid del cliente cuyos pedidos se ven (el enlace «Ver todos los pedidos» de Clientes). */
    #[Url(as: 'cliente', except: '')]
    public string $cliente = '';

    public int $limite = self::POR_VEZ;

    public function mount(string $vista = 'lista'): void
    {
        abort_unless(in_array($vista, self::VISTAS, true), 404);

        $this->vista = $vista;
    }

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        Gate::authorize('viewAny', Pedido::class);
    }

    /**
     * El skeleton: la barra de pestañas y filtros sin cifras, y filas que pulsan.
     */
    public function placeholder(): View
    {
        $vista = request()->route('vista');

        return view('livewire.taller.pedidos-cargando', [
            ...$this->barra(in_array($vista, self::VISTAS, true) ? $vista : 'lista'),
            'conteos' => null,
        ]);
    }

    public function updatedEstado(): void
    {
        $this->limite = self::POR_VEZ;
    }

    public function updatedRango(): void
    {
        $this->limite = self::POR_VEZ;
    }

    public function updatedBusqueda(): void
    {
        $this->limite = self::POR_VEZ;
    }

    public function updatedCliente(): void
    {
        $this->limite = self::POR_VEZ;
    }

    public function quitarCliente(): void
    {
        $this->reset('cliente');
        $this->limite = self::POR_VEZ;
    }

    public function mostrarMas(): void
    {
        $this->limite += self::POR_VEZ;
    }

    public function limpiarFiltros(): void
    {
        $this->reset('estado', 'rango', 'busqueda', 'cliente', 'limite');
    }

    /**
     * Lo que dispara arrastrar una tarjeta o elegir el estado en su selector.
     * El navegador solo propone: el flujo valida y, si no vale, el tablero
     * redibujado deja la tarjeta donde estaba y se muestra el motivo.
     */
    public function mover(string $pedido, string $estado, FlujoDelPedido $flujo): void
    {
        $destino = EstadoPedido::tryFrom($estado);
        $usuario = Auth::user();

        $modelo = Str::isUuid($pedido)
            ? Pedido::query()->visiblesPara($usuario)->where('uuid', $pedido)->first()
            : null;

        if ($destino === null || $modelo === null) {
            $this->addError('estado', 'Ese pedido ya no está disponible. Actualizá la pantalla.');

            return;
        }

        $this->resetErrorBag('estado');

        $flujo->mover($modelo, $destino, $usuario);
    }

    public function render(ConsultaDePedidos $consulta, FlujoDelPedido $flujo): View
    {
        abort_if($this->vista === 'entregas' && Gate::denies('pedidos.ver'), 403);

        $usuario = Auth::user();
        $vista = $this->vista;
        $datos = $this->barra($vista);

        if ($vista === 'entregas') {
            return view('livewire.taller.pedidos', $datos);
        }

        $filtros = $this->filtros($vista);
        $plazo = PlazoDeEntrega::para($this->taller());

        try {
            $conteos = $consulta->conteos($usuario, $filtros['cliente']);

            $datos += $vista === 'lista'
                ? $this->datosDeLista($consulta, $plazo, $filtros)
                : $this->datosDeTablero($consulta, $flujo, $plazo, $filtros);
        } catch (QueryException|LostConnectionException $error) {
            // Una base caída no tumba la pantalla: la tarjeta de error ofrece reintentar.
            report($error);

            return view('livewire.taller.pedidos', [...$datos, 'error' => true, 'conteos' => null, 'filtros' => $filtros]);
        }

        return view('livewire.taller.pedidos', [
            ...$datos,
            'error' => false,
            'conteos' => $conteos,
            'clienteFiltrado' => $filtros['cliente'] === '' ? null : ($consulta->nombreDelCliente($filtros['cliente']) ?? 'Cliente que no existe'),
            // «Vacío» es que el taller no tiene ningún pedido, no que el filtro no encontró nada.
            'vacio' => $this->sinPedidos($filtros['cliente'] === '' ? $conteos : $consulta->conteos($usuario)),
            'filtros' => $filtros,
        ]);
    }

    /**
     * @param  array{estado: string, rango: string, busqueda: string, cliente: string}  $filtros
     * @return array<string, mixed>
     */
    private function datosDeLista(ConsultaDePedidos $consulta, PlazoDeEntrega $plazo, array $filtros): array
    {
        $resultado = $consulta->lista(Auth::user(), $plazo, $filtros, $this->limite);

        return [
            'filas' => $resultado['filas']->map(fn (Pedido $pedido): FilaDePedido => FilaDePedido::de($pedido, $plazo))->all(),
            'hayMas' => $resultado['hayMas'],
        ];
    }

    /**
     * @param  array{estado: string, rango: string, busqueda: string, cliente: string}  $filtros
     * @return array<string, mixed>
     */
    private function datosDeTablero(ConsultaDePedidos $consulta, FlujoDelPedido $flujo, PlazoDeEntrega $plazo, array $filtros): array
    {
        $usuario = Auth::user();

        $columnas = array_map(fn (array $columna): array => [
            'estado' => $columna['estado'],
            'total' => $columna['total'],
            'tarjetas' => $columna['pedidos']->map(fn (Pedido $pedido): array => [
                'fila' => FilaDePedido::de($pedido, $plazo),
                // A qué estados puede pasarla esta persona: las opciones del selector de teclado.
                'destinos' => $flujo->destinos($pedido, $usuario),
            ])->all(),
        ], $consulta->tablero($usuario, $plazo, $filtros, self::POR_COLUMNA));

        return ['columnas' => $columnas, 'porColumna' => self::POR_COLUMNA];
    }

    /**
     * @param  array<string, int>  $conteos
     */
    private function sinPedidos(array $conteos): bool
    {
        return $conteos['todos'] + $conteos['borrador'] + $conteos['rechazado'] === 0;
    }

    /**
     * Los filtros ya saneados: lo que viene de la URL no es de fiar.
     *
     * @return array{estado: string, rango: string, busqueda: string, cliente: string}
     */
    private function filtros(string $vista): array
    {
        $estado = EstadoPedido::tryFrom($this->estado);
        // Borradores y rechazados no son columnas del tablero.
        $valido = $estado !== null && ($vista === 'lista' || in_array($estado, EstadoPedido::flujo(), true));

        return [
            'estado' => $valido ? $estado->value : 'todos',
            'rango' => array_key_exists($this->rango, ConsultaDePedidos::RANGOS) ? $this->rango : 'todo',
            'busqueda' => Str::limit(trim($this->busqueda), 80, ''),
            'cliente' => Str::limit(trim($this->cliente), 40, ''),
        ];
    }

    /**
     * Lo que la barra superior necesita saber de la persona: qué pestañas ve y si puede crear.
     *
     * @return array<string, mixed>
     */
    private function barra(string $vista): array
    {
        $usuario = Auth::user();

        return [
            'vista' => $vista,
            'puedeCrear' => $usuario->can('pedidos.gestionar'),
            'puedeVerEntregas' => $usuario->can('pedidos.ver'),
            'urlSoporte' => 'mailto:'.config('crokis.soporte.correo').'?subject='.rawurlencode('No cargan los pedidos de '.$this->taller()->nombre),
        ];
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }
}
