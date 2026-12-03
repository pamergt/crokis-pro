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

    // --- Técnicas y características de impresión ----------------------------------

    private const TECNICAS_TEXTILES = ['serigrafia', 'bordado', 'dtf', 'sublimacion', 'vinil', 'laser', 'dtg', 'confeccion'];

    private const TECNICAS_DE_IMPRESION = ['offset' => 'Litografía offset', 'digital' => 'Impresión digital', 'gran_formato' => 'Gran formato', 'acabados' => 'Corte, laminado y acabados'];

    public function test_siembra_las_tecnicas_de_impresion_activas_antes_de_otra(): void
    {
        $this->seed(CatalogosSeeder::class);

        $claves = DB::table('catalogo.tecnicas')->orderBy('orden')->pluck('clave')->all();

        $this->assertSame([...self::TECNICAS_TEXTILES, ...array_keys(self::TECNICAS_DE_IMPRESION), 'otra'], $claves);

        foreach (self::TECNICAS_DE_IMPRESION as $clave => $nombre) {
            $tecnica = DB::table('catalogo.tecnicas')->where('clave', $clave)->first();

            $this->assertSame($nombre, $tecnica->nombre);
            $this->assertTrue((bool) $tecnica->activa, "«{$clave}» tiene que sembrarse activa");
        }
    }

    public function test_volver_a_sembrar_las_tecnicas_no_duplica_ni_mueve_a_otra_del_final(): void
    {
        $this->seed(CatalogosSeeder::class);
        $antes = DB::table('catalogo.tecnicas')->orderBy('orden')->pluck('id', 'clave')->all();

        $this->seed(CatalogosSeeder::class);
        $this->seed(CatalogosSeeder::class);

        $this->assertSame(13, DB::table('catalogo.tecnicas')->count());
        $this->assertSame($antes, DB::table('catalogo.tecnicas')->orderBy('orden')->pluck('id', 'clave')->all(), 'las mismas filas, en el mismo orden');
        $this->assertSame('otra', DB::table('catalogo.tecnicas')->orderByDesc('orden')->value('clave'));
        $this->assertSame(13, DB::table('catalogo.tecnicas')->distinct()->count('orden'), 'cada técnica tiene su propio lugar');
    }

    public function test_sembrar_sobre_una_base_con_las_tecnicas_de_antes_agrega_las_nuevas_y_manda_a_otra_al_final(): void
    {
        // Así estaba el catálogo antes de las técnicas de impresión: «otra» ocupaba la posición 8.
        $this->seed(CatalogosSeeder::class);
        DB::table('catalogo.tecnicas')->whereIn('clave', array_keys(self::TECNICAS_DE_IMPRESION))->delete();
        DB::table('catalogo.tecnicas')->where('clave', 'otra')->update(['orden' => 8]);
        $serigrafia = DB::table('catalogo.tecnicas')->where('clave', 'serigrafia')->value('id');

        $this->seed(CatalogosSeeder::class);

        $this->assertSame(13, DB::table('catalogo.tecnicas')->count());
        $this->assertSame($serigrafia, DB::table('catalogo.tecnicas')->where('clave', 'serigrafia')->value('id'), 'las que ya estaban se actualizan, no se vuelven a crear');
        $this->assertSame([...self::TECNICAS_TEXTILES, ...array_keys(self::TECNICAS_DE_IMPRESION), 'otra'], DB::table('catalogo.tecnicas')->orderBy('orden')->pluck('clave')->all());
        $this->assertSame(12, (int) DB::table('catalogo.tecnicas')->where('clave', 'otra')->value('orden'));
    }

    public function test_siembra_las_caracteristicas_de_impresion_y_no_las_duplica(): void
    {
        $this->seed(CatalogosSeeder::class);
        $this->seed(CatalogosSeeder::class);

        $this->assertSame(17, DB::table('catalogo.caracteristicas')->count());
        $this->assertSame('Papel y gramaje', DB::table('catalogo.caracteristicas')->where('clave', 'papel')->value('etiqueta'));
        $this->assertSame('Impresión a una o dos caras', DB::table('catalogo.caracteristicas')->where('clave', 'caras')->value('etiqueta'));
        $this->assertSame(1, DB::table('catalogo.caracteristicas')->where('clave', 'medida')->count());
    }
}
