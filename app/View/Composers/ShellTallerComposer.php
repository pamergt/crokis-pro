<?php

namespace App\View\Composers;

use App\Services\Acceso\GestorSesiones;
use App\Services\Plataforma\Planes\MoraDelTaller;
use App\Services\Sucursales\SucursalesDeLaPersona;
use App\Support\Navegacion\Menu;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Datos del shell del workspace: quién es, en qué taller está, qué menú ve,
 * los contadores del menú y el aviso de pago vencido (solo para quien puede
 * ver la facturación; el resto solo se entera de que el taller quedó en solo lectura),
 * si hay que ofrecer «Todas las sucursales» y la paleta del color de marca del taller.
 */
final class ShellTallerComposer
{
    private const ESTADOS_ACTIVOS = ['recibido', 'aprobado', 'en_produccion', 'listo', 'listo_para_entregar'];

    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly GestorSesiones $sesiones,
        private readonly Request $request,
        private readonly MoraDelTaller $moras,
        private readonly SucursalesDeLaPersona $sucursales,
    ) {}

    public function compose(View $view): void
    {
        $usuario = Auth::user();
        $rol = $this->contexto->membresia()?->rol;
        $token = $this->sesiones->tokenDe($this->request);
        $impersonando = $token?->esImpersonacion() === true;
        $taller = $this->contexto->taller();
        $mora = $taller === null ? null : $this->moras->de($taller);
        $tieneVariosTalleres = ! $impersonando && $usuario->membresiasVigentes()->count() > 1;

        $view->with([
            'usuario' => $usuario,
            'taller' => $taller,
            // Sin color de marca no se emite nada: el workspace queda con el acento de Crokis.
            'estiloDeMarca' => $taller?->paletaDeMarca()?->css(),
            'rolCorto' => $rol?->nombreCorto(),
            'menu' => Menu::para('taller', $usuario),
            'insignias' => ['pedidos' => $this->pedidosActivos()],
            'tieneVariosTalleres' => $tieneVariosTalleres,
            // «Todas las sucursales»: solo se pregunta cuando hay varios talleres, para no sumar una consulta a quien tiene uno.
            'veSucursales' => $tieneVariosTalleres && $this->sucursales->disponiblePara($usuario, $this->request),
            'cobroVencido' => $mora !== null && $usuario->can('facturacion.ver') ? $mora : null,
            'soloLectura' => $mora?->soloLectura === true,
            'impersonador' => $impersonando ? $token->impersonador : null,
            'impersonacionTermina' => $impersonando ? $token->expira_at : null,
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
