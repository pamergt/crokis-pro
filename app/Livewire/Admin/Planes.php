<?php

namespace App\Livewire\Admin;

use App\Services\Plataforma\Planes\OfertaDePlanes;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Planes y suscripciones, en el panel de Crokis: la pestaña sale de la URL
 * (planes, cupones o suscripciones). Acá solo se arma la cabecera; el contenido
 * lo trae, con su skeleton, el componente de cada pestaña (carga diferida).
 *
 * Ver exige `admin.planes.ver`; lo que cambia algo lo pide cada pestaña con
 * `admin.planes.gestionar`.
 */
class Planes extends Component
{
    use AuthorizesRequests;

    public const PESTANAS = ['planes', 'cupones', 'suscripciones'];

    private const BUSCADORES = [
        'planes' => 'Buscar plan o taller',
        'cupones' => 'Buscar código de cupón',
        'suscripciones' => 'Buscar taller',
    ];

    #[Locked]
    public string $pestana = 'planes';

    public function mount(string $pestana = 'planes'): void
    {
        abort_unless(in_array($pestana, self::PESTANAS, true), 404);

        $this->authorize('admin.planes.ver');

        $this->pestana = $pestana;
    }

    public function boot(): void
    {
        $this->authorize('admin.planes.ver');
    }

    public function render(OfertaDePlanes $oferta): View
    {
        return view('livewire.admin.planes')->layout('components.layouts.admin', [
            'seccion' => 'planes',
            'titulo' => 'Planes y suscripciones',
            'subtitulo' => $oferta->soloGratis() ? 'Suscripciones del software · solo plan Gratis' : 'Suscripciones de Crokis Pro',
            'tituloCorto' => 'Planes',
            'buscador' => self::BUSCADORES[$this->pestana],
            'buscadorEtiqueta' => 'Buscar',
        ]);
    }
}
