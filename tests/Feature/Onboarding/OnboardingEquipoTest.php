<?php

namespace Tests\Feature\Onboarding;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Livewire\Taller\Onboarding\Equipo;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\InvitacionEnviada;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Asistente de alta → «Equipo»: invitaciones por correo y rol, con las
 * reglas del cupo de usuarios del plan.
 */
class OnboardingEquipoTest extends TestCase
{
    use PreparaAsistente;

    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->taller = $this->tallerHastaCapacidad();
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));
    }

    private function paso(): Testable
    {
        return Livewire::test(Equipo::class);
    }

    private function membresiaDe(string $correo): ?Membresia
    {
        $usuario = Usuario::query()->where('correo', $correo)->first();

        return $usuario === null ? null : $this->taller->membresias()->where('usuario_id', $usuario->getKey())->first();
    }

    public function test_agregar_arma_la_lista_sin_enviar_nada_todavia(): void
    {
        $this->paso()
            ->set('correo', '  Marta@Monobranding.gt ')
            ->set('rol', 'ventas')
            ->call('agregar')
            ->assertHasNoErrors()
            ->assertSet('invitaciones', [['correo' => 'marta@monobranding.gt', 'rol' => 'ventas']])
            ->assertSet('correo', '')
            ->assertSee('Invitaciones por enviar')
            ->assertSee('marta@monobranding.gt')
            ->assertSee('Ventas / Recepción');

        Notification::assertNothingSent();
        $this->assertNull($this->membresiaDe('marta@monobranding.gt'));
    }

    public function test_una_tanda_no_pasa_de_diez_invitaciones(): void
    {
        $paso = $this->paso();

        foreach (range(1, Equipo::MAXIMO_DE_INVITACIONES) as $numero) {
            $paso->set('correo', "persona{$numero}@monobranding.gt")->call('agregar')->assertHasNoErrors();
        }

        $paso->set('correo', 'una-mas@monobranding.gt')->call('agregar')->assertHasErrors('correo');

        $this->assertCount(Equipo::MAXIMO_DE_INVITACIONES, $paso->get('invitaciones'));
    }

    public function test_un_correo_sin_dominio_completo_no_se_agrega(): void
    {
        $this->paso()
            ->set('correo', 'marta@monobranding')
            ->call('agregar')
            ->assertHasErrors(['correo'])
            ->assertSee('Ese correo no parece válido. Revisalo, por ejemplo nombre@taller.com')
            ->assertSet('invitaciones', []);
    }

    public function test_no_se_agrega_dos_veces_el_mismo_correo(): void
    {
        $this->paso()
            ->set('correo', 'marta@monobranding.gt')->call('agregar')
            ->set('correo', 'MARTA@monobranding.gt')->call('agregar')
            ->assertHasErrors(['correo'])
            ->assertSee('Ese correo ya está en la lista.');
    }

    public function test_el_rol_es_uno_de_los_tres_y_nunca_el_de_dueno(): void
    {
        foreach (['dueno', 'super_admin', 'inventado'] as $rol) {
            $this->paso()->set('correo', 'marta@monobranding.gt')->set('rol', $rol)->call('agregar')->assertHasErrors(['rol']);
        }
    }

    public function test_quitar_saca_una_invitacion_de_la_lista(): void
    {
        $this->paso()
            ->set('correo', 'marta@monobranding.gt')->call('agregar')
            ->set('correo', 'luis@monobranding.gt')->call('agregar')
            ->call('quitar', 0)
            ->assertSet('invitaciones', [['correo' => 'luis@monobranding.gt', 'rol' => 'gerente']]);
    }

    public function test_continuar_envia_las_invitaciones_con_su_rol_y_sigue_a_verificacion(): void
    {
        $this->paso()
            ->set('correo', 'marta@monobranding.gt')->set('rol', 'gerente')->call('agregar')
            ->set('correo', 'luis@monobranding.gt')->set('rol', 'operario')->call('agregar')
            ->call('continuar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.onboarding', 'verificacion'));

        $marta = $this->membresiaDe('marta@monobranding.gt');
        $luis = $this->membresiaDe('luis@monobranding.gt');

        $this->assertSame(EstadoMembresia::Pendiente, $marta->estado);
        $this->assertSame(ClaveRol::Gerente->value, $marta->rol->clave);
        $this->assertSame(ClaveRol::Operario->value, $luis->rol->clave);
        $this->assertSame(2, RegistroAuditoria::query()->where('evento', 'usuario.invitado')->count());
        $this->assertSame('verificacion', $this->taller->refresh()->onboarding_paso);
        Notification::assertSentTimes(InvitacionEnviada::class, 2);
    }

    public function test_el_correo_escrito_que_no_se_llego_a_agregar_tambien_se_invita(): void
    {
        $this->paso()
            ->set('correo', 'marta@monobranding.gt')
            ->call('continuar')
            ->assertRedirect(route('taller.onboarding', 'verificacion'));

        $this->assertNotNull($this->membresiaDe('marta@monobranding.gt'));
    }

    public function test_un_correo_escrito_a_medias_frena_el_continuar(): void
    {
        $this->paso()
            ->set('correo', 'marta@')
            ->call('continuar')
            ->assertHasErrors(['correo'])
            ->assertNoRedirect();
    }

    public function test_el_cupo_del_plan_se_respeta_y_se_muestra_su_mensaje(): void
    {
        $this->contexto()->usarPlataforma();
        $plan = Plan::query()->create(['clave' => 'gratis', 'nombre' => 'Gratis', 'precio_mensual_centavos' => 0, 'precio_anual_centavos' => 0, 'limite_usuarios' => 2]);
        $this->taller->suscripcionVigente()->update(['plan_id' => $plan->getKey()]);
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        // El dueño ya cuenta: hay lugar para una persona más.
        $this->paso()
            ->set('correo', 'marta@monobranding.gt')->call('agregar')
            ->set('correo', 'luis@monobranding.gt')->call('agregar')
            ->call('continuar')
            ->assertNoRedirect()
            ->assertSee('Tu plan permite hasta 2 usuarios. Mejorá tu plan para invitar a más personas.')
            ->assertSet('invitaciones', [['correo' => 'luis@monobranding.gt', 'rol' => 'gerente']]);

        $this->assertNotNull($this->membresiaDe('marta@monobranding.gt'));
        $this->assertNull($this->membresiaDe('luis@monobranding.gt'));
    }

    public function test_quien_ya_es_del_taller_no_se_puede_invitar_otra_vez(): void
    {
        $gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);

        $this->paso()
            ->set('correo', $gerente->correo)->call('agregar')
            ->call('continuar')
            ->assertNoRedirect()
            ->assertSee('Esa persona ya es parte de tu taller.');
    }

    public function test_omitir_sigue_sin_enviar_lo_que_hubiera_en_la_lista(): void
    {
        $this->paso()
            ->set('correo', 'marta@monobranding.gt')->call('agregar')
            ->call('omitir')
            ->assertRedirect(route('taller.onboarding', 'verificacion'));

        $this->assertNull($this->membresiaDe('marta@monobranding.gt'));
        Notification::assertNothingSent();
    }

    public function test_guardar_y_salir_envia_la_lista_y_vuelve_al_workspace(): void
    {
        $this->paso()
            ->set('correo', 'marta@monobranding.gt')->call('agregar')
            ->dispatch('onboarding-guardar-y-salir')
            ->assertRedirect(route('taller.inicio'));

        $this->assertNotNull($this->membresiaDe('marta@monobranding.gt'));
    }

    public function test_sin_permiso_de_usuarios_no_se_agrega_ni_se_envia_nada(): void
    {
        $gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);
        $this->trabajarEn($this->taller, $gerente);

        $this->paso()->assertForbidden();
    }
}
