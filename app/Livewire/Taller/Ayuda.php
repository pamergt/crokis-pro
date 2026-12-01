<?php

namespace App\Livewire\Taller;

use App\Services\Soporte\CentroDeAyuda;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Ayuda del workspace: el centro de ayuda y el panel para escribir a soporte.
 * Acá solo se arma la página; las preguntas (con su skeleton, carga diferida)
 * y el panel son componentes aparte.
 */
class Ayuda extends Component
{
    public function mount(): void
    {
        $this->authorize('ayuda.ver');
    }

    public function render(CentroDeAyuda $centro): View
    {
        $this->authorize('ayuda.ver');

        $total = $centro->total();

        return view('livewire.taller.ayuda')->layout('components.layouts.taller', [
            'seccion' => 'ayuda',
            'titulo' => 'Ayuda',
            'subtitulo' => $total === 0
                ? null
                : $total.' '.($total === 1 ? 'pregunta frecuente' : 'preguntas frecuentes').' sobre cómo usar el sistema',
        ]);
    }
}
