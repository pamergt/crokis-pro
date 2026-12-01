<?php

namespace App\Policies;

use App\Models\Seguridad\Usuario;

/**
 * Quién entra a Producción: quien ve la agenda de todo el taller o quien
 * avanza sus propias tareas (Operario). Existe porque `can:` de una ruta solo
 * comprueba un permiso y acá sirven dos; cada acción vuelve a comprobar el suyo.
 */
class ProgramacionPolicy
{
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('produccion.ver') || $usuario->tienePermiso('produccion.avanzar_tareas');
    }
}
