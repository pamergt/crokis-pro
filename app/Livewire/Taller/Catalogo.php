<?php

namespace App\Livewire\Taller;

use App\Models\Catalogo\Servicio;
use App\Services\Catalogo\CatalogoDelTaller;
use App\Services\Catalogo\GestorDeServicios;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Catálogo: los servicios del taller agrupados por categoría, con su rango de
 * precios, y el interruptor para activarlos o pausarlos. Ver pide `catalogo.ver`;
 * pausar y crear, `catalogo.gestionar`.
 *
 * Carga diferida: la página responde de una vez con el skeleton y la lista
 * llega en una segunda petición.
 */
#[Lazy]
#[Layout('components.layouts.taller', [
    'seccion' => 'catalogo',
    'titulo' => 'Catálogo',
    'subtitulo' => 'Servicios, escalas de precio y tiempos que alimentan tus cotizaciones',
])]
class Catalogo extends Component
{
    /** Lo que se busca en el nombre, el sustrato y la categoría. */
    #[Url(as: 'q', except: '')]
    public string $busqueda = '';

    /** Uuid de la categoría elegida en los chips; vacío = todas. */
    #[Url(as: 'categoria', except: '')]
    public string $categoria = '';

    /** Confirmación del último guardado en el editor, que llega por la sesión. */
    #[Locked]
    public ?string $aviso = null;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('catalogo.ver');
    }

    public function mount(): void
    {
        $this->aviso = session()->pull('catalogo.aviso');
    }

    /**
     * El skeleton mientras llega la lista.
     */
    public function placeholder(): View
    {
        return view('livewire.taller.catalogo-cargando');
    }

    public function alternarActivo(string $servicio, GestorDeServicios $servicios): void
    {
        $this->authorize('catalogo.gestionar');

        abort_unless(Str::isUuid($servicio), 404);

        $servicios->alternarActivo(Servicio::query()->where('uuid', $servicio)->firstOrFail(), Auth::user());
    }

    public function render(CatalogoDelTaller $catalogo): View
    {
        $lista = $catalogo->lista($this->busqueda, $this->categoria);

        return view('livewire.taller.catalogo', [
            ...$lista,
            'puedeGestionar' => Auth::user()->can('catalogo.gestionar'),
        ]);
    }
}
