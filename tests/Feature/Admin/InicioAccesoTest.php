<?php

namespace Tests\Feature\Admin;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Livewire\Admin\Inicio;
use App\Livewire\Admin\InicioBuscador;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Invitacion;
use App\Notifications\Acceso\InvitacionEnviada;
use App\Services\Plataforma\Dashboard\ConsultaDeInicio;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

class InicioAccesoTest extends PruebaDeInicio
{
    // --- Quién entra --------------------------------------------------------

    public function test_un_super_admin_y_soporte_entran_y_ven_el_dashboard(): void
    {
        $this->taller('Mono Branding');

        foreach ([ClaveRol::SuperAdmin, ClaveRol::Soporte] as $rol) {
            $interno = $this->crearInterno($rol);

            // La página responde de una vez con el skeleton…
            $this->entrarComo($interno)->get('/admin')
                ->assertOk()
                ->assertSee('Panel interno de Crokis')
                ->assertSee('Cargando el panel')
                ->assertDontSee('Talleres totales');

            // …y los números llegan después.
            $this->pantalla($interno)
                ->assertOk()
                ->assertSee('Talleres totales')
                ->assertSee('1 taller · 0 usuarios · 0 tickets abiertos');
        }
    }

    public function test_una_persona_de_taller_recibe_404_y_un_visitante_va_al_ingreso(): void
    {
        $this->get('/admin')->assertRedirect('/ingresar');

        $this->entrarComo($this->duenoDe($this->crearTaller()))->get('/admin')->assertNotFound();
    }

    public function test_sin_el_permiso_de_ver_el_panel_no_hay_dashboard(): void
    {
        $this->darPermisosASoporte('admin.soporte.ver');
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $this->entrarComo($soporte)->get('/admin')->assertForbidden();

        $this->actingAs($soporte);
        Livewire::withoutLazyLoading()->test(Inicio::class)->assertForbidden();
        Livewire::test(InicioBuscador::class)->assertForbidden();
    }

    // --- Enlaces y acciones según el permiso -----------------------------------

    public function test_el_super_admin_ve_los_enlaces_y_las_acciones(): void
    {
        $taller = $this->pendiente('Textiles Mixco', ['created_at' => '-3 days']);
        $this->invitar($taller, $this->duenoPendiente($taller), '-3 days');

        $this->pantalla($this->crearInterno())
            ->assertSee('href="'.route('admin.talleres.crear').'"', false)
            ->assertSee('Crear taller')
            ->assertSee('href="'.route('admin.talleres').'"', false)
            ->assertSee('href="'.route('admin.soporte').'"', false)
            ->assertSee('Reenviar')
            ->assertSee('href="'.route('admin.configuracion').'"', false)
            ->assertSee('Ver todo el registro');
    }

    public function test_soporte_ve_sus_enlaces_y_ninguna_accion_de_gestion(): void
    {
        $taller = $this->pendiente('Textiles Mixco', ['created_at' => '-3 days']);
        $this->invitar($taller, $this->duenoPendiente($taller), '-3 days');

        $this->pantalla($this->crearInterno(ClaveRol::Soporte))
            ->assertSee('href="'.route('admin.talleres').'"', false)
            ->assertSee('href="'.route('admin.soporte').'"', false)
            ->assertSee('Textiles Mixco')
            ->assertDontSee('Crear taller')
            ->assertDontSee('Reenviar')
            ->assertDontSee('Ver todo el registro');
    }

    public function test_quien_solo_ve_el_panel_no_recibe_enlaces_a_otros_modulos(): void
    {
        $this->darPermisosASoporte('admin.inicio.ver');
        $this->taller('Mono Branding');

        $this->pantalla($this->crearInterno(ClaveRol::Soporte))
            ->assertSee('Tickets abiertos')
            ->assertDontSee('href="'.route('admin.talleres').'"', false)
            ->assertDontSee('href="'.route('admin.soporte').'"', false);
    }

    public function test_reenviar_pide_gestionar_talleres(): void
    {
        $taller = $this->pendiente('Textiles Mixco', ['created_at' => '-3 days']);
        $this->invitar($taller, $this->duenoPendiente($taller), '-3 days');

        $this->pantalla($this->crearInterno(ClaveRol::Soporte))->call('reenviar', $taller->uuid)->assertForbidden();

        $this->assertSame(1, Invitacion::query()->where('taller_id', $taller->getKey())->count());
    }

    // --- Estados de la pantalla -------------------------------------------------

    public function test_sin_talleres_invita_a_crear_el_primero(): void
    {
        $this->pantalla($this->crearInterno())
            ->assertSee('Sin talleres registrados todavía')
            ->assertSee('Todavía no hay talleres en Crokis')
            ->assertSee('Crear el primer taller')
            ->assertSee('href="'.route('admin.talleres.crear').'"', false)
            ->assertDontSee('Talleres totales');
    }

    public function test_sin_talleres_quien_no_puede_crear_ve_otro_mensaje_y_ningun_boton(): void
    {
        $this->pantalla($this->crearInterno(ClaveRol::Soporte))
            ->assertSee('Todavía no hay talleres en Crokis')
            ->assertSee('Cuando el equipo cree el primero')
            ->assertDontSee('Crear el primer taller')
            ->assertDontSee('Crear taller');
    }

    public function test_si_falla_la_consulta_muestra_el_error_y_reintentar_lo_resuelve(): void
    {
        $this->taller('Mono Branding');
        $interno = $this->crearInterno();

        $real = app(ConsultaDeInicio::class)->resumen($this->ahora());

        $this->mock(ConsultaDeInicio::class, function ($mock) use ($real): void {
            $mock->shouldReceive('resumen')->once()->andThrow(new QueryException('pgsql', 'select 1', [], new \Exception('conexión caída')));
            $mock->shouldReceive('resumen')->once()->andReturn($real);
        });

        $this->pantalla($interno)
            ->assertSee('No pudimos cargar el panel')
            ->assertSee('Volver a intentar')
            ->assertDontSee('Talleres totales')
            ->call('$refresh')
            ->assertDontSee('No pudimos cargar el panel')
            ->assertSee('Talleres totales');
    }

    // --- Reenviar invitación -----------------------------------------------------

    public function test_reenviar_manda_un_enlace_nuevo_al_dueno_y_queda_en_la_bitacora(): void
    {
        Notification::fake();

        $taller = $this->pendiente('Textiles Mixco', ['created_at' => '-9 days']);
        $dueno = $this->duenoPendiente($taller);
        $anterior = $this->invitar($taller, $dueno, '-9 days');

        $this->pantalla($this->crearInterno())
            ->assertSee('hace 9 días')
            ->assertSee('Reenviar')
            ->call('reenviar', $taller->uuid)
            ->assertSet('aviso', null)
            ->assertSet('reenviados', [$taller->uuid])
            ->assertSee('Reenviado')
            ->assertSee('hoy');

        $this->assertNotNull($anterior->refresh()->revocada_at);
        $this->assertSame(2, Invitacion::query()->where('taller_id', $taller->getKey())->count());
        Notification::assertSentTo($dueno, InvitacionEnviada::class);

        $registro = RegistroAuditoria::query()->where('evento', 'taller.invitacion_reenviada')->sole();
        $this->assertSame($taller->getKey(), $registro->taller_id);
        $this->assertStringContainsString('Textiles Mixco', $registro->descripcion);
    }

    public function test_reenviar_dos_veces_seguidas_muestra_el_motivo_y_no_manda_otro_enlace(): void
    {
        Notification::fake();

        $taller = $this->pendiente('Textiles Mixco', ['created_at' => '-2 days']);
        $this->invitar($taller, $this->duenoPendiente($taller), '-2 days');

        $this->pantalla($this->crearInterno())
            ->call('reenviar', $taller->uuid)
            ->call('reenviar', $taller->uuid)
            ->assertSee('Acabamos de enviarla')
            ->assertSet('reenviados', [$taller->uuid]);

        $this->assertSame(2, Invitacion::query()->where('taller_id', $taller->getKey())->count());
    }

    public function test_reenviar_a_un_taller_que_ya_no_espera_avisa_sin_mandar_nada(): void
    {
        Notification::fake();

        $activo = $this->taller('Mono Branding');
        $this->crearMiembro($activo, ClaveRol::Dueno, principal: true);

        $this->pantalla($this->crearInterno())
            ->call('reenviar', $activo->uuid)
            ->assertSee('Ese taller ya no está esperando activación.');

        Notification::assertNothingSent();
        $this->assertSame(0, Invitacion::query()->count());
    }

    public function test_reenviar_rechaza_un_identificador_que_no_es_un_uuid(): void
    {
        $this->pantalla($this->crearInterno())->call('reenviar', '1')->assertNotFound();
        $this->pantalla($this->crearInterno())->call('reenviar', (string) Taller::query()->max('id'))->assertNotFound();
    }

    public function test_el_aviso_y_los_reenviados_no_se_pueden_cambiar_desde_el_navegador(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->pantalla($this->crearInterno())->set('reenviados', ['x']);
    }

    // --- Un ticket abierto cuenta aunque sea de otro taller ------------------------

    public function test_el_dashboard_cuenta_los_tickets_de_todos_los_talleres(): void
    {
        $uno = $this->taller('Mono Branding');
        $otro = $this->taller('Bordados Xela');
        $this->ticket($uno, EstadoDeTicket::Abierto);
        $this->ticket($otro, EstadoDeTicket::Abierto);

        $this->pantalla($this->crearInterno(ClaveRol::Soporte))
            ->assertSee('2 talleres · 0 usuarios · 2 tickets abiertos');
    }
}
