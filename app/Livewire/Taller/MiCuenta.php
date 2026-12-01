<?php

namespace App\Livewire\Taller;

use App\Livewire\Taller\MiCuenta\Avisos;
use App\Livewire\Taller\MiCuenta\Perfil;
use App\Livewire\Taller\MiCuenta\Seguridad;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «Mi cuenta»: lo que cada persona del taller cambia de su propia cuenta.
 * La sección sale de la URL y cada una es un componente aparte, que opera
 * siempre sobre la persona autenticada.
 */
#[Layout('components.layouts.taller', [
    'seccion' => 'cuenta',
    'titulo' => 'Mi cuenta',
    'subtitulo' => 'Tus datos, tu seguridad y cómo querés que te avisemos',
])]
class MiCuenta extends Component
{
    public const SECCIONES = ['perfil', 'seguridad', 'avisos'];

    /** @var array<string, array{etiqueta: string, icono: string, componente: class-string<Component>}> */
    private const PESTANAS = [
        'perfil' => ['etiqueta' => 'Perfil personal', 'icono' => 'persona', 'componente' => Perfil::class],
        'seguridad' => ['etiqueta' => 'Seguridad', 'icono' => 'escudo', 'componente' => Seguridad::class],
        'avisos' => ['etiqueta' => 'Notificaciones', 'icono' => 'campana', 'componente' => Avisos::class],
    ];

    #[Locked]
    public string $seccion = 'perfil';

    public function mount(string $seccion = 'perfil'): void
    {
        abort_unless(in_array($seccion, self::SECCIONES, true), 404);

        $this->seccion = $seccion;
    }

    public function render(): View
    {
        return view('livewire.taller.mi-cuenta', [
            'pestanas' => self::PESTANAS,
            'componente' => self::PESTANAS[$this->seccion]['componente'],
        ]);
    }
}
