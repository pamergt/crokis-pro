<?php

namespace App\View\Composers;

use App\Support\Navegacion\Menu;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Datos del shell del workspace: quién es, en qué taller está, qué menú ve
 * y los contadores del menú.
 */
final class ShellTallerComposer
{
    private const ESTADOS_ACTIVOS = ['recibido', 'aprobado', 'en_produccion', 'listo', 'listo_para_entregar'];

    public function __construct(private readonly ContextoTaller $contexto) {}

    public function compose(View $view): void
    {
        $usuario = Auth::user();
        $rol = $this->contexto->membresia()?->rol;

        $view->with([
            'usuario' => $usuario,
            'taller' => $this->contexto->taller(),
            'rolCorto' => $rol?->nombreCorto(),
            'menu' => Menu::para('taller', $usuario),
            'insignias' => ['pedidos' => $this->pedidosActivos()],
            'tieneVariosTalleres' => $usuario->membresiasVigentes()->count() > 1,
        ]);
    }

    private function pedidosActivos(): int
    {
        if (! Auth::user()->can('pedidos.ver')) {
            return 0;
        }

        return DB::table('ventas.pedidos')
            ->where('taller_id', $this->contexto->tallerId())
            ->whereIn('estado', self::ESTADOS_ACTIVOS)
            ->whereNull('entregado_at')
            ->whereNull('deleted_at')
            ->count();
    }
}
