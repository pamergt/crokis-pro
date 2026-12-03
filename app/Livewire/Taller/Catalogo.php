<?php

namespace App\Livewire\Taller;

use App\Models\Catalogo\Servicio;
use App\Services\Catalogo\CatalogoDelTaller;
use App\Services\Catalogo\CopiaDeCatalogo;
use App\Services\Catalogo\CopiaDeCatalogoNoDisponible;
use App\Services\Catalogo\GestorDeServicios;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Catálogo: los servicios del taller agrupados por categoría, con su rango de
 * precios, y el interruptor para activarlos o pausarlos. Ver pide `catalogo.ver`;
 * pausar, crear y copiar el catálogo de otra sucursal, `catalogo.gestionar`.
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

    /** Confirmación del último guardado en el editor, que llega por la sesión, o de la última copia. */
    #[Locked]
    public ?string $aviso = null;

    /** Ventana «Copiar de otra sucursal» abierta. */
    #[Locked]
    public bool $copiando = false;

    /** Uuid de la sucursal elegida como origen de la copia; vacío = ninguna. El servidor lo comprueba siempre. */
    public string $origen = '';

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

    // --- Copiar de otra sucursal -------------------------------------------

    /**
     * Abre la ventana. Con una sola sucursal posible, ya queda elegida.
     */
    public function abrirCopia(CopiaDeCatalogo $copia): void
    {
        $this->authorize('catalogo.gestionar');

        $origenes = $copia->origenes(Auth::user());

        abort_if($origenes === [], 403);

        $this->origen = count($origenes) === 1 ? $origenes[0]['uuid'] : '';
        $this->resetErrorBag();
        $this->copiando = true;
    }

    public function cerrarCopia(): void
    {
        $this->copiando = false;
        $this->origen = '';
        $this->resetErrorBag();
    }

    public function updatedOrigen(): void
    {
        $this->authorize('catalogo.gestionar');

        $this->resetErrorBag();
    }

    /**
     * Copia lo que falta de la sucursal elegida. El servidor vuelve a comprobar que
     * es una sucursal de la persona y que puede ver su catálogo; si algo falla a la
     * mitad no queda nada copiado.
     */
    public function copiar(CopiaDeCatalogo $copia): void
    {
        $this->authorize('catalogo.gestionar');

        $this->resetErrorBag();

        try {
            $resumen = $copia->copiar(Auth::user(), $this->origen);
        } catch (CopiaDeCatalogoNoDisponible $excepcion) {
            $this->addError('copia', $excepcion->getMessage());

            return;
        } catch (Throwable $excepcion) {
            report($excepcion);
            $this->addError('copia', 'No pudimos copiar el catálogo y no se cambió nada. Probá de nuevo en un momento.');

            return;
        }

        $this->aviso = $resumen->aviso();
        $this->cerrarCopia();
    }

    public function render(CatalogoDelTaller $catalogo, CopiaDeCatalogo $copia): View
    {
        $lista = $catalogo->lista($this->busqueda, $this->categoria);
        $puedeGestionar = Auth::user()->can('catalogo.gestionar');
        $origenes = $puedeGestionar ? $copia->origenes(Auth::user()) : [];

        return view('livewire.taller.catalogo', [
            ...$lista,
            'puedeGestionar' => $puedeGestionar,
            'puedeCopiar' => $origenes !== [],
            ...($this->copiando && $origenes !== [] ? $this->datosDeLaCopia($copia, $origenes) : []),
        ]);
    }

    /**
     * Lo que dibuja la ventana: las sucursales posibles y, si hay una elegida, qué se copiaría o por qué no se pudo leer.
     *
     * @param  list<array{uuid: string, nombre: string}>  $origenes
     * @return array<string, mixed>
     */
    private function datosDeLaCopia(CopiaDeCatalogo $copia, array $origenes): array
    {
        $datos = ['origenes' => $origenes, 'vistaPrevia' => null, 'errorDeLectura' => null];

        if ($this->origen === '') {
            return $datos;
        }

        try {
            $datos['vistaPrevia'] = $copia->vistaPrevia(Auth::user(), $this->origen);
        } catch (CopiaDeCatalogoNoDisponible $excepcion) {
            $datos['errorDeLectura'] = $excepcion->getMessage();
        } catch (Throwable $excepcion) {
            report($excepcion);
            $datos['errorDeLectura'] = 'No pudimos leer el catálogo de esa sucursal. Probá de nuevo.';
        }

        return $datos;
    }
}
