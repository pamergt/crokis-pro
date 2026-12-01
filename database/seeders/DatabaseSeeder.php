<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Roles, permisos y catálogos van siempre: son parte del sistema.
     * Los datos de demostración solo en local.
     */
    public function run(): void
    {
        $this->call([
            RolesYPermisosSeeder::class,
            CatalogosSeeder::class,
        ]);

        if (app()->isLocal()) {
            $this->call(DemoSeeder::class);
        }
    }
}
