<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\ClaveRol;
use App\Livewire\Admin\Planes\ListaDeCupones;
use App\Livewire\Admin\Planes\ListaDePlanes;
use App\Livewire\Admin\Planes\ListaDeSuscripciones;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Plan;

class PlanesAccesoTest extends PruebaDePlanes
{
    private const PESTANAS = ['/admin/planes', '/admin/planes/planes', '/admin/planes/cupones', '/admin/planes/suscripciones'];

    public function test_un_super_admin_entra_a_las_tres_pestanas(): void
    {
        $admin = $this->crearInterno();

        foreach (self::PESTANAS as $ruta) {
            $this->entrarComo($admin)->get($ruta)
                ->assertOk()
                ->assertSee('Planes y suscripciones')
                ->assertSee('Suscripciones de Crokis Pro');
        }

        $this->entrarComo($admin)->get('/admin/planes/cupones')->assertSee('Buscar código de cupón');
        $this->entrarComo($admin)->get('/admin/planes/suscripciones')->assertSee('Buscar taller');
        $this->entrarComo($admin)->get('/admin/planes')->assertSee('Buscar plan o taller')->assertSee('Cargando planes…');
    }

    public function test_el_menu_del_panel_lleva_a_planes(): void
    {
        $this->entrarComo($this->crearInterno())->get('/admin/planes')
            ->assertSee('href="'.route('admin.planes').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_soporte_recibe_403_en_cada_pestana(): void
    {
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        foreach (self::PESTANAS as $ruta) {
            $this->entrarComo($soporte)->get($ruta)->assertForbidden();
        }

        foreach ([ListaDePlanes::class, ListaDeCupones::class, ListaDeSuscripciones::class] as $componente) {
            $this->pantalla($componente, $soporte)->assertForbidden();
        }
    }

    public function test_una_pestana_que_no_existe_es_404_y_un_visitante_va_al_ingreso(): void
    {
        $this->entrarComo($this->crearInterno())->get('/admin/planes/facturas')->assertNotFound();

        $this->post('/salir');
        $this->get('/admin/planes')->assertRedirect('/ingresar');
    }

    public function test_una_persona_de_taller_recibe_404(): void
    {
        $this->entrarComo($this->duenoDe($this->crearTaller()))->get('/admin/planes')->assertNotFound();
    }

    public function test_quien_solo_puede_ver_no_puede_cambiar_nada(): void
    {
        $this->darPermisosASoporte('admin.inicio.ver', 'admin.planes.ver');
        $soloVe = $this->crearInterno(ClaveRol::Soporte);

        $pro = $this->pro();
        $taller = $this->tallerCon('Mono Branding', $pro);
        $cupon = $this->cupon('LANZAMIENTO50', plan: $pro);
        $suscripcion = $taller->suscripcionVigente()->firstOrFail();

        $this->entrarComo($soloVe)->get('/admin/planes')->assertOk();

        // Ve las pestañas, pero sin ningún botón que cambie algo.
        $this->pantalla(ListaDePlanes::class, $soloVe)->assertSee($pro->nombre)->assertDontSee('Crear plan')->assertDontSee('Editar plan');
        $this->pantalla(ListaDeCupones::class, $soloVe)->assertSee('LANZAMIENTO50')->assertDontSee('Crear cupón')->assertDontSee('Pausar');
        $this->pantalla(ListaDeSuscripciones::class, $soloVe)->assertSee('Mono Branding')->assertDontSee('Gestionar la suscripción');

        // Cada intento parte de una pantalla recién cargada: tras un 403 el componente no sigue.
        $this->pantalla(ListaDePlanes::class, $soloVe)->call('crear')->assertForbidden();
        $this->pantalla(ListaDePlanes::class, $soloVe)->call('editar', $pro->uuid)->assertForbidden();
        $this->pantalla(ListaDePlanes::class, $soloVe)->call('guardar')->assertForbidden();
        $this->pantalla(ListaDePlanes::class, $soloVe)->call('alternarVisibilidad', $this->multi()->uuid)->assertForbidden();
        $this->pantalla(ListaDePlanes::class, $soloVe)->call('eliminar')->assertForbidden();

        $this->pantalla(ListaDeCupones::class, $soloVe)->call('crear')->assertForbidden();
        $this->pantalla(ListaDeCupones::class, $soloVe)->call('ajustar', $cupon->uuid)->assertForbidden();
        $this->pantalla(ListaDeCupones::class, $soloVe)->call('pausar', $cupon->uuid)->assertForbidden();
        $this->pantalla(ListaDeCupones::class, $soloVe)->call('activar', $cupon->uuid)->assertForbidden();
        $this->pantalla(ListaDeCupones::class, $soloVe)->call('guardar')->assertForbidden();

        $this->pantalla(ListaDeSuscripciones::class, $soloVe)->call('gestionar', $suscripcion->uuid)->assertForbidden();
        $this->pantalla(ListaDeSuscripciones::class, $soloVe)->call('cambiarPlan')->assertForbidden();
        $this->pantalla(ListaDeSuscripciones::class, $soloVe)->call('marcarPagada')->assertForbidden();
        $this->pantalla(ListaDeSuscripciones::class, $soloVe)->call('cancelar')->assertForbidden();

        $this->assertTrue($this->multi()->refresh()->visible === false);
        $this->assertTrue($cupon->refresh()->activo);
        $this->assertSame($pro->getKey(), $suscripcion->refresh()->plan_id);
        $this->assertSame(0, Plan::query()->where('clave', 'like', 'crokis-pro-cadena%')->count());
        $this->assertSame(1, Cupon::query()->count());
    }

    public function test_los_uuid_que_no_son_uuid_son_404_y_nunca_se_aceptan_ids_numericos(): void
    {
        $pro = $this->pro();

        $this->pantalla(ListaDePlanes::class)->call('editar', (string) $pro->getKey())->assertNotFound();
        $this->pantalla(ListaDePlanes::class)->call('alternarVisibilidad', 'no-es-un-uuid')->assertNotFound();
        $this->pantalla(ListaDeCupones::class)->call('pausar', '1')->assertNotFound();
        $this->pantalla(ListaDeSuscripciones::class)->call('gestionar', '1')->assertNotFound();
    }
}
