<?php

namespace Tests\Feature\AdminTalleres;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Livewire\Admin\TalleresDetalle;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\Notificacion;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\InvitacionEnviada;
use App\Services\Acceso\GestorImpersonacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/**
 * Lo que el Super-admin hace sobre un taller desde su ficha: suspender y
 * reactivar, cambiar el plan, reenviar el enlace de activación y entrar como él.
 */
class TalleresGestionTest extends PruebaDeTalleres
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->plan('gratis');
        $this->plan('pro');
        $this->plan('multi');
    }

    // --- Suspender y reactivar ---------------------------------------------

    public function test_suspender_guarda_el_motivo_el_estado_previo_y_lo_registra(): void
    {
        $taller = $this->tallerDe('Rotulación Pérez');
        $admin = $this->crearInterno();

        $this->detalle($admin, $taller)
            ->call('abrirSuspension')
            ->assertSet('modal', 'suspender')
            ->assertSee('Suspender Rotulación Pérez')
            ->set('motivo', '  Falta de pago de tres meses ')
            ->call('suspender')
            ->assertHasNoErrors()
            ->assertSet('modal', null)
            ->assertSee('Taller suspendido: su equipo no puede entrar hasta que lo reactivés.')
            ->assertSee('Reactivar taller');

        $taller->refresh();
        $this->assertSame(EstadoTaller::Suspendido, $taller->estado);
        $this->assertSame(EstadoTaller::Activo, $taller->estado_previo);
        $this->assertSame('Falta de pago de tres meses', $taller->motivo_suspension);
        $this->assertTrue($taller->suspendido_at->equalTo(now()));

        $registro = RegistroAuditoria::query()->where('evento', 'taller.suspendido')->sole();
        $this->assertSame($taller->getKey(), $registro->taller_id);
        $this->assertSame($admin->getKey(), $registro->usuario_id);
        $this->assertSame('taller', $registro->categoria);
        $this->assertSame('Suspendió Rotulación Pérez', $registro->descripcion);
        $this->assertSame('Motivo: Falta de pago de tres meses', $registro->detalle);
    }

    public function test_el_equipo_de_un_taller_suspendido_no_puede_entrar(): void
    {
        $taller = $this->tallerDe('Rotulación Pérez');
        $dueno = $this->duenoDe($taller);

        $this->entrarComo($dueno)->get(route('taller.inicio'))->assertOk();

        $this->detalle($this->crearInterno(), $taller)->set('motivo', 'Falta de pago')->call('suspender');

        $this->entrarComo($dueno)->get(route('taller.inicio'))->assertForbidden()->assertSee('Tu cuenta está pausada');
    }

    public function test_el_motivo_de_la_suspension_es_obligatorio_y_tiene_largo(): void
    {
        $taller = $this->tallerDe('Rotulación Pérez');
        $detalle = $this->detalle($this->crearInterno(), $taller)->call('abrirSuspension');

        $detalle->call('suspender')->assertHasErrors('motivo');
        $detalle->set('motivo', 'ya')->call('suspender')->assertHasErrors('motivo')->assertSee('entre 5 y 255 caracteres');
        $detalle->set('motivo', str_repeat('a', 256))->call('suspender')->assertHasErrors('motivo');

        $this->assertSame(EstadoTaller::Activo, $taller->fresh()->estado);
        $this->assertSame(0, RegistroAuditoria::query()->count());
    }

    public function test_un_taller_suspendido_no_se_suspende_otra_vez(): void
    {
        $taller = $this->tallerDe('Rotulación Pérez');
        $detalle = $this->detalle($this->crearInterno(), $taller)->call('abrirSuspension');

        // Otra persona del equipo lo suspendió mientras tanto.
        $taller->forceFill(['estado' => EstadoTaller::Suspendido, 'estado_previo' => EstadoTaller::Activo])->save();

        $detalle->set('motivo', 'Falta de pago')->call('suspender')->assertHasErrors('estado')->assertSee('El taller ya está suspendido.');

        $this->assertSame(EstadoTaller::Activo, $taller->fresh()->estado_previo, 'El estado previo no se pisa con «suspendido».');
    }

    public function test_reactivar_devuelve_el_estado_previo_limpia_la_suspension_y_avisa_al_dueno(): void
    {
        $taller = $this->tallerDe('Rotulación Pérez', ['ultima_actividad_at' => now()->subDay()]);
        $dueno = $this->duenoDe($taller);
        $admin = $this->crearInterno();

        $detalle = $this->detalle($admin, $taller)->set('motivo', 'Falta de pago')->call('suspender');
        $detalle->call('reactivar')->assertHasNoErrors()->assertSee('Suspender taller')->assertDontSee('Reactivar taller');

        $taller->refresh();
        $this->assertSame(EstadoTaller::Activo, $taller->estado);
        $this->assertNull($taller->estado_previo);
        $this->assertNull($taller->suspendido_at);
        $this->assertNull($taller->motivo_suspension);

        $registro = RegistroAuditoria::query()->where('evento', 'taller.reactivado')->sole();
        $this->assertSame('Reactivó Rotulación Pérez', $registro->descripcion);
        $this->assertSame($admin->getKey(), $registro->usuario_id);

        $this->assertSame(1, Notificacion::query()->where('usuario_id', $dueno->getKey())->where('tipo', 'taller.reactivado')->count());
        $this->entrarComo($dueno)->get(route('taller.inicio'))->assertOk();
    }

    public function test_un_taller_que_estaba_pendiente_vuelve_pendiente(): void
    {
        $taller = $this->tallerPendiente('Textiles Mixco');

        $detalle = $this->detalle($this->crearInterno(), $taller)->set('motivo', 'Sin activar en 9 días')->call('suspender');
        $this->assertSame(EstadoTaller::Pendiente, $taller->fresh()->estado_previo);

        $detalle->call('reactivar');

        $this->assertSame(EstadoTaller::Pendiente, $taller->fresh()->estado);
    }

    public function test_si_el_dueno_activo_su_cuenta_mientras_estaba_suspendido_vuelve_activo(): void
    {
        $taller = $this->tallerPendiente('Textiles Mixco');
        $detalle = $this->detalle($this->crearInterno(), $taller)->set('motivo', 'Sin activar en 9 días')->call('suspender');

        $taller->membresias()->update(['estado' => EstadoMembresia::Activo]);
        $detalle->call('reactivar');

        $this->assertSame(EstadoTaller::Activo, $taller->fresh()->estado);
    }

    public function test_un_taller_que_no_esta_suspendido_no_se_reactiva(): void
    {
        $taller = $this->tallerDe('Rotulación Pérez');

        $this->detalle($this->crearInterno(), $taller)->call('reactivar')->assertSee('El taller no está suspendido.');

        $this->assertSame(0, RegistroAuditoria::query()->count());
    }

    // --- Cambiar plan ------------------------------------------------------

    public function test_el_modal_de_cambiar_plan_ofrece_todos_los_planes_hasta_los_ocultos_y_parte_del_actual(): void
    {
        $taller = $this->tallerDe('Mono Branding', [], 'pro', 'mensual');

        $this->detalle($this->crearInterno(), $taller)
            ->call('abrirCambioDePlan')
            ->assertSet('modal', 'plan')
            ->assertSet('plan', 'pro')
            ->assertSet('ciclo', 'mensual')
            ->assertSee('Cambiar plan de Mono Branding')
            ->assertSee('Plan gratis')
            ->assertSee('Crokis Pro · Multitaller (oculto al público)')
            ->assertSee('Mensual · Q 349 / mes')
            ->assertSee('Anual · Q 3,490 / año')
            ->assertSee('Prueba de 30 días · sin costo');
    }

    public function test_cambiar_de_plan_cierra_la_suscripcion_vigente_abre_la_nueva_y_lo_registra(): void
    {
        $taller = $this->tallerDe('Rotulación Pérez');
        $this->plan('pro');
        $admin = $this->crearInterno();
        $anterior = $taller->suscripcionVigente()->firstOrFail();

        $this->detalle($admin, $taller)
            ->call('abrirCambioDePlan')
            ->set('plan', 'pro')
            ->assertSet('ciclo', 'mensual')
            ->call('cambiarPlan')
            ->assertHasNoErrors()
            ->assertSet('modal', null)
            ->assertSee('Crokis Pro · Taller')
            ->assertSee('Q 349 / mes');

        $this->assertFalse($anterior->fresh()->vigente);
        $this->assertSame(2, Suscripcion::query()->where('taller_id', $taller->getKey())->count());

        $nueva = Suscripcion::query()->with('plan')->where('taller_id', $taller->getKey())->where('vigente', true)->sole();
        $this->assertSame('pro', $nueva->plan->clave);
        $this->assertSame('mensual', $nueva->ciclo);
        $this->assertSame(34_900, $nueva->monto_centavos);
        $this->assertSame(EstadoSuscripcion::AlDia, $nueva->estado);
        $this->assertSame('2026-09-09', $nueva->inicia_el->toDateString());

        $registro = RegistroAuditoria::query()->where('evento', 'taller.plan_cambiado')->sole();
        $this->assertSame('Cambió el plan de Rotulación Pérez a Crokis Pro · Taller', $registro->descripcion);
        $this->assertSame('plan', $registro->categoria);
        $this->assertSame($taller->getKey(), $registro->taller_id);
        $this->assertSame($admin->getKey(), $registro->usuario_id);
    }

    public function test_se_puede_pasar_a_una_prueba_de_30_dias_a_un_ciclo_anual_y_de_vuelta_al_gratis(): void
    {
        $taller = $this->tallerDe('Rotulación Pérez');
        $detalle = $this->detalle($this->crearInterno(), $taller);

        $detalle->call('abrirCambioDePlan')->set('plan', 'pro')->set('ciclo', 'prueba')->call('cambiarPlan');
        $prueba = $taller->suscripcionVigente()->firstOrFail();
        $this->assertSame('prueba', $prueba->ciclo);
        $this->assertSame(EstadoSuscripcion::Prueba, $prueba->estado);
        $this->assertSame('2026-10-09', $prueba->prueba_termina_el->toDateString());

        $detalle->call('abrirCambioDePlan')->set('ciclo', 'anual')->call('cambiarPlan');
        $anual = $taller->suscripcionVigente()->firstOrFail();
        $this->assertSame(349_000, $anual->monto_centavos);

        $detalle->call('abrirCambioDePlan')->set('plan', 'gratis')->assertSet('ciclo', 'sin_cobro')->call('cambiarPlan');
        $this->assertSame('sin_cobro', $taller->suscripcionVigente()->firstOrFail()->ciclo);

        $this->assertSame(1, Suscripcion::query()->where('taller_id', $taller->getKey())->where('vigente', true)->count());
        $this->assertSame(4, Suscripcion::query()->where('taller_id', $taller->getKey())->count());
    }

    public function test_un_plan_oculto_tambien_se_puede_asignar(): void
    {
        $taller = $this->tallerDe('Mono Branding');

        $this->detalle($this->crearInterno(), $taller)->call('abrirCambioDePlan')->set('plan', 'multi')->call('cambiarPlan')->assertHasNoErrors();

        $this->assertSame('multi', $taller->suscripcionVigente()->with('plan')->firstOrFail()->plan->clave);
    }

    public function test_el_mismo_plan_con_el_mismo_ciclo_no_se_cambia(): void
    {
        $taller = $this->tallerDe('Mono Branding', [], 'pro', 'mensual');

        $this->detalle($this->crearInterno(), $taller)->call('abrirCambioDePlan')->call('cambiarPlan')
            ->assertHasErrors('plan')->assertSee('El taller ya tiene ese plan con ese ciclo de cobro.');

        $this->assertSame(1, Suscripcion::query()->where('taller_id', $taller->getKey())->count());
        $this->assertSame(0, RegistroAuditoria::query()->count());
    }

    public function test_un_ciclo_que_no_es_del_plan_o_un_plan_inexistente_se_rechazan_sin_tocar_nada(): void
    {
        $taller = $this->tallerDe('Mono Branding', [], 'pro', 'mensual');
        $vigente = $taller->suscripcionVigente()->firstOrFail();

        $detalle = $this->detalle($this->crearInterno(), $taller)->call('abrirCambioDePlan');

        $detalle->set('plan', 'gratis')->set('ciclo', 'anual')->call('cambiarPlan')->assertHasErrors('ciclo');
        $detalle->set('plan', 'pro')->set('ciclo', 'sin_cobro')->call('cambiarPlan')->assertHasErrors('ciclo');
        $detalle->set('plan', 'inventado')->call('cambiarPlan')->assertHasErrors('plan');

        $this->assertTrue($vigente->fresh()->vigente);
        $this->assertSame(1, Suscripcion::query()->where('taller_id', $taller->getKey())->count());
    }

    public function test_un_taller_sin_suscripcion_vigente_recibe_el_plan_asignado(): void
    {
        $taller = $this->tallerDe('Mono Branding');
        $taller->suscripciones()->update(['vigente' => false]);

        $this->detalle($this->crearInterno(), $taller)->call('abrirCambioDePlan')->set('plan', 'pro')->call('cambiarPlan')->assertHasNoErrors();

        $this->assertSame('Cambió el plan de Mono Branding a Crokis Pro · Taller', RegistroAuditoria::query()->where('evento', 'taller.plan_cambiado')->sole()->descripcion);
    }

    // --- Reenviar el enlace -------------------------------------------------

    public function test_reenviar_manda_un_enlace_nuevo_invalida_el_anterior_y_lo_registra(): void
    {
        Notification::fake();
        $taller = $this->tallerPendiente('Textiles Mixco', 3);
        $dueno = $this->duenoDe($taller);
        $admin = $this->crearInterno();

        $this->detalle($admin, $taller)
            ->assertSee('Le enviamos el enlace hace 3 días.')
            ->assertSee('Reenviar enlace de activación')
            ->call('reenviarEnlace')
            ->assertHasNoErrors()
            ->assertSee('Enlace reenviado a '.$dueno->correo.'. Vence en 7 días.')
            ->assertSee('Enlace reenviado')
            ->assertDontSee('Reenviar enlace de activación');

        Notification::assertSentTo($dueno, InvitacionEnviada::class);

        $invitaciones = Invitacion::query()->where('taller_id', $taller->getKey())->orderBy('id')->get();
        $this->assertCount(2, $invitaciones);
        $this->assertNotNull($invitaciones[0]->revocada_at);
        $this->assertNull($invitaciones[1]->revocada_at);
        $this->assertSame(2, $invitaciones[1]->envios);

        $registro = RegistroAuditoria::query()->where('evento', 'taller.enlace_reenviado')->sole();
        $this->assertSame("Reenvió el enlace de activación a {$dueno->correo}", $registro->descripcion);
        $this->assertSame($admin->getKey(), $registro->usuario_id);
    }

    public function test_un_enlace_enviado_hace_un_momento_no_se_reenvia(): void
    {
        Notification::fake();
        $taller = $this->tallerPendiente('Textiles Mixco', 0);
        Invitacion::query()->where('taller_id', $taller->getKey())->update(['ultimo_envio_at' => now()]);

        $this->detalle($this->crearInterno(), $taller)->call('reenviarEnlace')->assertSee('Acabamos de enviarla. Esperá un minuto antes de reenviar.');

        Notification::assertNothingSent();
    }

    public function test_si_el_dueno_ya_activo_su_cuenta_no_hay_enlace_que_reenviar(): void
    {
        Notification::fake();
        $taller = $this->tallerDe('Mono Branding');

        $detalle = $this->detalle($this->crearInterno(), $taller)->assertDontSee('Reenviar enlace de activación');
        $detalle->call('reenviarEnlace')->assertSee('El dueño ya activó su cuenta: no hay enlace que reenviar.');

        Notification::assertNothingSent();
    }

    // --- Entrar como el taller ----------------------------------------------

    public function test_el_modal_de_entrar_explica_a_quien_se_entra_y_como_queda_registrado(): void
    {
        $taller = $this->tallerDe('Mono Branding');
        $admin = $this->crearInterno();

        $this->detalle($admin, $taller)
            ->call('abrirEntrada')
            ->assertSet('modal', 'entrar')
            ->assertSee('Entrar como Mono Branding')
            ->assertSee('Vas a ver su workspace tal como lo ve su equipo, para dar soporte.')
            ->assertSee('Esta acción queda registrada con tu nombre, la fecha y el taller. El dueño puede verla en el registro de su cuenta.')
            ->assertSee($this->duenoDe($taller)->nombre.' (Dueño / Admin)')
            ->assertSee($admin->nombre.' · Super-admin')
            ->assertSee('Motivo de la entrada')
            ->assertSee('Entrar y registrar');
    }

    public function test_el_enlace_con_entrar_abre_el_modal_si_la_persona_puede_entrar_como_el_taller(): void
    {
        $taller = $this->tallerDe('Mono Branding');
        $url = "/admin/talleres/{$taller->uuid}";

        foreach ([ClaveRol::SuperAdmin, ClaveRol::Soporte] as $rol) {
            $this->entrarComo($this->crearInterno($rol));

            $this->get("{$url}?entrar=1")->assertOk()->assertSee('Entrar como Mono Branding')->assertSee('Entrar y registrar');
            $this->get($url)->assertOk()->assertDontSee('Entrar y registrar');
        }
    }

    public function test_el_enlace_con_entrar_se_ignora_sin_el_permiso(): void
    {
        $this->darPermisosASoporte('admin.talleres.ver');
        $taller = $this->tallerDe('Mono Branding');

        $this->entrarComo($this->crearInterno(ClaveRol::Soporte))
            ->get("/admin/talleres/{$taller->uuid}?entrar=1")
            ->assertOk()
            ->assertSee('Mono Branding')
            ->assertDontSee('Entrar y registrar');
    }

    public function test_entrar_pide_un_motivo_y_no_llama_al_servicio_sin_el(): void
    {
        $this->espiarImpersonacion($llamadas);
        $detalle = $this->detalle($this->crearInterno(), $this->tallerDe('Mono Branding'))->call('abrirEntrada');

        $detalle->call('entrarComo')->assertHasErrors('motivo');
        $detalle->set('motivo', 'sí')->call('entrarComo')->assertHasErrors('motivo')->assertSee('entre 5 y 200 caracteres');
        $detalle->set('motivo', str_repeat('a', 201))->call('entrarComo')->assertHasErrors('motivo');

        $this->assertSame([], $llamadas);
    }

    public function test_entrar_llama_al_servicio_con_quien_entra_el_taller_y_el_motivo_y_redirige(): void
    {
        $this->espiarImpersonacion($llamadas, 'http://localhost/');
        $taller = $this->tallerDe('Mono Branding');

        foreach ([$this->crearInterno(), $this->crearInterno(ClaveRol::Soporte)] as $interno) {
            $llamadas = [];

            $this->detalle($interno, $taller)
                ->call('abrirEntrada')
                ->set('motivo', 'Ticket #482 sobre la bordadora')
                ->call('entrarComo')
                ->assertHasNoErrors()
                ->assertRedirect('http://localhost/');

            $this->assertCount(1, $llamadas);
            $this->assertTrue($llamadas[0]['interno']->is($interno));
            $this->assertTrue($llamadas[0]['taller']->is($taller));
            $this->assertSame('Ticket #482 sobre la bordadora', $llamadas[0]['motivo']);
            $this->assertInstanceOf(Request::class, $llamadas[0]['peticion']);
        }
    }

    public function test_si_el_servicio_no_deja_entrar_muestra_el_motivo_en_el_modal(): void
    {
        $this->app->instance(GestorImpersonacion::class, new class
        {
            public function iniciar(Usuario $interno, Taller $taller, string $motivo, Request $request): string
            {
                throw ValidationException::withMessages(['taller' => 'El taller está suspendido. Reactivalo antes de entrar.']);
            }
        });

        $this->detalle($this->crearInterno(), $this->tallerDe('Mono Branding'))
            ->call('abrirEntrada')
            ->set('motivo', 'Ticket #482')
            ->call('entrarComo')
            ->assertHasErrors('taller')
            ->assertNoRedirect()
            ->assertSee('El taller está suspendido. Reactivalo antes de entrar.');
    }

    public function test_el_modal_se_cierra_y_no_deja_restos(): void
    {
        $this->detalle($this->crearInterno(), $this->tallerDe('Mono Branding'))
            ->call('abrirEntrada')
            ->set('motivo', 'algo a medias')
            ->call('cerrarModal')
            ->assertSet('modal', null)
            ->assertSet('motivo', '')
            ->assertDontSee('Entrar y registrar');
    }

    public function test_las_acciones_solo_alcanzan_el_taller_de_la_ficha(): void
    {
        $uno = $this->tallerDe('Mono Branding');
        $otro = $this->tallerDe('Bordados Xela');

        $this->detalle($this->crearInterno(), $uno)->set('motivo', 'Falta de pago')->call('suspender');

        $this->assertSame(EstadoTaller::Suspendido, $uno->fresh()->estado);
        $this->assertSame(EstadoTaller::Activo, $otro->fresh()->estado);

    }

    public function test_el_taller_de_la_ficha_no_se_puede_cambiar_desde_el_navegador(): void
    {
        $uno = $this->tallerDe('Mono Branding');
        $otro = $this->tallerDe('Bordados Xela');

        $this->actingAs($this->crearInterno());

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(TalleresDetalle::class, ['taller' => $otro])->set('uuid', $uno->uuid);
    }

    /**
     * Cambia el servicio (una clase final) por un doble que anota con qué se lo llamó y devuelve `$url`.
     *
     * @param  list<array<string, mixed>>|null  $llamadas
     */
    private function espiarImpersonacion(?array &$llamadas, string $url = '/'): void
    {
        $llamadas = [];

        $this->app->instance(GestorImpersonacion::class, new class($llamadas, $url)
        {
            /**
             * @param  list<array<string, mixed>>  $llamadas
             */
            public function __construct(private array &$llamadas, private readonly string $url) {}

            public function iniciar(Usuario $interno, Taller $taller, string $motivo, Request $request): string
            {
                $this->llamadas[] = ['interno' => $interno, 'taller' => $taller, 'motivo' => $motivo, 'peticion' => $request];

                return $this->url;
            }
        });
    }
}
