<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Livewire\Taller\Configuracion\Usuarios;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\InvitacionEnviada;
use App\Services\Acceso\GestorInvitaciones;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Configuración → Usuarios y roles. Las reglas viven en los servicios;
 * acá se comprueba que la pantalla las respeta y no deja saltárselas.
 */
class ConfiguracionUsuariosTest extends TestCase
{
    public function test_lista_al_equipo_con_su_estado_y_bloquea_los_controles_propios(): void
    {
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);
        $marta = $this->crearMiembro($taller, ClaveRol::Ventas);
        $elder = $this->crearMiembro($taller, ClaveRol::Operario, EstadoMembresia::Pendiente);
        $sandra = $this->crearMiembro($taller, ClaveRol::Ventas, EstadoMembresia::Desactivado);

        $this->trabajarEn($taller, $duenio);

        Livewire::test(Usuarios::class)
            ->assertSee('2 activos · 1 invitación pendiente · 4 en total')
            ->assertSeeInOrder(['Vos', $duenio->correo, $marta->correo, $elder->correo, 'Reenviar', $sandra->correo, 'Reactivar'])
            ->assertSeeInOrder(['Ventas / Recepción', '2 usuarios'])
            ->assertSeeHtml('wire:click="desactivar('.$this->membresiaDe($taller, $marta)->id.')"')
            // Nadie se cambia el rol ni se desactiva a sí mismo: sus controles salen sin acción.
            ->assertDontSeeHtml('wire:click="desactivar('.$this->membresiaDe($taller, $duenio)->id.')"')
            ->assertDontSeeHtml('wire:change="cambiarRol('.$this->membresiaDe($taller, $duenio)->id.',');
    }

    public function test_invitar_crea_usuario_pendiente_membresia_e_invitacion_y_manda_el_correo(): void
    {
        Notification::fake();
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);

        $this->trabajarEn($taller, $duenio);

        Livewire::test(Usuarios::class)
            ->set('invitando', true)
            ->set('correo', ' Elder.Ramirez@Gmail.com ')
            ->set('rol', ClaveRol::Ventas->value)
            ->call('invitar')
            ->assertHasNoErrors()
            ->assertSet('invitando', false)
            ->assertSet('correo', '')
            ->assertSet('rol', ClaveRol::Operario->value)
            ->assertSee('Le mandamos la invitación a elder.ramirez@gmail.com.')
            ->assertSee('Invitación pendiente');

        $invitado = Usuario::query()->where('correo', 'elder.ramirez@gmail.com')->sole();
        $membresia = $this->membresiaDe($taller, $invitado);
        $invitacion = Invitacion::query()->where('usuario_id', $invitado->id)->sole();

        $this->assertSame(EstadoUsuario::Pendiente, $invitado->estado);
        $this->assertNull($invitado->password);
        $this->assertSame(EstadoMembresia::Pendiente, $membresia->estado);
        $this->assertSame(ClaveRol::Ventas->value, $membresia->rol->clave);
        $this->assertSame($duenio->id, $membresia->invitado_por_id);
        $this->assertSame($taller->id, $invitacion->taller_id);
        $this->assertTrue($invitacion->estaVigente());
        Notification::assertSentTo($invitado, InvitacionEnviada::class);
        $this->assertTrue(RegistroAuditoria::query()->where('evento', 'usuario.invitado')->where('taller_id', $taller->id)->exists());
    }

    public function test_invitar_valida_el_correo_y_el_rol(): void
    {
        Notification::fake();
        $taller = $this->crearTaller();

        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(Usuarios::class)->set('correo', '')->call('invitar')->assertHasErrors('correo');
        Livewire::test(Usuarios::class)->set('correo', 'no-es-correo')->call('invitar')->assertHasErrors('correo')->assertSee('Ese correo no se ve bien. Revisalo.');

        // Un rol del panel interno no se puede colar en un taller.
        Livewire::test(Usuarios::class)
            ->set('correo', 'ana@taller.gt')
            ->set('rol', ClaveRol::SuperAdmin->value)
            ->call('invitar')
            ->assertHasErrors('rol');

        $this->assertSame(1, $taller->membresias()->count());
        Notification::assertNothingSent();
    }

    public function test_invitar_respeta_el_limite_de_usuarios_del_plan(): void
    {
        Notification::fake();
        $plan = Plan::query()->create(['clave' => 'gratis', 'nombre' => 'Gratis', 'limite_usuarios' => 2]);
        $taller = $this->crearTaller(plan: $plan);
        $this->crearMiembro($taller, ClaveRol::Ventas);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(Usuarios::class)
            ->set('invitando', true)
            ->set('correo', 'tercero@taller.gt')
            ->call('invitar')
            ->assertHasErrors('correo')
            ->assertSet('invitando', true)
            ->assertSee('Tu plan permite hasta 2 usuarios');

        $this->assertSame(2, $taller->membresias()->count());
        $this->assertFalse(Usuario::query()->where('correo', 'tercero@taller.gt')->exists());
        Notification::assertNothingSent();
    }

    public function test_invitar_rechaza_a_quien_ya_esta_en_el_taller(): void
    {
        Notification::fake();
        $taller = $this->crearTaller();
        $marta = $this->crearMiembro($taller, ClaveRol::Ventas);
        $elder = $this->crearMiembro($taller, ClaveRol::Operario, EstadoMembresia::Pendiente);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(Usuarios::class)->set('correo', $marta->correo)->call('invitar')
            ->assertHasErrors('correo')->assertSee('Esa persona ya es parte de tu taller.');

        Livewire::test(Usuarios::class)->set('correo', mb_strtoupper($elder->correo))->call('invitar')
            ->assertHasErrors('correo')->assertSee('ya tiene una invitación pendiente');

        $this->assertSame(3, $taller->membresias()->count());
        Notification::assertNothingSent();
    }

    public function test_cambiar_rol_aplica_y_respeta_las_reglas(): void
    {
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);
        $marta = $this->crearMiembro($taller, ClaveRol::Ventas);
        $socio = $this->crearMiembro($taller, ClaveRol::Dueno);

        $this->trabajarEn($taller, $duenio);

        Livewire::test(Usuarios::class)
            ->call('cambiarRol', $this->membresiaDe($taller, $marta)->id, ClaveRol::Gerente->value)
            ->assertHasNoErrors();

        $this->assertSame(ClaveRol::Gerente->value, $this->membresiaDe($taller, $marta)->rol->clave);
        $this->assertTrue(RegistroAuditoria::query()->where('evento', 'usuario.rol_cambiado')->where('taller_id', $taller->id)->exists());

        // Nadie cambia su propio rol.
        Livewire::test(Usuarios::class)
            ->call('cambiarRol', $this->membresiaDe($taller, $duenio)->id, ClaveRol::Operario->value)
            ->assertHasErrors('equipo')
            ->assertSee('No podés cambiar tu propio rol.');

        // Un rol que no es de taller no existe acá.
        Livewire::test(Usuarios::class)
            ->call('cambiarRol', $this->membresiaDe($taller, $marta)->id, ClaveRol::Soporte->value)
            ->assertHasErrors('equipo');

        // Otro dueño tampoco puede tocar al dueño principal.
        $this->trabajarEn($taller, $socio);

        Livewire::test(Usuarios::class)
            ->call('cambiarRol', $this->membresiaDe($taller, $duenio)->id, ClaveRol::Operario->value)
            ->assertHasErrors('equipo')
            ->assertSee('El dueño principal del taller no se puede modificar.');

        $this->assertSame(ClaveRol::Dueno->value, $this->membresiaDe($taller, $duenio)->rol->clave);
        $this->assertSame(ClaveRol::Gerente->value, $this->membresiaDe($taller, $marta)->rol->clave);
    }

    public function test_desactivar_y_reactivar_respetan_las_reglas(): void
    {
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);
        $marta = $this->crearMiembro($taller, ClaveRol::Ventas);
        $socio = $this->crearMiembro($taller, ClaveRol::Dueno);

        $this->trabajarEn($taller, $duenio);

        Livewire::test(Usuarios::class)->call('desactivar', $this->membresiaDe($taller, $marta)->id)->assertHasNoErrors();
        $this->assertSame(EstadoMembresia::Desactivado, $this->membresiaDe($taller, $marta)->estado);

        Livewire::test(Usuarios::class)->call('reactivar', $this->membresiaDe($taller, $marta)->id)->assertHasNoErrors();
        $this->assertSame(EstadoMembresia::Activo, $this->membresiaDe($taller, $marta)->estado);

        // Nadie se desactiva a sí mismo.
        Livewire::test(Usuarios::class)
            ->call('desactivar', $this->membresiaDe($taller, $duenio)->id)
            ->assertHasErrors('equipo')
            ->assertSee('No podés desactivarte a vos mismo.');

        // El dueño principal es intocable, también para otro dueño.
        $this->trabajarEn($taller, $socio);

        Livewire::test(Usuarios::class)
            ->call('desactivar', $this->membresiaDe($taller, $duenio)->id)
            ->assertHasErrors('equipo');

        $this->assertSame(EstadoMembresia::Activo, $this->membresiaDe($taller, $duenio)->estado);
    }

    public function test_reactivar_respeta_el_cupo_del_plan(): void
    {
        $plan = Plan::query()->create(['clave' => 'gratis', 'nombre' => 'Gratis', 'limite_usuarios' => 2]);
        $taller = $this->crearTaller(plan: $plan);
        $this->crearMiembro($taller, ClaveRol::Ventas);
        $sandra = $this->crearMiembro($taller, ClaveRol::Ventas, EstadoMembresia::Desactivado);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(Usuarios::class)
            ->call('reactivar', $this->membresiaDe($taller, $sandra)->id)
            ->assertHasErrors('equipo')
            ->assertSee('Tu plan permite hasta 2 usuarios');

        $this->assertSame(EstadoMembresia::Desactivado, $this->membresiaDe($taller, $sandra)->estado);
    }

    public function test_reenviar_manda_un_enlace_nuevo_solo_a_quien_sigue_pendiente(): void
    {
        Notification::fake();
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);
        $marta = $this->crearMiembro($taller, ClaveRol::Ventas);

        app(GestorInvitaciones::class)->invitarATaller($taller, 'elder@taller.gt', Rol::porClave(ClaveRol::Operario), $duenio);
        $elder = Usuario::query()->where('correo', 'elder@taller.gt')->sole();

        $this->trabajarEn($taller, $duenio);

        // Recién enviada: hay que esperar un minuto.
        Livewire::test(Usuarios::class)
            ->call('reenviar', $this->membresiaDe($taller, $elder)->id)
            ->assertHasErrors('equipo')
            ->assertSee('Esperá un minuto antes de reenviar.');

        $this->travel(2)->minutes();

        Livewire::test(Usuarios::class)
            ->call('reenviar', $this->membresiaDe($taller, $elder)->id)
            ->assertHasNoErrors()
            ->assertSee('Le reenviamos la invitación a elder@taller.gt.');

        $this->assertSame(2, Invitacion::query()->where('usuario_id', $elder->id)->count());
        $this->assertSame(1, Invitacion::query()->where('usuario_id', $elder->id)->whereNull('revocada_at')->count());
        Notification::assertSentToTimes($elder, InvitacionEnviada::class, 2);

        // A quien ya está activo no hay nada que reenviarle.
        Livewire::test(Usuarios::class)
            ->call('reenviar', $this->membresiaDe($taller, $marta)->id)
            ->assertHasErrors('equipo');

        Notification::assertNotSentTo($marta, InvitacionEnviada::class);
    }

    public function test_un_dueno_no_puede_tocar_membresias_de_otro_taller_aunque_mande_su_id(): void
    {
        Notification::fake();
        $propio = $this->crearTaller();
        $ajeno = $this->crearTaller();
        $victima = $this->crearMiembro($ajeno, ClaveRol::Ventas);
        $pendiente = $this->crearMiembro($ajeno, ClaveRol::Operario, EstadoMembresia::Pendiente);
        $apagada = $this->crearMiembro($ajeno, ClaveRol::Operario, EstadoMembresia::Desactivado);

        $this->trabajarEn($propio, $this->duenoDe($propio));

        Livewire::test(Usuarios::class)
            ->assertDontSee($victima->correo)
            ->call('cambiarRol', $this->membresiaDe($ajeno, $victima)->id, ClaveRol::Dueno->value)
            ->assertNotFound();

        Livewire::test(Usuarios::class)->call('desactivar', $this->membresiaDe($ajeno, $victima)->id)->assertNotFound();
        Livewire::test(Usuarios::class)->call('reactivar', $this->membresiaDe($ajeno, $apagada)->id)->assertNotFound();
        Livewire::test(Usuarios::class)->call('reenviar', $this->membresiaDe($ajeno, $pendiente)->id)->assertNotFound();

        $this->assertSame(ClaveRol::Ventas->value, $this->membresiaDe($ajeno, $victima)->rol->clave);
        $this->assertSame(EstadoMembresia::Activo, $this->membresiaDe($ajeno, $victima)->estado);
        $this->assertSame(EstadoMembresia::Desactivado, $this->membresiaDe($ajeno, $apagada)->estado);
        $this->assertSame(0, RegistroAuditoria::query()->where('taller_id', $ajeno->id)->count());
        Notification::assertNothingSent();
    }

    public function test_quien_solo_puede_ver_usuarios_no_puede_gestionarlos(): void
    {
        Notification::fake();
        $taller = $this->crearTaller();
        $marta = $this->crearMiembro($taller, ClaveRol::Ventas);
        $this->darPermiso(ClaveRol::Gerente, 'usuarios.ver');

        $this->trabajarEn($taller, $this->crearMiembro($taller, ClaveRol::Gerente));
        $membresiaId = $this->membresiaDe($taller, $marta)->id;

        Livewire::test(Usuarios::class)
            ->assertOk()
            ->assertSee($marta->correo)
            ->assertDontSee('Invitar usuario')
            ->assertDontSeeHtml('wire:click="desactivar(');

        Livewire::test(Usuarios::class)->set('correo', 'ana@taller.gt')->call('invitar')->assertForbidden();
        Livewire::test(Usuarios::class)->call('cambiarRol', $membresiaId, ClaveRol::Dueno->value)->assertForbidden();
        Livewire::test(Usuarios::class)->call('desactivar', $membresiaId)->assertForbidden();
        Livewire::test(Usuarios::class)->call('reactivar', $membresiaId)->assertForbidden();
        Livewire::test(Usuarios::class)->call('reenviar', $membresiaId)->assertForbidden();

        $this->assertSame(ClaveRol::Ventas->value, $this->membresiaDe($taller, $marta)->rol->clave);
        $this->assertSame(3, $taller->membresias()->count());
        Notification::assertNothingSent();
    }

    // --- Ayudas -------------------------------------------------------------

    private function membresiaDe(Taller $taller, Usuario $usuario): Membresia
    {
        return $taller->membresias()->with('rol')->where('usuario_id', $usuario->id)->sole();
    }

    private function darPermiso(ClaveRol $clave, string $permiso): void
    {
        $rol = Rol::porClave($clave);

        $rol->sincronizarPermisos([
            ...$rol->permisos()->pluck('seguridad.permisos.id')->all(),
            ...Permiso::query()->where('clave', $permiso)->pluck('id')->all(),
        ]);
    }
}
