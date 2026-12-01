<?php

namespace App\View\Composers;

use App\Support\Navegacion\Menu;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Datos del shell del panel interno de Crokis.
 */
final class ShellAdminComposer
{
    public function compose(View $view): void
    {
        $usuario = Auth::user();

        $view->with([
            'usuario' => $usuario,
            'rolNombre' => $usuario->rolInterno?->nombre,
            'menu' => Menu::para('admin', $usuario),
            'insignias' => ['soporte' => $this->ticketsAbiertos()],
        ]);
    }

    private function ticketsAbiertos(): int
    {
        if (! Auth::user()->can('admin.soporte.ver')) {
            return 0;
        }

        return DB::table('soporte.tickets')->whereIn('estado', ['abierto', 'en_progreso'])->count();
    }
}
