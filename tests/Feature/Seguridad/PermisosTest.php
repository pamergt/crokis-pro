<?php

namespace Tests\Feature\Seguridad;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Support\Navegacion\Menu;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PermisosTest extends TestCase
{
    /**
     * Matriz del diseño: qué puede y qué no puede cada rol.
     *
     * @return array<string, array{ClaveRol, list<string>, list<string>}>
     */
    public static function matriz(): array
    {
        return [
            'Dueño: todo' => [ClaveRol::Dueno, ['usuarios.gestionar', 'facturacion.ver', 'finanzas.ver', 'pedidos.gestionar', 'taller.editar'], []],
            'Gerente: sin facturación ni usuarios' => [ClaveRol::Gerente, ['pedidos.gestionar', 'produccion.programar', 'clientes.gestionar', 'inventario.gestionar', 'configuracion.ver'], ['facturacion.ver', 'usuarios.ver', 'usuarios.gestionar']],
            'Ventas: sin producción, inventario ni finanzas' => [ClaveRol::Ventas, ['pedidos.gestionar', 'clientes.gestionar', 'pedidos.ver_precios', 'finanzas.ver_propias'], ['produccion.ver', 'inventario.ver', 'finanzas.ver', 'configuracion.ver', 'usuarios.ver']],
            'Operario: solo sus tareas' => [ClaveRol::Operario, ['pedidos.ver_asignados', 'produccion.avanzar_tareas'], ['pedidos.ver', 'pedidos.ver_precios', 'clientes.ver', 'configuracion.ver', 'finanzas.ver_propias']],
        ];
    }

    /**
     * @param  list<string>  $puede
     * @param  list<string>  $noPuede
     */
    #[DataProvider('matriz')]
    public function test_cada_rol_de_taller_tiene_los_accesos_del_diseno(ClaveRol $rol, array $puede, array $noPuede): void
    {
        $taller = $this->crearTaller();
        $usuario = $rol === ClaveRol::Dueno ? $this->duenoDe($taller) : $this->crearMiembro($taller, $rol);

        $this->trabajarEn($taller, $usuario);

        foreach ($puede as $permiso) {
            $this->assertTrue($usuario->can($permiso), "{$rol->value} debería poder {$permiso}");
        }

        foreach ($noPuede as $permiso) {
            $this->assertFalse($usuario->can($permiso), "{$rol->value} no debería poder {$permiso}");
        }
    }

    public function test_los_roles_internos_siguen_el_diseno(): void
    {
        $admin = $this->crearInterno(ClaveRol::SuperAdmin);
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $this->assertTrue($admin->can('admin.internos.gestionar'));
        $this->assertTrue($admin->can('admin.planes.gestionar'));

        $this->assertTrue($soporte->can('admin.talleres.ver'));
        $this->assertTrue($soporte->can('admin.talleres.entrar_como'));
        $this->assertTrue($soporte->can('admin.soporte.atender'));
        $this->assertFalse($soporte->can('admin.talleres.gestionar'));
        $this->assertFalse($soporte->can('admin.planes.gestionar'));
        $this->assertFalse($soporte->can('admin.internos.ver'));
    }

    public function test_un_permiso_de_taller_no_vale_fuera_del_taller_donde_se_tiene(): void
    {
        $propio = $this->crearTaller();
        $ajeno = $this->crearTaller();
        $duenio = $this->duenoDe($propio);

        // Sin taller en el contexto no hay rol, y por lo tanto no hay permisos.
        $this->actingAs($duenio);
        $this->contexto()->limpiar();
        $this->assertFalse($duenio->can('usuarios.gestionar'));

        // Con la membresía de otra persona en el contexto, tampoco.
        $this->contexto()->usarTaller($ajeno, $ajeno->membresias()->with('rol')->firstOrFail());
        $this->assertFalse($duenio->can('usuarios.gestionar'));
    }

    public function test_un_permiso_interno_nunca_lo_tiene_una_persona_de_taller(): void
    {
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);

        $this->trabajarEn($taller, $duenio);

        $this->assertFalse($duenio->can('admin.talleres.ver'));
        $this->assertFalse($duenio->can('admin.internos.gestionar'));
    }

    public function test_una_cuenta_desactivada_pierde_todos_sus_permisos(): void
    {
        $admin = Usuario::factory()->interno()->desactivado()->create();

        $this->assertFalse($admin->can('admin.inicio.ver'));
    }

    public function test_quitar_un_permiso_al_rol_tiene_efecto_inmediato(): void
    {
        $soporte = $this->crearInterno(ClaveRol::Soporte);
        $rol = Rol::porClave(ClaveRol::Soporte);

        $this->assertTrue($soporte->can('admin.soporte.atender'));

        $rol->sincronizarPermisos(
            Permiso::query()->where('clave', 'admin.inicio.ver')->pluck('id')->all(),
        );

        $this->assertFalse($soporte->fresh()->can('admin.soporte.atender'));
    }

    public function test_las_rutas_validan_el_permiso_en_el_servidor(): void
    {
        $taller = $this->crearTaller();

        // Operario: entra a Inicio, pero Configuración responde 403 aunque escriba la URL.
        $this->entrarComo($this->crearMiembro($taller, ClaveRol::Operario));
        $this->get('/')->assertOk();
        $this->get('/configuracion')->assertForbidden();
        $this->get(route('taller.finanzas'))->assertForbidden();
        $this->get(route('taller.pedidos'))->assertOk();
    }

    public function test_los_dos_mundos_no_se_cruzan(): void
    {
        $taller = $this->crearTaller();

        $this->entrarComo($this->duenoDe($taller));
        $this->get('/admin')->assertNotFound();
        $this->get('/admin/usuarios-internos')->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->entrarComo($this->crearInterno());
        $this->get('/')->assertNotFound();
        $this->get('/configuracion')->assertNotFound();
        $this->get('/admin')->assertOk();
    }

    public function test_un_taller_suspendido_no_deja_trabajar_a_su_equipo(): void
    {
        $taller = $this->crearTaller(['estado' => 'suspendido']);

        $this->entrarComo($this->duenoDe($taller))->get('/')->assertForbidden();
    }

    public function test_al_desactivar_a_alguien_del_taller_su_siguiente_peticion_ya_no_entra(): void
    {
        $taller = $this->crearTaller();
        $ventas = $this->crearMiembro($taller, ClaveRol::Ventas);

        $this->entrarComo($ventas, $taller)->get('/')->assertOk();

        $taller->membresias()->where('usuario_id', $ventas->id)->update(['estado' => EstadoMembresia::Desactivado]);

        $this->get('/')->assertRedirect('/ingresar');
    }

    public function test_el_menu_solo_muestra_lo_que_el_rol_puede_ver(): void
    {
        $taller = $this->crearTaller();
        $ventas = $this->crearMiembro($taller, ClaveRol::Ventas);

        $this->trabajarEn($taller, $ventas);

        $menu = Menu::para('taller', $ventas);

        $this->assertSame(['inicio', 'pedidos', 'catalogo', 'clientes', 'finanzas'], array_column($menu['principal'], 'id'));
        $this->assertSame(['ayuda'], array_column($menu['pie'], 'id'));

        $operario = $this->crearMiembro($taller, ClaveRol::Operario);
        $this->trabajarEn($taller, $operario);

        $this->assertSame(['inicio', 'pedidos', 'produccion'], array_column(Menu::para('taller', $operario)['principal'], 'id'));

        $soporte = $this->crearInterno(ClaveRol::Soporte);
        $this->actingAs($soporte);

        $this->assertSame(['inicio', 'talleres', 'soporte'], array_column(Menu::para('admin', $soporte)['principal'], 'id'));
    }
}
