<?php

namespace Database\Seeders;

use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Vuelca config/permisos.php a la base. Se puede correr las veces que haga
 * falta: actualiza lo que cambió y retira los permisos que ya no existen.
 */
class RolesYPermisosSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $porAmbito = $this->sembrarPermisos();
            $this->sembrarRoles($porAmbito);
        });
    }

    /**
     * @return array<string, array<string, int>> ámbito → clave → id
     */
    private function sembrarPermisos(): array
    {
        $porAmbito = [];
        $vigentes = [];

        foreach (config('permisos.permisos') as $ambito => $permisos) {
            foreach ($permisos as $clave => $nombre) {
                $permiso = Permiso::query()->updateOrCreate(
                    ['clave' => $clave],
                    ['nombre' => $nombre, 'modulo' => self::moduloDe($clave), 'ambito' => $ambito],
                );

                $porAmbito[$ambito][$clave] = $permiso->getKey();
                $vigentes[] = $permiso->getKey();
            }
        }

        Permiso::query()->whereKeyNot($vigentes)->delete();

        return $porAmbito;
    }

    /**
     * @param  array<string, array<string, int>>  $porAmbito
     */
    private function sembrarRoles(array $porAmbito): void
    {
        $orden = 0;

        foreach (config('permisos.roles') as $clave => $definicion) {
            $rol = Rol::query()->updateOrCreate(
                ['clave' => $clave],
                [
                    'nombre' => $definicion['nombre'],
                    'ambito' => $definicion['ambito'],
                    'descripcion' => $definicion['descripcion'],
                    'limite' => $definicion['limite'],
                    'orden' => $orden++,
                ],
            );

            $disponibles = $porAmbito[$definicion['ambito']];

            $ids = $definicion['permisos'] === ['*']
                ? array_values($disponibles)
                : array_map(static fn (string $permiso): int => $disponibles[$permiso], $definicion['permisos']);

            $rol->sincronizarPermisos($ids);
        }
    }

    /**
     * `pedidos.ver` → `pedidos`; `admin.talleres.ver` → `admin.talleres`.
     */
    private static function moduloDe(string $clave): string
    {
        return substr($clave, 0, (int) strrpos($clave, '.'));
    }
}
