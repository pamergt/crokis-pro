<?php

namespace App\Livewire\Taller\Pedidos;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Envoltorio de la pestaña Entregas a pantalla completa (sin las pestañas de
 * Pedidos): `/pedidos/entregas-solo`. Sirve para ver y probar la pantalla por
 * sí sola; la página de Pedidos monta el mismo componente en su pestaña.
 */
#[Layout('components.layouts.taller', ['seccion' => 'pedidos'])]
class EntregasSolo extends Component
{
    public function render(): View
    {
        return view('livewire.taller.pedidos.entregas-solo');
    }
}
