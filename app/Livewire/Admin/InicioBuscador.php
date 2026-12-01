<?php

namespace App\Livewire\Admin;

use App\Services\Plataforma\Dashboard\BuscadorDeTalleres;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Component;

/**
 * Resultados del buscador de la barra superior en el dashboard del panel.
 *
 * El campo vive en el shell y avisa con `shell-buscar`; este componente
 * recibe el texto y dibuja los talleres que coinciden. Es aparte de Inicio
 * para que escribir no vuelva a calcular todo el dashboard.
 */
class InicioBuscador extends Component
{
    use AuthorizesRequests;

    private const PERMISO_VER_TALLERES = 'admin.talleres.ver';

    public string $texto = '';

    public function boot(): void
    {
        $this->authorize('admin.inicio.ver');
    }

    public function render(BuscadorDeTalleres $buscador): View
    {
        $puedeVerTalleres = Auth::user()->can(self::PERMISO_VER_TALLERES);
        $busca = $puedeVerTalleres && mb_strlen(trim($this->texto)) >= BuscadorDeTalleres::LARGO_MINIMO;

        return view('livewire.admin.inicio-buscador', [
            'busca' => $busca,
            'resultados' => $busca ? $buscador->buscar($this->texto, CarbonImmutable::now()) : [],
            // El detalle de cada taller es de su módulo: si no existe todavía, la fila no lleva a ningún lado.
            'conDetalle' => Route::has('admin.talleres.detalle'),
        ]);
    }
}
