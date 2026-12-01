<?php

namespace Tests\Feature\Admin;

use App\Enums\ClaveRol;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShellAdminTest extends TestCase
{
    public function test_un_super_admin_ve_todos_los_modulos_del_panel(): void
    {
        $admin = $this->crearInterno();

        $respuesta = $this->entrarComo($admin)->get('/admin')->assertOk();

        foreach (['Inicio', 'Talleres', 'Soporte', 'Usuarios internos', 'Planes', 'Configuración'] as $etiqueta) {
            $respuesta->assertSee($etiqueta);
        }

        $respuesta
            ->assertSee(route('admin.internos'))
            ->assertSee(route('admin.modulo', 'planes'))
            // Barra inferior del móvil: etiquetas cortas.
            ->assertSee('Config')
            // Menú de usuario: quién es, con qué rol y la salida.
            ->assertSee($admin->nombre)
            ->assertSee($admin->correo)
            ->assertSee('Super-admin')
            ->assertSee('action="'.route('acceso.salir').'"', false)
            ->assertSee('Cerrar sesión');
    }

    public function test_soporte_solo_ve_en_el_menu_los_modulos_que_su_rol_permite(): void
    {
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $this->entrarComo($soporte)->get('/admin')
            ->assertOk()
            ->assertSee(route('admin.inicio'))
            ->assertSee(route('admin.modulo', 'talleres'))
            ->assertSee(route('admin.modulo', 'soporte'))
            ->assertDontSee(route('admin.internos'))
            ->assertDontSee(route('admin.modulo', 'planes'))
            ->assertDontSee(route('admin.modulo', 'configuracion'))
            ->assertDontSee('Usuarios internos')
            ->assertDontSee('Planes')
            ->assertDontSee('Configuración');

        // Ocultar el menú es comodidad: la ruta responde 403 igual.
        $this->get('/admin/modulo/planes')->assertForbidden();
        $this->get('/admin/usuarios-internos')->assertForbidden();
    }

    public function test_el_contador_de_soporte_cuenta_los_tickets_abiertos_y_en_progreso(): void
    {
        $taller = $this->crearTaller();

        foreach (['abierto', 'en_progreso', 'resuelto'] as $estado) {
            DB::table('soporte.tickets')->insert([
                'taller_id' => $taller->id,
                'asunto' => 'No puedo imprimir la orden',
                'estado' => $estado,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $insignia = '<span class="min-w-8 h-[19px] px-[6px] rounded-[99px] bg-coral text-white text-[11px] font-semibold flex items-center justify-center tabular-nums">2</span>';

        $this->entrarComo($this->crearInterno(ClaveRol::Soporte))->get('/admin')
            ->assertOk()
            ->assertSee($insignia, false);
    }

    public function test_sin_tickets_abiertos_no_hay_contador(): void
    {
        $this->entrarComo($this->crearInterno())->get('/admin')
            ->assertOk()
            ->assertDontSee('tabular-nums', false);
    }

    public function test_los_modulos_sin_pantalla_se_muestran_dentro_del_shell(): void
    {
        $this->entrarComo($this->crearInterno());

        $this->get('/admin/modulo/talleres')
            ->assertOk()
            ->assertSee('aria-current="page"', false)
            ->assertSee('La pantalla llega en la siguiente entrega.')
            ->assertSee('Volver a Inicio');

        $this->get('/admin/modulo/no-existe')->assertNotFound();
    }

    public function test_el_buscador_de_la_topbar_solo_aparece_en_las_pantallas_que_buscan(): void
    {
        $this->entrarComo($this->crearInterno());

        $this->get('/admin')->assertOk()->assertDontSee('role="search"', false);

        $this->get('/admin/usuarios-internos')
            ->assertOk()
            ->assertSee('role="search"', false)
            ->assertSee('placeholder="Buscar por nombre o correo"', false)
            ->assertSee('aria-label="Buscar usuario interno"', false)
            // En móvil la topbar usa el título corto.
            ->assertSee('Equipo');
    }

    public function test_una_persona_de_taller_no_ve_el_panel(): void
    {
        $this->entrarComo($this->duenoDe($this->crearTaller()))->get('/admin')->assertNotFound();
    }
}
