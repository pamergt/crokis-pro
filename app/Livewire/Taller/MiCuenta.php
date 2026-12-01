<?php

namespace App\Livewire\Taller;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.taller', ['seccion' => 'cuenta'])]
class MiCuenta extends Component
{
    public const SECCIONES = ['perfil', 'seguridad', 'avisos'];

    public function render(): View
    {
        return view('livewire.taller.mi-cuenta');
    }
}
