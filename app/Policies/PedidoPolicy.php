<?php

namespace App\Policies;

use App\Models\Seguridad\Usuario;

/**
 * Quién entra a Pedidos: quien ve todos los pedidos o quien ve los que tiene
 * asignados (Operario). Existe porque `can:` de una ruta solo comprueba un
 * permiso y acá sirven dos; cada acción vuelve a comprobar el suyo.
 */
class PedidoPolicy
{
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('pedidos.ver') || $usuario->tienePermiso('pedidos.ver_asignados');
    }
}
