<?php

namespace App\Livewire\Taller;

use App\Enums\MotivoDeMovimiento;
use App\Enums\TipoDeMovimiento;
use App\Models\Inventario\Insumo;
use App\Services\Inventario\Cantidades;
use App\Services\Inventario\ConsultaDeInventario;
use App\Services\Inventario\PedidosParaConsumo;
use App\Services\Inventario\RegistradorDeMovimientos;
use App\Services\Inventario\VistaPreviaDeMovimiento;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Registrar un movimiento de inventario: una entrada, una salida o un ajuste
 * por conteo de un insumo, con su motivo y, si es un consumo, el pedido al que
 * se carga. Mientras se escribe, «Cómo queda el stock» dice qué existencia
 * dejaría y avisa si queda en cero o bajo el punto de reorden. Pide
 * `inventario.gestionar`; la existencia solo cambia dentro de
 * `RegistradorDeMovimientos`, que repite todas las comprobaciones.
 */
#[Layout('components.layouts.taller', ['seccion' => 'inventario', 'titulo' => 'Movimiento'])]
class InventarioMovimiento extends Component
{
    /** Uuid del insumo. Cambia al elegir otro en la lista; siempre se busca dentro del taller. */
    public string $insumo = '';

    /** Valor de TipoDeMovimiento; solo lo cambia `elegirTipo()`. */
    #[Locked]
    public string $tipo = '';

    public string $cantidad = '';

    /** Valor de MotivoDeMovimiento; el que admite el tipo se valida al guardar. */
    public string $motivo = '';

    /** Referencia libre o, en un consumo, el pedido elegido («PD-1042 · Colegio Belén»). */
    public string $nota = '';

    /** Uuid del pedido elegido para un «Consumo en pedido»: solo lo fija `elegirPedido()`. */
    #[Locked]
    public ?string $pedido = null;

    public function mount(string $insumo): void
    {
        $this->insumo = $insumo;
        $this->tipo = TipoDeMovimiento::Entrada->value;
        $this->motivo = TipoDeMovimiento::Entrada->motivoInicial()->value;

        // Un uuid de otro taller o que no existe es un 404 desde la primera carga.
        $this->buscarInsumo();
    }

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('inventario.gestionar');
    }

    public function elegirTipo(string $tipo): void
    {
        $nuevo = TipoDeMovimiento::tryFrom($tipo);

        if ($nuevo === null || $nuevo->value === $this->tipo) {
            return;
        }

        $this->tipo = $nuevo->value;
        $this->cambiarMotivo($nuevo->motivoInicial());
        $this->resetErrorBag();
    }

    /**
     * Otro insumo de la lista: se conserva lo escrito y cambian el stock y el historial.
     */
    public function updatedInsumo(): void
    {
        $insumo = $this->buscarInsumo();

        $this->resetErrorBag();
        $this->dispatch('subtitulo', texto: $insumo->nombre);
        $this->js('window.history.replaceState(window.history.state, "", '.json_encode(route('taller.inventario.movimiento', $insumo->uuid, absolute: false)).')');
    }

    public function updatedMotivo(): void
    {
        $motivo = MotivoDeMovimiento::tryFrom($this->motivo);

        $this->cambiarMotivo($motivo !== null && $this->tipoElegido()->admite($motivo) ? $motivo : $this->tipoElegido()->motivoInicial());
    }

    /**
     * Quien edita el texto después de elegir un pedido lo suelta: pasa a ser una nota.
     */
    public function updatedNota(): void
    {
        $this->pedido = null;
    }

    public function elegirPedido(string $uuid, PedidosParaConsumo $pedidos): void
    {
        $this->authorize('inventario.gestionar');

        $encontrado = $this->motivo === MotivoDeMovimiento::ConsumoPedido->value ? $pedidos->encontrar($uuid) : null;

        if ($encontrado === null) {
            $this->addError('nota', 'Ese pedido no está en tu taller. Buscalo de nuevo.');

            return;
        }

        $this->resetErrorBag('nota');
        $this->pedido = $encontrado->uuid;
        $this->nota = PedidosParaConsumo::etiqueta($encontrado);
    }

    public function guardar(RegistradorDeMovimientos $registrador): void
    {
        $this->authorize('inventario.gestionar');

        $insumo = $this->buscarInsumo();
        $tipo = $this->tipoElegido();

        $movimiento = $registrador->registrar(Auth::user(), $insumo, [
            'tipo' => $this->tipo,
            'cantidad' => $this->cantidad,
            'motivo' => $this->motivo,
            'nota' => $this->pedido === null ? $this->nota : null,
            'pedido' => $this->pedido,
        ]);

        $cantidad = Cantidades::formato($movimiento->cantidad)." {$insumo->unidad}";

        session()->put('inventario.aviso', match ($tipo) {
            TipoDeMovimiento::Entrada => "Registraste la entrada de {$cantidad} de «{$insumo->nombre}».",
            TipoDeMovimiento::Salida => "Registraste la salida de {$cantidad} de «{$insumo->nombre}».",
            TipoDeMovimiento::Ajuste => "Ajustaste «{$insumo->nombre}»: quedó en {$cantidad}.",
        });

        $this->redirectRoute('taller.inventario');
    }

    public function render(ConsultaDeInventario $consulta, PedidosParaConsumo $pedidos): View
    {
        $insumo = $this->buscarInsumo();
        $tipo = $this->tipoElegido();
        $conPedido = $this->motivo === MotivoDeMovimiento::ConsumoPedido->value;

        return view('livewire.taller.inventario-movimiento', [
            'insumoActual' => $insumo,
            'insumos' => collect($consulta->insumos())->pluck('nombre', 'uuid')->all(),
            'tipoElegido' => $tipo,
            'tipos' => TipoDeMovimiento::cases(),
            'motivos' => $tipo->opcionesDeMotivo(),
            'conPedido' => $conPedido,
            'sugerencias' => $conPedido && $this->pedido === null ? $pedidos->buscar($this->nota) : [],
            'vista' => new VistaPreviaDeMovimiento($insumo, $tipo, Cantidades::leer($this->cantidad) ?? 0),
            'historial' => $consulta->ultimosMovimientos($insumo),
        ])->layoutData(['subtitulo' => $insumo->nombre]);
    }

    /**
     * El insumo del uuid, buscado dentro del taller: de otro taller o borrado es un 404.
     */
    private function buscarInsumo(): Insumo
    {
        abort_unless(Str::isUuid($this->insumo), 404);

        return Insumo::query()->where('uuid', $this->insumo)->firstOrFail();
    }

    private function tipoElegido(): TipoDeMovimiento
    {
        return TipoDeMovimiento::tryFrom($this->tipo) ?? TipoDeMovimiento::Entrada;
    }

    /**
     * Un motivo nuevo suelta el pedido y, si la nota era el pedido, la limpia.
     */
    private function cambiarMotivo(MotivoDeMovimiento $motivo): void
    {
        if ($this->pedido !== null) {
            $this->nota = '';
        }

        $this->pedido = null;
        $this->motivo = $motivo->value;
    }
}
