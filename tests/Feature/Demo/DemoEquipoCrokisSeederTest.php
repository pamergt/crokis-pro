<?php

namespace Tests\Feature\Demo;

use App\Enums\ClaveRol;
use App\Models\Seguridad\Usuario;
use Database\Seeders\DemoEquipoCrokisSeeder;
use RuntimeException;
use Tests\TestCase;

class DemoEquipoCrokisSeederTest extends TestCase
{
    public function test_siembra_al_super_admin_y_a_soporte_una_sola_vez(): void
    {
        $this->seed(DemoEquipoCrokisSeeder::class);
        $this->seed(DemoEquipoCrokisSeeder::class);

        $julio = Usuario::query()->with('rolInterno')->where('correo', 'julio@crokis.com')->sole();
        $carlos = Usuario::query()->with('rolInterno')->where('correo', 'carlos@crokis.com')->sole();

        $this->assertTrue($julio->esInterno() && $julio->estaActivo());
        $this->assertSame(ClaveRol::SuperAdmin->value, $julio->rolInterno->clave);
        $this->assertSame(ClaveRol::Soporte->value, $carlos->rolInterno->clave);
        $this->assertSame(2, Usuario::query()->where('tipo', 'interno')->count());
    }

    public function test_no_corre_en_produccion(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);

        (new DemoEquipoCrokisSeeder)->run();
    }
}
