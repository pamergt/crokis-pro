<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

/**
 * Deja la base lista para la demostración a Visión Digital: roles, catálogos, el equipo interno de
 * Crokis y las sucursales de la empresa con sus datos. Solo fuera de producción.
 *
 *   php artisan crokis:demo-vision              agrega la demostración a la base actual (idempotente)
 *   php artisan crokis:demo-vision --fresh      antes vacía y recrea TODA la base (pide confirmación)
 */
class PrepararDemoVision extends Command implements Isolatable
{
    protected $signature = 'crokis:demo-vision {--fresh : Vacía y recrea toda la base antes de sembrar}';

    protected $description = 'Prepara la base con la demostración de Visión Digital (varias sucursales)';

    /** Lo que se siembra, en orden. */
    private const SEMILLAS = [
        'RolesYPermisosSeeder',
        'CatalogosSeeder',
        'DemoEquipoCrokisSeeder',
        'DemoVisionDigitalSeeder',
    ];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->components->error('La demostración no se prepara en producción.');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            if (! $this->confirm('Esto borra TODA la base «'.config('database.connections.pgsql.database').'» y la recrea. ¿Seguís?')) {
                return self::FAILURE;
            }

            $this->call('migrate:fresh', ['--force' => true]);
        } else {
            $this->call('migrate', ['--force' => true]);
        }

        foreach (self::SEMILLAS as $semilla) {
            $this->components->task($semilla, fn () => $this->callSilent('db:seed', ['--class' => "Database\\Seeders\\{$semilla}", '--force' => true]) === 0);
        }

        $this->newLine();
        $this->components->info('Lista. Cuentas en docs/demo-vision-digital.md (contraseña CrokisDemo2026).');

        return self::SUCCESS;
    }
}
