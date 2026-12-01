<?php

namespace App\Livewire\Taller;

use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Taller\ResumenDelTaller;
use App\Support\Navegacion\Menu;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * Inicio del workspace: el resumen del taller para la persona que entró.
 *
 * Carga diferida: la página responde de una vez con el skeleton y el
 * resumen (que es lo que consulta la base) llega en una segunda petición.
 */
#[Lazy]
#[Layout('components.layouts.taller', ['seccion' => 'inicio'])]
class Inicio extends Component
{
    /**
     * El skeleton: solo lo que se sabe sin consultar los datos del taller.
     */
    public function placeholder(): View
    {
        $usuario = $this->usuario();

        return view('livewire.taller.inicio-cargando', [
            ...$this->encabezado($usuario),
            'veCarga' => $usuario->canAny(ResumenDelTaller::PERMISOS_DE_CARGA),
            'veIngresos' => $usuario->can(ResumenDelTaller::PERMISO_DE_INGRESOS),
        ]);
    }

    public function render(ResumenDelTaller $resumenDelTaller): View
    {
        $this->authorize('inicio.ver');

        $usuario = $this->usuario();

        return view('livewire.taller.inicio', [
            ...$this->encabezado($usuario),
            'resumen' => $resumenDelTaller->para($this->taller(), $usuario),
        ]);
    }

    /**
     * Lo que comparten el skeleton y la pantalla cargada: la hora del taller
     * (para el saludo y la fecha), el nombre y a dónde llevan los enlaces.
     *
     * @return array{ahora: CarbonImmutable, nombre: string, enlaces: array<string, string>}
     */
    private function encabezado(Usuario $usuario): array
    {
        $menu = Menu::para('taller', $usuario);

        return [
            'ahora' => app(ResumenDelTaller::class)->ahora($this->taller()),
            'nombre' => $usuario->primerNombre(),
            // Solo los módulos que su rol puede abrir: un enlace que falta no se dibuja.
            'enlaces' => collect([...$menu['principal'], ...$menu['pie']])->pluck('url', 'id')->all(),
        ];
    }

    private function usuario(): Usuario
    {
        return Auth::user();
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller();
    }
}
