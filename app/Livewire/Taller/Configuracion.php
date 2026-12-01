<?php

namespace App\Livewire\Taller;

use App\Livewire\Taller\Configuracion\Perfil;
use App\Livewire\Taller\Configuracion\Plan;
use App\Livewire\Taller\Configuracion\Preferencias;
use App\Livewire\Taller\Configuracion\Usuarios;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Configuración del taller. La sección sale de la URL y cada una es un
 * componente aparte que vuelve a comprobar su permiso en cada petición;
 * acá se decide qué secciones ve la persona y se corta con 403 la que no.
 */
#[Layout('components.layouts.taller', [
    'seccion' => 'configuracion',
    'titulo' => 'Configuración del taller',
    'subtitulo' => 'Solo vos y los administradores pueden cambiar esto',
])]
class Configuracion extends Component
{
    public const SECCIONES = ['perfil', 'usuarios', 'plan', 'preferencias'];

    /** @var array<string, array{etiqueta: string, corta: string, icono: string, permiso: string, componente: class-string<Component>}> */
    private const DETALLE = [
        'perfil' => ['etiqueta' => 'Perfil del taller', 'corta' => 'Perfil del taller', 'icono' => 'taller', 'permiso' => 'configuracion.ver', 'componente' => Perfil::class],
        'usuarios' => ['etiqueta' => 'Usuarios y roles', 'corta' => 'Usuarios y roles', 'icono' => 'equipo', 'permiso' => 'usuarios.ver', 'componente' => Usuarios::class],
        'plan' => ['etiqueta' => 'Plan y facturación', 'corta' => 'Plan', 'icono' => 'tarjeta', 'permiso' => 'facturacion.ver', 'componente' => Plan::class],
        'preferencias' => ['etiqueta' => 'Preferencias', 'corta' => 'Preferencias', 'icono' => 'ajustes', 'permiso' => 'configuracion.ver', 'componente' => Preferencias::class],
    ];

    #[Locked]
    public string $seccion = 'perfil';

    public function mount(string $seccion = 'perfil'): void
    {
        abort_unless(in_array($seccion, self::SECCIONES, true), 404);

        $this->authorize(self::DETALLE[$seccion]['permiso']);

        $this->seccion = $seccion;
    }

    public function render(): View
    {
        return view('livewire.taller.configuracion', [
            'secciones' => array_filter(self::DETALLE, static fn (array $seccion): bool => Gate::allows($seccion['permiso'])),
            'componente' => self::DETALLE[$this->seccion]['componente'],
        ]);
    }
}
