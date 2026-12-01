<?php

namespace App\Livewire\Admin;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.admin', ['seccion' => 'internos'])]
class UsuariosInternos extends Component
{
    public function render(): View
    {
        return view('livewire.admin.usuarios-internos');
    }
}
