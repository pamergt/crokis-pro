<?php

namespace App\Livewire\Taller;

use App\Enums\CategoriaDeInsumo;
use App\Enums\EstadoDeInsumo;
use App\Services\Clientes\FormatoDeDinero;
use App\Services\Inventario\ConsultaDeInventario;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Inventario del taller: sus insumos con la existencia contra el punto de
 * reorden, las alertas de lo que se está acabando y la búsqueda por estado,
 * categoría y texto.
 *
 * Carga diferida: la página responde de una vez con el skeleton y la cabecera
 * («16 insumos · Q 34,120.00 en materiales») y la lista llega en una segunda
 * petición. Ver pide `inventario.ver`; agregar insumos y registrar
 * movimientos, `inventario.gestionar`.
 */
#[Lazy]
#[Layout('components.layouts.taller', ['seccion' => 'inventario'])]
class Inventario extends Component
{
    /** «todos» o un valor de EstadoDeInsumo. */
    #[Url(except: ConsultaDeInventario::TODOS)]
    public string $estado = ConsultaDeInventario::TODOS;

    /** «todas» o un valor de CategoriaDeInsumo. */
    #[Url(except: ConsultaDeInventario::TODAS)]
    public string $categoria = ConsultaDeInventario::TODAS;

    #[Url(as: 'q', except: '')]
    public string $busqueda = '';

    /** Lo que quedó hecho en la pantalla anterior («Agregaste …»). */
    #[Locked]
    public ?string $aviso = null;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('inventario.ver');
    }

    /**
     * Un chip de estado: «todos», «ok», «bajo» o «agotado».
     */
    public function filtrarPorEstado(string $estado): void
    {
        $this->estado = $estado === ConsultaDeInventario::TODOS || EstadoDeInsumo::tryFrom($estado) !== null
            ? $estado
            : ConsultaDeInventario::TODOS;
    }

    /**
     * «Ver solo los bajos» del bloque de alertas: sin búsqueda ni categoría que lo escondan.
     */
    public function verSoloAlertas(string $estado): void
    {
        $this->filtrarPorEstado($estado);
        $this->busqueda = '';
        $this->categoria = ConsultaDeInventario::TODAS;
    }

    /**
     * El skeleton: la cabecera ya dice cuántos insumos hay y cuánto valen; la lista llega después.
     */
    public function placeholder(): View
    {
        $totales = app(ConsultaDeInventario::class)->totales();

        return view('livewire.taller.inventario-cargando')->layoutData([
            'subtitulo' => $totales['insumos'] === 0
                ? 'Materiales del taller'
                : ($totales['insumos'] === 1 ? '1 insumo' : $totales['insumos'].' insumos').' · '.FormatoDeDinero::exacto($totales['valorCentavos']).' en materiales',
        ]);
    }

    public function render(ConsultaDeInventario $consulta): View
    {
        // El aviso llega de otra pantalla por la sesión; se toma una sola vez.
        $this->aviso ??= session()->pull('inventario.aviso');

        // Lo que llega por la URL puede ser cualquier cosa: lo desconocido es «todos».
        if ($this->estado !== ConsultaDeInventario::TODOS && EstadoDeInsumo::tryFrom($this->estado) === null) {
            $this->estado = ConsultaDeInventario::TODOS;
        }

        if ($this->categoria !== ConsultaDeInventario::TODAS && CategoriaDeInsumo::tryFrom($this->categoria) === null) {
            $this->categoria = ConsultaDeInventario::TODAS;
        }

        $chips = [ConsultaDeInventario::TODOS => ['etiqueta' => 'Todos', 'punto' => null]];

        foreach (EstadoDeInsumo::cases() as $caso) {
            $chips[$caso->value] = ['etiqueta' => $caso->etiqueta(), 'punto' => $caso->claseDePunto()];
        }

        return view('livewire.taller.inventario', [
            'panorama' => $consulta->panorama($this->estado, $this->categoria, $this->busqueda),
            'chips' => $chips,
            'categorias' => CategoriaDeInsumo::opciones(),
            'puedeGestionar' => Gate::allows('inventario.gestionar'),
        ]);
    }
}
