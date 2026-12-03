<?php

namespace Database\Seeders;

use App\Enums\ClaveRol;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * El equipo interno de Crokis para una demostración con una base limpia (por ejemplo, la de
 * Visión Digital): un Super-admin y una persona de Soporte. Idempotente; no corre en producción.
 *
 *   php artisan db:seed --class='Database\Seeders\DemoEquipoCrokisSeeder'
 */
class DemoEquipoCrokisSeeder extends Seeder
{
    private const PASSWORD = 'CrokisDemo2026';

    /** @var list<array{0: string, 1: string, 2: ClaveRol}> nombre, correo y rol */
    private const EQUIPO = [
        ['Julio Mendoza', 'julio@crokis.com', ClaveRol::SuperAdmin],
        ['Carlos Batz', 'carlos@crokis.com', ClaveRol::Soporte],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoEquipoCrokisSeeder no se ejecuta en producción.');
        }

        foreach (self::EQUIPO as [$nombre, $correo, $rol]) {
            if (Usuario::query()->where('correo', $correo)->exists()) {
                continue;
            }

            (new Usuario(['nombre' => $nombre, 'correo' => $correo]))->forceFill([
                'tipo' => TipoUsuario::Interno,
                'estado' => EstadoUsuario::Activo,
                'password' => self::PASSWORD,
                'activado_at' => now(),
                'password_cambiada_at' => now(),
                'rol_interno_id' => Rol::porClave($rol)->getKey(),
            ])->save();
        }
    }
}
