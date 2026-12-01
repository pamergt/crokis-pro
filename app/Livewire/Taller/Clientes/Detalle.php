<?php

namespace App\Livewire\Taller\Clientes;

use App\Models\Ventas\Cliente;
use App\Services\Clientes\ArmadorDeFichas;
use App\Services\Clientes\FichaDelCliente;
use App\Services\Clientes\NotasDeCliente;
use App\Services\Clientes\VisibilidadDeMontos;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Detalle de un cliente: sus datos de contacto, el historial de pedidos,
 * sus números y las notas internas. Desde acá se abren dos paneles: «Editar
 * datos» (`clientes.gestionar`) y «Nuevo pedido» (`pedidos.gestionar`), cada
 * uno su propio componente que se monta solo mientras está abierto.
 *
 * Al cliente se llega por su uuid y siempre dentro del taller actual.
 */
#[Layout('components.layouts.taller', ['seccion' => 'clientes'])]
class Detalle extends Component
{
    public const PANEL_EDICION = 'edicion';

    public const PANEL_PEDIDO = 'pedido';

    #[Locked]
    public string $uuid = '';

    /** Panel abierto: uno de PANEL_* o ninguno. */
    #[Locked]
    public ?string $panel = null;

    /** Lo que quedó hecho («Guardaste los cambios…»). */
    #[Locked]
    public ?string $aviso = null;

    /** Nota que se está escribiendo. */
    public string $nota = '';

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('clientes.ver');
    }

    public function mount(string $cliente): void
    {
        $this->uuid = $this->cliente($cliente)->uuid;

        // El aviso llega de otra pantalla por la sesión; se toma una sola vez.
        $this->aviso = session()->pull('clientes.aviso');
    }

    public function abrirEdicion(): void
    {
        $this->authorize('clientes.gestionar');

        $this->panel = self::PANEL_EDICION;
    }

    public function abrirPedido(): void
    {
        $this->authorize('pedidos.gestionar');

        $this->panel = self::PANEL_PEDIDO;
    }

    #[On('cerrar-panel')]
    public function cerrarPanel(): void
    {
        $this->panel = null;
    }

    #[On('pedido-registrado')]
    public function pedidoRegistrado(string $numero): void
    {
        $this->panel = null;
        $this->aviso = "Registraste el pedido {$numero} para {$this->cliente($this->uuid)->nombre}.";
    }

    public function guardarNota(NotasDeCliente $notas): void
    {
        $this->authorize('clientes.gestionar');

        $notas->agregar(Auth::user(), $this->cliente($this->uuid), $this->nota);

        $this->nota = '';
        $this->aviso = null;
    }

    public function render(ArmadorDeFichas $fichas, VisibilidadDeMontos $visibilidad): View
    {
        $usuario = Auth::user();
        $ficha = $fichas->para($this->cliente($this->uuid), $usuario);
        $cliente = $ficha->cliente();

        return view('livewire.taller.clientes.detalle', [
            'ficha' => $ficha,
            'conMontos' => $visibilidad->montos($usuario),
            'conSaldos' => $visibilidad->saldos($usuario) !== null,
            'puedeEditar' => $usuario->can('clientes.gestionar'),
            'puedePedir' => $usuario->can('pedidos.gestionar'),
            'urlPedidos' => Route::has('taller.pedidos') ? route('taller.pedidos', ['cliente' => $cliente->uuid]) : null,
            'urlsDePedidos' => $this->urlsDePedidos($ficha),
        ])->layoutData([
            'titulo' => $cliente->nombre,
            'subtitulo' => implode(' · ', array_filter([$cliente->contacto, $cliente->telefono])),
        ]);
    }

    /**
     * A dónde lleva cada pedido del historial; sin pantalla de detalle de pedidos, ninguno lleva a ningún lado.
     *
     * @return array<string, string> uuid del pedido → URL
     */
    private function urlsDePedidos(FichaDelCliente $ficha): array
    {
        if (! Route::has('taller.pedidos.detalle')) {
            return [];
        }

        $urls = [];

        foreach ($ficha->historial as $pedido) {
            $urls[$pedido->uuid] = route('taller.pedidos.detalle', $pedido->uuid);
        }

        return $urls;
    }

    /**
     * @throws ModelNotFoundException si no es de este taller
     */
    private function cliente(string $uuid): Cliente
    {
        return Cliente::query()->where('uuid', $uuid)->firstOrFail();
    }
}
