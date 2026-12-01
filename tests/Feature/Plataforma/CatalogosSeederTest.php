<?php

namespace Tests\Feature\Plataforma;

use App\Models\Plataforma\Plan;
use Database\Seeders\CatalogosSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * El sembrado de catálogos corre en cada despliegue: lo que el equipo de
 * Crokis edita desde el panel no se puede pisar.
 */
class CatalogosSeederTest extends TestCase
{
    public function test_volver_a_sembrar_no_pisa_lo_que_el_equipo_edito_en_el_panel(): void
    {
        $this->seed(CatalogosSeeder::class);

        Plan::query()->where('clave', 'pro')->update(['precio_mensual_centavos' => 29_900, 'visible' => false]);
        DB::table('comunicacion.plantillas_correo')->where('clave', 'stock')->update(['asunto' => 'Poco stock', 'activo' => false]);
        DB::table('plataforma.feature_flags')->where('clave', 'reportes.v2')->update(['encendido' => false]);
        DB::table('plataforma.transportistas')->where('clave', 'cargo')->update(['nombre' => 'Cargo Expreso GT', 'activo' => false]);
        DB::table('plataforma.ajustes')->where('clave', 'telefono_soporte')->update(['valor' => json_encode('2222 3333')]);

        $this->seed(CatalogosSeeder::class);

        $pro = Plan::query()->where('clave', 'pro')->sole();
        $this->assertSame(29_900, $pro->precio_mensual_centavos);
        $this->assertFalse($pro->visible);

        $plantilla = DB::table('comunicacion.plantillas_correo')->where('clave', 'stock')->first();
        $this->assertSame('Poco stock', $plantilla->asunto);
        $this->assertFalse((bool) $plantilla->activo);

        $this->assertFalse((bool) DB::table('plataforma.feature_flags')->where('clave', 'reportes.v2')->value('encendido'));

        $transportista = DB::table('plataforma.transportistas')->where('clave', 'cargo')->first();
        $this->assertSame('Cargo Expreso GT', $transportista->nombre);
        $this->assertFalse((bool) $transportista->activo);

        $this->assertSame('2222 3333', json_decode((string) DB::table('plataforma.ajustes')->where('clave', 'telefono_soporte')->value('valor')));
    }

    public function test_siembra_lo_que_falta_y_no_duplica(): void
    {
        $this->seed(CatalogosSeeder::class);
        DB::table('plataforma.feature_flags')->where('clave', 'avisos.whatsapp')->delete();

        $this->seed(CatalogosSeeder::class);
        $this->seed(CatalogosSeeder::class);

        $this->assertSame(1, DB::table('plataforma.feature_flags')->where('clave', 'avisos.whatsapp')->count());
        $this->assertSame(3, Plan::query()->count());
        $this->assertSame(6, DB::table('plataforma.transportistas')->count());
    }
}
