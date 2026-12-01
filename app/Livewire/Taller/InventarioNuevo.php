<?php

namespace App\Livewire\Taller;

use App\Enums\CategoriaDeInsumo;
use App\Enums\UnidadDeInsumo;
use App\Services\Inventario\Cantidades;
use App\Services\Inventario\GestorDeInsumos;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Agregar un insumo al inventario: qué es, en qué se cuenta, cuánto hay, desde
 * cuánto se avisa que se acaba y cuánto cuesta. Pide `inventario.gestionar`.
 * Las reglas del dato viven en `GestorDeInsumos`; acá solo se arma la pantalla
 * y se calcula «Valor de este insumo» mientras se escribe.
 */
#[Layout('components.layouts.taller', [
    'seccion' => 'inventario',
    'titulo' => 'Nuevo insumo',
    'subtitulo' => 'Agregar un material al inventario',
])]
class InventarioNuevo extends Component
{
    public string $nombre = '';

    public string $categoria = CategoriaDeInsumo::PREDETERMINADA->value;

    public string $unidad = UnidadDeInsumo::PREDETERMINADA->value;

    public string $existencia = '';

    public string $punto_reorden = '';

    public int $costo_unitario_centavos = 0;

    public string $proveedor = '';

    public bool $avisar_reorden = true;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('inventario.gestionar');
    }

    public function guardar(GestorDeInsumos $insumos): void
    {
        $this->authorize('inventario.gestionar');

        $insumo = $insumos->crear(Auth::user(), [
            'nombre' => $this->nombre,
            'categoria' => $this->categoria,
            'unidad' => $this->unidad,
            'existencia' => $this->existencia,
            'punto_reorden' => $this->punto_reorden,
            'costo_unitario_centavos' => $this->costo_unitario_centavos,
            'proveedor' => $this->proveedor,
            'avisar_reorden' => $this->avisar_reorden,
        ]);

        session()->put('inventario.aviso', "Agregaste «{$insumo->nombre}» a tu inventario.");

        $this->redirectRoute('taller.inventario');
    }

    public function render(): View
    {
        $existencia = Cantidades::leer($this->existencia) ?? 0;

        return view('livewire.taller.inventario-nuevo', [
            'categorias' => CategoriaDeInsumo::opciones(),
            'unidades' => UnidadDeInsumo::opciones(),
            'maximoCosto' => GestorDeInsumos::MAX_COSTO_CENTAVOS,
            'existenciaLeida' => $existencia / 100,
            'valorCentavos' => Cantidades::costo($existencia, max(0, $this->costo_unitario_centavos)),
        ]);
    }
}
