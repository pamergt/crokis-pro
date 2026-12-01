<?php

namespace Tests\Feature\Onboarding;

use App\Livewire\Taller\Onboarding;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use App\Services\Taller\Onboarding\EquipoDelAsistente;
use App\Services\Taller\Onboarding\MaquinasDelAsistente;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * El marco del asistente de alta: bienvenida, barra de pasos y el cierre con
 * su resumen.
 */
class OnboardingMarcoTest extends TestCase
{
    use PreparaAsistente;

    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taller = $this->tallerNuevo(['nombre' => 'Textiles Mixco']);
    }

    private function entrar(?Taller $taller = null): void
    {
        $taller ??= $this->taller;

        $this->trabajarEn($taller, $this->duenoDe($taller));
    }

    public function test_la_bienvenida_saluda_al_taller_y_ofrece_empezar_o_terminar_despues(): void
    {
        $this->entrar();

        Livewire::test(Onboarding::class)
            ->assertSee('¡Bienvenido a Crokis, Textiles Mixco!')
            ->assertSee('Los datos de tu taller')
            ->assertSee('Tu capacidad')
            ->assertSee('Empezar')
            ->assertSee('Terminar después');
    }

    public function test_empezar_lleva_a_datos_y_lo_recuerda(): void
    {
        $this->entrar();

        Livewire::test(Onboarding::class)->call('empezar')->assertRedirect(route('taller.onboarding', 'datos'));

        $this->assertSame('datos', $this->taller->refresh()->onboarding_paso);
    }

    public function test_terminar_despues_deja_el_alta_pendiente_pero_deja_entrar_al_workspace(): void
    {
        $this->entrar();

        Livewire::test(Onboarding::class)->call('terminarDespues')->assertRedirect(route('taller.inicio'));

        $this->assertTrue(AsistenteDeAlta::pendiente($this->taller->refresh()));
        $this->assertTrue(AsistenteDeAlta::estaPospuesto($this->taller));
        $this->entrarComo($this->duenoDe($this->taller), $this->taller)->get(route('taller.inicio'))->assertOk();
    }

    public function test_un_paso_al_que_todavia_no_puede_entrar_lo_lleva_al_primero_que_falta(): void
    {
        $this->entrar();

        Livewire::test(Onboarding::class, ['paso' => 'capacidad'])->assertRedirect(route('taller.onboarding', 'datos'));
        Livewire::test(Onboarding::class, ['paso' => 'listo'])->assertRedirect(route('taller.onboarding', 'datos'));
    }

    public function test_la_barra_de_pasos_marca_el_actual_los_hechos_y_solo_enlaza_los_que_se_pueden_abrir(): void
    {
        $this->conTecnicas($this->conDatos($this->taller));
        $this->entrar();

        Livewire::test(Onboarding::class, ['paso' => 'tecnicas'])
            ->assertSee('Paso 2 de 7')
            ->assertSee('Configuración inicial')
            ->assertSee('Guardar y salir')
            ->assertSeeHtml('aria-current="step"')
            ->assertSeeHtml('href="'.route('taller.onboarding', 'datos').'"')
            ->assertSeeHtml('href="'.route('taller.onboarding', 'capacidad').'"')
            ->assertDontSeeHtml('href="'.route('taller.onboarding', 'maquinas').'"')
            ->assertDontSeeHtml('href="'.route('taller.onboarding', 'listo').'"');
    }

    public function test_los_pasos_opcionales_se_marcan_como_tales(): void
    {
        $this->entrar();

        Livewire::test(Onboarding::class, ['paso' => 'datos'])->assertSee('opcional');
    }

    public function test_el_cierre_resume_lo_que_quedo_configurado_y_lo_que_falta(): void
    {
        Notification::fake();
        Storage::fake('local');

        $taller = $this->tallerHastaCapacidad();
        $this->entrar($taller);
        $this->tallerConMaquinaEInvitacion($taller);
        app(AsistenteDeAlta::class)->terminar($taller, $this->duenoDe($taller));

        Livewire::test(Onboarding::class, ['paso' => 'listo'])
            ->assertSee('¡Tu taller está listo!')
            ->assertSee('Datos del taller')
            ->assertSee('Textiles Mixco · zona 1')
            ->assertSee('Serigrafía, impresión en transfer y bordado')
            ->assertSee('1,500 piezas por semana')
            ->assertSee('1 máquina')
            ->assertSee('1 invitación enviada')
            ->assertSee('Cuando tengás un momento')
            ->assertSee('Te falta verificar tu taller para mostrar el distintivo.')
            ->assertDontSee('Todavía no agregaste tus máquinas.')
            ->assertDontSee('Todavía no sumaste a tu equipo.')
            ->assertSeeHtml('href="'.route('taller.onboarding', 'verificacion').'"')
            ->assertSeeHtml('href="'.route('taller.inicio').'"');
    }

    public function test_el_cierre_sin_nada_opcional_ofrece_hacerlo_despues_y_con_todo_no_muestra_pendientes(): void
    {
        Notification::fake();
        Storage::fake('local');

        $taller = $this->tallerHastaCapacidad();
        $this->entrar($taller);
        app(AsistenteDeAlta::class)->terminar($taller, $this->duenoDe($taller));

        Livewire::test(Onboarding::class, ['paso' => 'listo'])
            ->assertSee('Todavía no agregaste tus máquinas.')
            ->assertSee('Todavía no sumaste a tu equipo.')
            ->assertSee('Te falta verificar tu taller para mostrar el distintivo.');

        $this->tallerConMaquinaEInvitacion($taller);
        $taller->forceFill(['verificacion_documento_ruta' => 'x', 'verificacion_documento_nombre' => 'patente.pdf', 'verificacion_estado' => 'pendiente'])->save();

        Livewire::test(Onboarding::class, ['paso' => 'listo'])
            ->assertDontSee('Cuando tengás un momento')
            ->assertSee('Documento enviado · listo para revisión');
    }

    /**
     * Una máquina (por el servicio del asistente) y una invitación enviada.
     */
    private function tallerConMaquinaEInvitacion(Taller $taller): void
    {
        $duenio = $this->duenoDe($taller);

        app(MaquinasDelAsistente::class)->crear($taller, ['tipo' => 'Pulpo manual de serigrafía', 'otra' => '', 'cantidad' => 1, 'marca' => '', 'detalles' => ''], $duenio);
        app(EquipoDelAsistente::class)->enviar($taller, [['correo' => 'marta@monobranding.gt', 'rol' => 'ventas']], $duenio);

        $this->assertSame(1, Maquina::query()->count());
    }
}
