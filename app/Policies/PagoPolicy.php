<?php

namespace App\Policies;

use App\Models\Seguridad\Usuario;

/**
 * Quién entra a Finanzas: quien ve los cobros de todo el taller (Dueño y
 * Gerente) o quien ve solo los de sus pedidos (Ventas). Existe porque `can:`
 * de una ruta solo comprueba un permiso y acá sirven dos; registrar y anular
 * piden `finanzas.gestionar` y cada acción lo vuelve a comprobar.
 */
class PagoPolicy
{
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('finanzas.ver') || $usuario->tienePermiso('finanzas.ver_propias');
    }
}
