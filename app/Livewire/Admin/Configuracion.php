<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Configuracion\Auditoria;
use App\Livewire\Admin\Configuracion\Correos;
use App\Livewire\Admin\Configuracion\Flags;
use App\Livewire\Admin\Configuracion\General;
use App\Livewire\Admin\Configuracion\Transportistas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Configuración global del panel. La sección sale de la URL y cada una es un
 * componente aparte que vuelve a comprobar su permiso en cada petición; acá se
 * decide qué secciones ve la persona y se corta con 403 la que no.
 */
class Configuracion extends Component
{
    public const SECCIONES = ['general', 'correos', 'transportistas', 'flags', 'auditoria'];

    /**
     * @var array<string, array{etiqueta: string, corta: string, icono: string, permiso: string, componente: class-string<Component>, buscador: string}>
     */
    private const DETALLE = [
        'general' => ['etiqueta' => 'General', 'corta' => 'General', 'icono' => 'empresa', 'permiso' => 'admin.configuracion.ver', 'componente' => General::class, 'buscador' => 'Buscar ajuste'],
        'correos' => ['etiqueta' => 'Correos del sistema', 'corta' => 'Correos', 'icono' => 'sobre', 'permiso' => 'admin.configuracion.ver', 'componente' => Correos::class, 'buscador' => 'Buscar ajuste'],
        'transportistas' => ['etiqueta' => 'Transportistas', 'corta' => 'Transportistas', 'icono' => 'camion', 'permiso' => 'admin.configuracion.ver', 'componente' => Transportistas::class, 'buscador' => 'Buscar transportista'],
        'flags' => ['etiqueta' => 'Feature flags', 'corta' => 'Feature flags', 'icono' => 'flag', 'permiso' => 'admin.configuracion.ver', 'componente' => Flags::class, 'buscador' => 'Buscar función o clave'],
        'auditoria' => ['etiqueta' => 'Auditoría', 'corta' => 'Auditoría', 'icono' => 'registro', 'permiso' => 'admin.auditoria.ver', 'componente' => Auditoria::class, 'buscador' => 'Buscar en el registro'],
    ];

    #[Locked]
    public string $seccion = 'general';

    public function mount(string $seccion = 'general'): void
    {
        abort_unless(in_array($seccion, self::SECCIONES, true), 404);

        $this->authorize('admin.configuracion.ver');
        $this->authorize(self::DETALLE[$seccion]['permiso']);

        $this->seccion = $seccion;
    }

    public function render(): View
    {
        $buscador = self::DETALLE[$this->seccion]['buscador'];

        return view('livewire.admin.configuracion', [
            'secciones' => array_filter(self::DETALLE, static fn (array $seccion): bool => Gate::allows($seccion['permiso'])),
            'componente' => self::DETALLE[$this->seccion]['componente'],
        ])->layout('components.layouts.admin', [
            'seccion' => 'configuracion',
            'subtitulo' => 'Ajustes internos de la plataforma',
            'buscador' => $buscador,
            'buscadorEtiqueta' => $buscador,
        ]);
    }
}
