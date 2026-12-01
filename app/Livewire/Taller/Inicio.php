<?php

namespace App\Livewire\Taller;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.taller', ['seccion' => 'inicio'])]
class Inicio extends Component
{
    public function render(): View
    {
        return view('livewire.taller.inicio');
    }
}
