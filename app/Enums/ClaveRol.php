<?php

namespace App\Enums;

/**
 * Roles que define el diseño. Sus permisos viven en la base de datos
 * (seguridad.rol_permiso) y se siembran desde config/permisos.php.
 */
enum ClaveRol: string
{
    case Dueno = 'dueno';
    case Gerente = 'gerente';
    case Ventas = 'ventas';
    case Operario = 'operario';
    case SuperAdmin = 'super_admin';
    case Soporte = 'soporte';

    public function ambito(): AmbitoRol
    {
        return match ($this) {
            self::SuperAdmin, self::Soporte => AmbitoRol::Interno,
            default => AmbitoRol::Taller,
        };
    }
}
