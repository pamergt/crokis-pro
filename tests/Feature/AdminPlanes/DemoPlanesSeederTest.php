<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\EstadoDeCupon;
use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use Database\Seeders\CatalogosSeeder;
use Database\Seeders\DemoPlanesSeeder;
use RuntimeException;

class DemoPlanesSeederTest extends PruebaDePlanes
{
    public function test_siembra_los_cinco_cupones_con_el_estado_del_diseno_y_es_idempotente(): void
    {
        $this->seed(CatalogosSeeder::class);

        $this->seed(DemoPlanesSeeder::class);
        $this->seed(DemoPlanesSeeder::class);

        $this->assertSame(5, Cupon::query()->count());

        $estados = Cupon::query()->get()->mapWithKeys(fn (Cupon $cupon): array => [$cupon->codigo => $cupon->estado()])->all();
        $this->assertSame(EstadoDeCupon::Activo, $estados['LANZAMIENTO50']);
        $this->assertSame(EstadoDeCupon::Activo, $estados['GREMIO2MESES']);
        $this->assertSame(EstadoDeCupon::Agotado, $estados['AMIGOTALLER']);
        $this->assertSame(EstadoDeCupon::Vencido, $estados['FERIAXELA']);
        $this->assertSame(EstadoDeCupon::Vencido, $estados['PRIMEROS10']);

        $this->assertTrue(Cupon::query()->where('codigo', 'GREMIO2MESES')->sole()->aplica_a_todos);
        $this->assertSame(['pro'], Cupon::query()->where('codigo', 'LANZAMIENTO50')->sole()->planes()->pluck('clave')->all());
        $this->assertSame(10_000, Cupon::query()->where('codigo', 'AMIGOTALLER')->sole()->valor);
    }

    public function test_completa_las_suscripciones_de_los_talleres_del_diseno_sin_duplicar_ni_pisar(): void
    {
        $this->seed(CatalogosSeeder::class);
        $pro = Plan::query()->where('clave', 'pro')->firstOrFail();
        $gratis = Plan::query()->where('clave', Plan::CLAVE_GRATIS)->firstOrFail();

        // Uniformes del Sur ya tiene una suscripción propia (de otra semilla); Bordados Xela, la de por defecto; Zacapa, ninguna.
        $uniformes = $this->tallerCon('Uniformes del Sur', $pro);
        $xela = $this->tallerCon('Bordados Xela', $gratis);
        $zacapa = Taller::factory()->create(['nombre' => 'Estampados Zacapa']);
        $ajeno = $this->tallerCon('Taller que el diseño no menciona', $gratis);

        $this->seed(DemoPlanesSeeder::class);
        $this->seed(DemoPlanesSeeder::class);

        $this->assertSame(EstadoSuscripcion::AlDia, $uniformes->suscripcionVigente()->firstOrFail()->estado);
        $this->assertSame(EstadoSuscripcion::Prueba, $xela->suscripcionVigente()->firstOrFail()->estado);
        $this->assertSame('prueba', $xela->suscripcionVigente()->firstOrFail()->ciclo);
        $this->assertSame(EstadoSuscripcion::Pendiente, $zacapa->suscripcionVigente()->firstOrFail()->estado);
        $this->assertTrue($zacapa->suscripcionVigente()->firstOrFail()->proximo_cobro_el->isPast());
        $this->assertSame(EstadoSuscripcion::AlDia, $ajeno->suscripcionVigente()->firstOrFail()->estado);

        // Una sola suscripción por taller: la semilla completa, no suma.
        $this->assertSame(4, Suscripcion::query()->count());
        $this->assertSame(1, Suscripcion::query()->where('taller_id', $xela->id)->count());
    }

    public function test_no_corre_en_produccion(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);

        (new DemoPlanesSeeder)->run();
    }
}
