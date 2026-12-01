<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Configuracion\Perfil;
use App\Livewire\Taller\Configuracion\Plan;
use App\Livewire\Taller\Configuracion\Preferencias;
use App\Livewire\Taller\Configuracion\Usuarios;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Quién entra a cada sección de Configuración del taller.
 */
class ConfiguracionAccesoTest extends TestCase
{
    public function test_un_visitante_va_al_ingreso(): void
    {
        $this->get('/configuracion')->assertRedirect('/ingresar');
    }

    public function test_el_dueno_ve_las_cuatro_secciones(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Taller Los Cipreses']);
        $this->entrarComo($this->duenoDe($taller));

        $this->get('/configuracion')
            ->assertOk()
            ->assertSee('Identidad del taller')
            ->assertSee('Taller Los Cipreses')
            ->assertSee('Usuarios y roles')
            ->assertSee('Plan y facturación')
            ->assertSee('Preferencias');

        $this->get('/configuracion/usuarios')->assertOk()->assertSee('Usuarios del taller');
        $this->get('/configuracion/plan')->assertOk()->assertSee('Historial de facturas');
        $this->get('/configuracion/preferencias')->assertOk()->assertSee('Plantillas de mensajes');
    }

    public function test_el_gerente_ve_perfil_y_preferencias_pero_no_usuarios_ni_plan(): void
    {
        $taller = $this->crearTaller();
        $this->entrarComo($this->crearMiembro($taller, ClaveRol::Gerente));

        $this->get('/configuracion')
            ->assertOk()
            ->assertSee('Identidad del taller')
            ->assertSee('Preferencias')
            ->assertDontSee('Usuarios y roles')
            ->assertDontSee('Plan y facturación');

        $this->get('/configuracion/preferencias')->assertOk();
        $this->get('/configuracion/usuarios')->assertForbidden();
        $this->get('/configuracion/plan')->assertForbidden();
    }

    public function test_ventas_y_operario_no_entran_a_la_configuracion(): void
    {
        $taller = $this->crearTaller();

        foreach ([ClaveRol::Ventas, ClaveRol::Operario] as $rol) {
            $this->entrarComo($this->crearMiembro($taller, $rol));

            foreach (['/configuracion', '/configuracion/usuarios', '/configuracion/plan', '/configuracion/preferencias'] as $ruta) {
                $this->get($ruta)->assertForbidden();
            }
        }
    }

    public function test_una_seccion_que_no_existe_da_404(): void
    {
        $this->entrarComo($this->duenoDe($this->crearTaller()));

        $this->get('/configuracion/secretos')->assertNotFound();
    }

    public function test_cada_seccion_vuelve_a_comprobar_su_permiso_aunque_se_la_cargue_suelta(): void
    {
        $taller = $this->crearTaller()->refresh();

        $this->trabajarEn($taller, $this->crearMiembro($taller, ClaveRol::Gerente));
        Livewire::test(Perfil::class)->assertOk();
        Livewire::test(Preferencias::class)->assertOk();
        Livewire::test(Usuarios::class)->assertForbidden();
        Livewire::test(Plan::class)->assertForbidden();

        $this->trabajarEn($taller, $this->crearMiembro($taller, ClaveRol::Ventas));

        foreach ([Perfil::class, Preferencias::class, Usuarios::class, Plan::class] as $seccion) {
            Livewire::test($seccion)->assertForbidden();
        }
    }
}
