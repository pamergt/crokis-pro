<?php

namespace Tests\Feature\Sucursales;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Livewire\Taller\Sucursales;
use App\Models\Plataforma\Taller;
use App\Services\Acceso\ServicioIngreso;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Quién ve «Sucursales» (dos o más membresías activas en talleres sin pausar,
 * con cualquier rol), quién recibe 404, y cómo se cambia de sucursal desde ahí.
 */
class SucursalesAccesoTest extends PruebaDeSucursales
{
    private Taller $centro;

    private Taller $norte;

    protected function setUp(): void
    {
        parent::setUp();

        $this->centro = $this->sucursal('Visión Centro');
        $this->norte = $this->sucursal('Visión Norte');
    }

    /**
     * @return array<string, array{ClaveRol}>
     */
    public static function roles(): array
    {
        return [
            'Dueño' => [ClaveRol::Dueno],
            'Gerente' => [ClaveRol::Gerente],
            'Ventas' => [ClaveRol::Ventas],
            'Operario' => [ClaveRol::Operario],
        ];
    }

    #[DataProvider('roles')]
    public function test_cualquier_rol_con_dos_sucursales_entra_y_recibe_primero_el_skeleton(ClaveRol $rol): void
    {
        $persona = $this->persona([[$this->centro, $rol], [$this->norte, ClaveRol::Operario]]);

        $this->entrarComo($persona, $this->centro)
            ->get('/sucursales')
            ->assertOk()
            ->assertSee('Sucursales')
            ->assertSee('Cargando tus sucursales…')
            ->assertSeeLivewire(Sucursales::class)
            ->assertDontSee('Visión Norte');
    }

    public function test_con_una_sola_sucursal_la_ruta_responde_404(): void
    {
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno]]);

        $this->entrarComo($persona, $this->centro)->get('/sucursales')->assertNotFound();
        $this->entrarComo($this->duenoDe($this->norte), $this->norte)->get('/sucursales')->assertNotFound();
    }

    public function test_una_membresia_desactivada_o_pendiente_no_cuenta(): void
    {
        $persona = $this->persona([
            [$this->centro, ClaveRol::Dueno],
            [$this->norte, ClaveRol::Gerente, EstadoMembresia::Desactivado],
            [$this->sucursal('Visión Sur'), ClaveRol::Gerente, EstadoMembresia::Pendiente],
        ]);

        $this->entrarComo($persona, $this->centro)->get('/sucursales')->assertNotFound();
    }

    public function test_una_sucursal_pausada_no_cuenta_para_tener_varias(): void
    {
        $pausada = $this->sucursal('Visión Sur');
        $pausada->forceFill(['estado' => 'suspendido'])->save();
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$pausada, ClaveRol::Dueno]]);

        $this->entrarComo($persona, $this->centro)->get('/sucursales')->assertNotFound();

        // Con una tercera sin pausar sí hay grupo, y la pausada se ve (atenuada) entre ellas.
        $this->crearMiembro($this->norte, ClaveRol::Gerente, usuario: $persona);

        $this->entrarComo($persona, $this->centro)->get('/sucursales')->assertOk();
    }

    public function test_el_equipo_interno_recibe_404(): void
    {
        $this->entrarComo($this->crearInterno())->get('/sucursales')->assertNotFound();
    }

    public function test_una_visita_sin_sesion_va_al_ingreso(): void
    {
        $this->get('/sucursales')->assertRedirect(route('acceso.ingresar'));
    }

    public function test_el_componente_valida_el_acceso_por_su_cuenta_en_cada_peticion(): void
    {
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno]]);
        $this->trabajarEn($this->centro, $persona);

        Livewire::withoutLazyLoading()->test(Sucursales::class)->assertNotFound();
        Livewire::test(Sucursales::class)->assertNotFound();
    }

    public function test_el_enlace_del_menu_solo_aparece_con_varias_sucursales(): void
    {
        $varias = $this->persona([[$this->centro, ClaveRol::Gerente], [$this->norte, ClaveRol::Gerente]]);
        $una = $this->duenoDe($this->centro);

        $this->entrarComo($varias, $this->centro)->get('/')
            ->assertOk()
            ->assertSee('Todas las sucursales')
            ->assertSee('href="'.route('taller.sucursales').'"', false)
            ->assertSee('Cambiar de taller');

        $this->entrarComo($una, $this->centro)->get('/')
            ->assertOk()
            ->assertDontSee('Todas las sucursales')
            ->assertDontSee('Cambiar de taller');
    }

    public function test_con_varios_talleres_pero_solo_uno_sin_pausar_el_menu_no_ofrece_las_sucursales(): void
    {
        $pausada = $this->sucursal('Visión Sur');
        $pausada->forceFill(['estado' => 'suspendido'])->save();
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$pausada, ClaveRol::Dueno]]);

        $this->entrarComo($persona, $this->centro)->get('/')
            ->assertOk()
            ->assertDontSee('Todas las sucursales')
            ->assertSee('Cambiar de taller');
    }

    public function test_la_barra_superior_lleva_el_titulo_de_la_pantalla(): void
    {
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$this->norte, ClaveRol::Dueno]]);

        $this->entrarComo($persona, $this->centro)
            ->get('/sucursales')
            ->assertSee('<h1', false)
            ->assertSeeInOrder(['<h1', 'Sucursales', '</h1>', 'Todas tus sucursales en un solo lugar'], false);
    }

    // --- Cambiar de sucursal ------------------------------------------------------

    public function test_entrar_cambia_de_sucursal_por_el_flujo_de_elegi_tu_taller(): void
    {
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$this->norte, ClaveRol::Gerente]]);

        $this->entrarComo($persona, $this->centro)
            ->post(route('acceso.talleres'), ['taller' => $this->norte->uuid])
            ->assertRedirect(route('taller.inicio'));

        $this->assertSame($this->norte->id, session(ServicioIngreso::SESION_TALLER));
    }

    public function test_entrar_no_sirve_con_una_sucursal_ajena(): void
    {
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$this->norte, ClaveRol::Gerente]]);
        $ajena = $this->sucursal('Taller de otra persona');

        $this->entrarComo($persona, $this->centro)
            ->post(route('acceso.talleres'), ['taller' => $ajena->uuid])
            ->assertNotFound();

        $this->assertSame($this->centro->id, session(ServicioIngreso::SESION_TALLER));
    }

    public function test_cada_tarjeta_trae_su_formulario_de_entrar_salvo_la_actual_y_las_pausadas(): void
    {
        $pausada = $this->sucursal('Visión Sur');
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$this->norte, ClaveRol::Dueno], [$pausada, ClaveRol::Dueno]]);
        $pausada->forceFill(['estado' => 'suspendido'])->save();

        $pantalla = $this->pantalla($persona, $this->centro);

        $pantalla
            ->assertSeeHtml('action="'.route('acceso.talleres').'"')
            ->assertSeeHtml('name="taller" value="'.$this->norte->uuid.'"')
            ->assertDontSeeHtml('name="taller" value="'.$this->centro->uuid.'"')
            ->assertDontSeeHtml('name="taller" value="'.$pausada->uuid.'"')
            ->assertSee('Estás aquí')
            ->assertSee('Cuenta pausada')
            ->assertSeeHtml('href="'.route('taller.inicio').'"');
    }

    public function test_ver_reportes_entra_a_la_sucursal_y_abre_sus_reportes(): void
    {
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$this->norte, ClaveRol::Gerente]]);

        $this->llamar($persona, $this->centro, 'verReportes', [$this->norte->uuid])
            ->assertOk()
            ->assertJsonPath('components.0.effects.redirect', route('taller.reportes'));

        $this->assertSame($this->norte->id, session(ServicioIngreso::SESION_TALLER));

        // Y ya dentro de la otra sucursal, sus reportes abren con el rol que la persona tiene ahí.
        $this->entrarComo($persona, $this->norte)->get('/reportes')->assertOk()->assertSee('Cómo va tu producción');
    }

    public function test_ver_reportes_no_sirve_con_una_sucursal_ajena_pausada_o_sin_permiso(): void
    {
        $pausada = $this->sucursal('Visión Sur');
        $ventas = $this->sucursal('Visión Este');
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$this->norte, ClaveRol::Gerente], [$pausada, ClaveRol::Dueno], [$ventas, ClaveRol::Ventas]]);
        $pausada->forceFill(['estado' => 'suspendido'])->save();
        $ajena = $this->sucursal('Taller de otra persona');

        foreach ([[$ajena->uuid, 404], ['no-es-un-uuid', 404], [$pausada->uuid, 404], [$ventas->uuid, 403]] as [$uuid, $estado]) {
            $this->llamar($persona, $this->centro, 'verReportes', [$uuid])->assertStatus($estado);

            $this->assertSame($this->centro->id, session(ServicioIngreso::SESION_TALLER), 'La sucursal no debe cambiar.');
        }
    }

    public function test_el_boton_ver_reportes_solo_sale_donde_el_rol_puede_verlos(): void
    {
        $persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$this->norte, ClaveRol::Dueno], [$this->sucursal('Visión Este'), ClaveRol::Ventas]]);

        $this->pantalla($persona, $this->centro)
            ->assertSeeHtml("verReportes('{$this->norte->uuid}')")
            ->assertSeeHtml('href="'.route('taller.reportes').'"')
            ->assertSee('Ver reportes');

        $solo = $this->persona([[$this->centro, ClaveRol::Ventas], [$this->norte, ClaveRol::Ventas]]);

        $this->pantalla($solo, $this->centro)->assertDontSee('Ver reportes');
    }
}
