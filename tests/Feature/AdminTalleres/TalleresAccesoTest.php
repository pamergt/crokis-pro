<?php

namespace Tests\Feature\AdminTalleres;

use App\Enums\ClaveRol;
use App\Livewire\Admin\Talleres;
use App\Livewire\Admin\TalleresCrear;
use App\Livewire\Admin\TalleresDetalle;
use Livewire\Livewire;

/**
 * Quién entra a Talleres del panel y qué puede hacer: el Super-admin todo; el
 * Soporte ver y entrar como el taller, nada más; una cuenta de taller, nada.
 */
class TalleresAccesoTest extends PruebaDeTalleres
{
    public function test_un_visitante_va_al_ingreso_y_una_persona_de_taller_recibe_404(): void
    {
        $taller = $this->tallerDe('Mono Branding');

        foreach (['/admin/talleres', '/admin/talleres/capacidad', '/admin/talleres/crear', "/admin/talleres/{$taller->uuid}"] as $ruta) {
            $this->get($ruta)->assertRedirect('/ingresar');
        }

        $this->entrarComo($this->duenoDe($taller));

        foreach (['/admin/talleres', '/admin/talleres/capacidad', '/admin/talleres/crear', "/admin/talleres/{$taller->uuid}"] as $ruta) {
            $this->get($ruta)->assertNotFound();
        }
    }

    public function test_un_super_admin_entra_a_las_cuatro_pantallas(): void
    {
        $taller = $this->tallerDe('Mono Branding');

        $this->entrarComo($this->crearInterno());

        $this->get('/admin/talleres')->assertOk()->assertSee('Cargando los talleres');
        $this->get('/admin/talleres/capacidad')->assertOk();
        $this->get('/admin/talleres/crear')->assertOk()->assertSee('Crear taller y enviar enlace');
        $this->get("/admin/talleres/{$taller->uuid}")->assertOk()->assertSee('Mono Branding');
    }

    public function test_soporte_ve_la_lista_la_capacidad_y_el_detalle_pero_no_puede_crear(): void
    {
        $taller = $this->tallerDe('Mono Branding');

        $this->entrarComo($this->crearInterno(ClaveRol::Soporte));

        $this->get('/admin/talleres')->assertOk();
        $this->get('/admin/talleres/capacidad')->assertOk();
        $this->get("/admin/talleres/{$taller->uuid}")->assertOk();
        $this->get('/admin/talleres/crear')->assertForbidden();
    }

    public function test_una_vista_que_no_existe_o_un_uuid_mal_formado_dan_404(): void
    {
        $taller = $this->tallerDe('Mono Branding');

        $this->entrarComo($this->crearInterno());

        $this->get('/admin/talleres/historial')->assertNotFound();
        $this->get("/admin/talleres/{$taller->getKey()}")->assertNotFound();
        $this->get('/admin/talleres/'.fake()->uuid())->assertNotFound();
    }

    public function test_el_menu_apunta_a_las_rutas_del_modulo(): void
    {
        $this->entrarComo($this->crearInterno());

        $this->get('/admin')->assertOk()->assertSee(route('admin.talleres'), false);

        $this->assertSame('/admin/talleres', route('admin.talleres', [], false));
        $this->assertSame('/admin/talleres/capacidad', route('admin.talleres', 'capacidad', false));
        $this->assertSame('/admin/talleres/crear', route('admin.talleres.crear', [], false));
        // Así llega GestorImpersonacion::terminar() a la ficha del taller.
        $this->assertSame('/admin/talleres/9c2b1f40-0000-7000-8000-000000000001', route('admin.talleres.detalle', '9c2b1f40-0000-7000-8000-000000000001', false));
    }

    public function test_el_buscador_de_la_topbar_solo_esta_donde_busca(): void
    {
        $taller = $this->tallerDe('Mono Branding');

        $this->actingAs($this->crearInterno());

        $this->get('/admin/talleres')->assertOk()->assertSee('role="search"', false)->assertSee('placeholder="Buscar taller, NIT o correo"', false);
        $this->get('/admin/talleres/capacidad')->assertOk()->assertSee('role="search"', false);
        $this->get("/admin/talleres/{$taller->uuid}")->assertOk()->assertDontSee('role="search"', false);
        $this->get('/admin/talleres/crear')->assertOk()->assertDontSee('role="search"', false);
    }

    public function test_soporte_no_ve_ningun_boton_de_gestion(): void
    {
        $this->tallerDe('Mono Branding');
        $pendiente = $this->tallerPendiente('Textiles Mixco');
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $this->lista($soporte)->assertSee('Mono Branding')->assertDontSee('Crear taller');

        $this->detalle($soporte, $pendiente)
            ->assertSee('Entrar como este taller')
            ->assertDontSee('Suspender taller')
            ->assertDontSee('Reenviar enlace de activación')
            ->assertDontSee('Cambiar plan');
    }

    public function test_el_super_admin_ve_todos_los_botones(): void
    {
        $pendiente = $this->tallerPendiente('Textiles Mixco');

        $this->lista($this->crearInterno())->assertSee('Crear taller');

        $this->detalle($this->crearInterno(), $pendiente)
            ->assertSee('Entrar como este taller')
            ->assertSee('Suspender taller')
            ->assertSee('Reenviar enlace de activación')
            ->assertSee('Cambiar plan');
    }

    public function test_soporte_recibe_403_aunque_llame_a_las_acciones_de_gestion_a_mano(): void
    {
        $taller = $this->tallerPendiente('Textiles Mixco');
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $this->actingAs($soporte);

        foreach ([['abrirSuspension'], ['suspender'], ['reactivar'], ['abrirCambioDePlan'], ['cambiarPlan'], ['reenviarEnlace']] as [$accion]) {
            Livewire::test(TalleresDetalle::class, ['taller' => $taller])
                ->set('motivo', 'Intento sin permiso')
                ->call($accion)
                ->assertForbidden();
        }

        Livewire::test(TalleresCrear::class)->assertForbidden();

        $this->assertSame('pendiente', $taller->fresh()->estado->value);
    }

    public function test_quien_solo_puede_ver_no_puede_entrar_como_el_taller(): void
    {
        $this->darPermisosASoporte('admin.talleres.ver');
        $taller = $this->tallerDe('Mono Branding');
        $soloVe = $this->crearInterno(ClaveRol::Soporte);

        $this->detalle($soloVe, $taller)->assertOk()->assertDontSee('Entrar como este taller');

        $this->actingAs($soloVe);
        Livewire::test(TalleresDetalle::class, ['taller' => $taller])->call('abrirEntrada')->assertForbidden();
        Livewire::test(TalleresDetalle::class, ['taller' => $taller])->set('motivo', 'Ver el ticket 482')->call('entrarComo')->assertForbidden();
    }

    public function test_sin_el_permiso_de_ver_ningun_componente_responde(): void
    {
        $this->darPermisosASoporte('admin.inicio.ver');
        $taller = $this->tallerDe('Mono Branding');

        $this->actingAs($this->crearInterno(ClaveRol::Soporte));

        Livewire::withoutLazyLoading()->test(Talleres::class)->assertForbidden();
        Livewire::test(TalleresDetalle::class, ['taller' => $taller])->assertForbidden();
    }
}
