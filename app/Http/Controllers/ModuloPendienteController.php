<?php

namespace App\Http\Controllers;

use App\Support\Navegacion\Menu;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Módulos del menú que todavía no tienen pantalla. Muestran el mismo shell
 * con un estado «en construcción», y ya validan el permiso del módulo.
 */
final class ModuloPendienteController extends Controller
{
    public function taller(string $modulo): View
    {
        return $this->mostrar('taller', $modulo);
    }

    public function admin(string $modulo): View
    {
        return $this->mostrar('admin', $modulo);
    }

    public function inicioAdmin(): View
    {
        return $this->mostrar('admin', 'inicio');
    }

    private function mostrar(string $shell, string $modulo): View
    {
        $item = Menu::item($shell, $modulo);

        abort_if($item === null, Response::HTTP_NOT_FOUND);
        abort_unless(Gate::any($item['permisos']), Response::HTTP_FORBIDDEN);

        return view('modulos.pendiente', [
            'shell' => $shell,
            'item' => $item,
            'urlInicio' => route("{$shell}.inicio"),
        ]);
    }
}
