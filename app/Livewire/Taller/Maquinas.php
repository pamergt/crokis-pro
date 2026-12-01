<?php

namespace App\Livewire\Taller;

use App\Livewire\Taller\Maquinas\DelTallerActual;
use App\Services\Produccion\Capacidad\ResumenDeMaquinas;
use App\Services\Produccion\CapacidadDeMaquinas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Máquinas y capacidad del taller. La vista sale de la URL: las máquinas
 * con su estado o la capacidad por técnica. Acá se arma la cabecera y se
 * decide si el taller ya tiene máquinas; el contenido lo trae, con su
 * skeleton, un componente aparte (carga diferida).
 */
class Maquinas extends Component
{
    use DelTallerActual;

    public const VISTAS = ['maquinas', 'capacidad'];

    #[Locked]
    public string $vista = 'maquinas';

    public function mount(string $vista = 'maquinas'): void
    {
        abort_unless(in_array($vista, self::VISTAS, true), 404);

        $this->authorize('maquinas.ver');

        $this->vista = $vista;
    }

    public function render(CapacidadDeMaquinas $capacidad): View
    {
        $this->authorize('maquinas.ver');

        $resumen = $capacidad->resumen($this->taller());

        return view('livewire.taller.maquinas', [
            'vacio' => $resumen->estaVacio(),
            'puedeGestionar' => Gate::allows('maquinas.gestionar'),
        ])->layout('components.layouts.taller', [
            'seccion' => 'maquinas',
            'titulo' => 'Máquinas y capacidad',
            'subtitulo' => $resumen->estaVacio() ? null : self::subtitulo($resumen),
        ]);
    }

    /**
     * «9 máquinas · 10 unidades · 5 de 6 técnicas activas»: la línea bajo el título.
     */
    public static function subtitulo(ResumenDeMaquinas $resumen): string
    {
        return self::contar($resumen->maquinas, 'máquina', 'máquinas')
            .' · '.self::contar($resumen->unidades, 'unidad', 'unidades')
            ." · {$resumen->tecnicasActivas} de {$resumen->tecnicasTotales} técnicas activas";
    }

    public static function contar(int $cantidad, string $singular, string $plural): string
    {
        return $cantidad.' '.($cantidad === 1 ? $singular : $plural);
    }
}
