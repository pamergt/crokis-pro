<?php

namespace App\Livewire\Taller;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.taller', ['seccion' => 'configuracion'])]
class Configuracion extends Component
{
    public const SECCIONES = ['perfil', 'usuarios', 'plan', 'preferencias'];

    public function render(): View
    {
        return view('livewire.taller.configuracion');
    }
}
