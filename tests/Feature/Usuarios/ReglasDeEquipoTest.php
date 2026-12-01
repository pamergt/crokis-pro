<?php

namespace Tests\Feature\Usuarios;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Plan;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\TokenSesion;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\InvitacionEnviada;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Acceso\GestorSesiones;
use App\Services\Usuarios\GestorEquipoInterno;
use App\Services\Usuarios\GestorEquipoTaller;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Reglas del diseño sobre usuarios, probadas en los servicios que las
 * hacen cumplir (las pantallas solo los llaman).
 */
class ReglasDeEquipoTest extends TestCase
{
    public function test_invitar_crea_una_cuenta_pendiente_sin_contrasena_y_manda_el_enlace(): void
    {
        Notification::fake();
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);

        $invitacion = app(GestorInvitaciones::class)
            ->invitarATaller($taller, ' Elder.Ramirez@Gmail.com ', Rol::porClave(ClaveRol::Operario), $duenio);

        $invitado = $invitacion->usuario;

        $this->assertSame('elder.ramirez@gmail.com', $invitado->correo);
        $this->assertSame(EstadoUsuario::Pendiente, $invitado->estado);
        $this->assertNull($invitado->password);
        $this->assertSame(EstadoMembresia::Pendiente, $taller->membresias()->where('usuario_id', $invitado->id)->sole()->estado);
        $this->assertSame(64, strlen($invitacion->token_hash));
        Notification::assertSentTo($invitado, InvitacionEnviada::class);
        $this->assertTrue(RegistroAuditoria::query()->where('evento', 'usuario.invitado')->where('taller_id', $taller->id)->exists());
    }

    public function test_no_se_invita_dos_veces_a_la_misma_persona_ni_a_alguien_del_equipo_interno(): void
    {
        Notification::fake();
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);
        $rol = Rol::porClave(ClaveRol::Ventas);
        $gestor = app(GestorInvitaciones::class);

        $gestor->invitarATaller($taller, 'ana@taller.gt', $rol, $duenio);

        foreach (['ana@taller.gt', $duenio->correo, $this->crearInterno()->correo] as $correo) {
            try {
                $gestor->invitarATaller($taller, $correo, $rol, $duenio);
                $this->fail("Se pudo invitar a {$correo}.");
            } catch (ValidationException $excepcion) {
                $this->assertArrayHasKey('correo', $excepcion->errors());
            }
        }
    }

    public function test_el_limite_de_usuarios_del_plan_frena_la_invitacion(): void
    {
        Notification::fake();
        $plan = Plan::query()->create(['clave' => 'chico', 'nombre' => 'Chico', 'limite_usuarios' => 2]);
        $taller = $this->crearTaller(plan: $plan);
        $duenio = $this->duenoDe($taller);
        $rol = Rol::porClave(ClaveRol::Operario);
        $gestor = app(GestorInvitaciones::class);

        $gestor->invitarATaller($taller, 'uno@taller.gt', $rol, $duenio);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Tu plan permite hasta 2 usuarios');

        $gestor->invitarATaller($taller, 'dos@taller.gt', $rol, $duenio);
    }

    public function test_aceptar_la_invitacion_activa_la_cuenta_y_el_enlace_no_sirve_dos_veces(): void
    {
        Notification::fake();
        $taller = $this->crearTaller();
        $gestor = app(GestorInvitaciones::class);

        $gestor->invitarATaller($taller, 'nueva@taller.gt', Rol::porClave(ClaveRol::Gerente), $this->duenoDe($taller));

        $token = null;
        Notification::assertSentTo(
            Usuario::query()->where('correo', 'nueva@taller.gt')->sole(),
            InvitacionEnviada::class,
            function (InvitacionEnviada $aviso, array $canales, Usuario $destino) use (&$token): bool {
                $token = basename((string) $aviso->toMail($destino)->actionUrl);

                return true;
            },
        );

        $invitacion = $gestor->buscarVigente($token);
        $this->assertInstanceOf(Invitacion::class, $invitacion);

        $usuario = $gestor->aceptar($invitacion, 'Nueva Persona', 'ClaveSegura1');

        $this->assertSame(EstadoUsuario::Activo, $usuario->estado);
        $this->assertSame('Nueva Persona', $usuario->nombre);
        $this->assertSame(EstadoMembresia::Activo, $taller->membresias()->where('usuario_id', $usuario->id)->sole()->estado);
        $this->assertNull($gestor->buscarVigente($token));
        $this->assertNull($gestor->buscarVigente(str_repeat('x', 64)));
    }

    public function test_nadie_cambia_su_propio_rol_ni_el_del_dueno_principal(): void
    {
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);
        $otroAdmin = $this->crearMiembro($taller, ClaveRol::Dueno);
        $gestor = app(GestorEquipoTaller::class);
        $operario = Rol::porClave(ClaveRol::Operario);

        $casos = [
            'propio rol' => [$taller->membresias()->where('usuario_id', $otroAdmin->id)->sole(), $otroAdmin],
            'dueño principal' => [$taller->membresias()->where('es_principal', true)->sole(), $otroAdmin],
        ];

        foreach ($casos as $caso => [$membresia, $actor]) {
            try {
                $gestor->cambiarRol($membresia, $operario, $actor);
                $this->fail("Se permitió cambiar: {$caso}.");
            } catch (ValidationException) {
                $this->assertNotSame($operario->id, $membresia->fresh()->rol_id);
            }
        }

        $this->assertSame($duenio->id, $taller->membresias()->where('es_principal', true)->sole()->usuario_id);
    }

    public function test_cambiar_un_rol_queda_en_la_bitacora(): void
    {
        $taller = $this->crearTaller();
        $ventas = $this->crearMiembro($taller, ClaveRol::Ventas);
        $membresia = $taller->membresias()->where('usuario_id', $ventas->id)->sole();

        app(GestorEquipoTaller::class)->cambiarRol($membresia, Rol::porClave(ClaveRol::Gerente), $this->duenoDe($taller));

        $registro = RegistroAuditoria::query()->where('evento', 'usuario.rol_cambiado')->sole();

        $this->assertSame(['antes' => 'ventas', 'despues' => 'gerente'], $registro->datos);
        $this->assertSame($taller->id, $registro->taller_id);
    }

    public function test_desactivar_a_alguien_sin_otro_taller_cierra_sus_sesiones(): void
    {
        $taller = $this->crearTaller();
        $ventas = $this->crearMiembro($taller, ClaveRol::Ventas);
        $membresia = $taller->membresias()->where('usuario_id', $ventas->id)->sole();

        $token = TokenSesion::query()->create([
            'usuario_id' => $ventas->id, 'token_hash' => GestorSesiones::hash('un-token'),
            'ultimo_uso_at' => now(), 'expira_at' => now()->addHour(),
        ]);

        app(GestorEquipoTaller::class)->desactivar($membresia, $this->duenoDe($taller));

        $this->assertSame(EstadoMembresia::Desactivado, $membresia->fresh()->estado);
        $this->assertNotNull($token->fresh()->revocado_at);
    }

    public function test_siempre_queda_un_super_admin_activo(): void
    {
        $unico = $this->crearInterno(ClaveRol::SuperAdmin);
        $soporte = $this->crearInterno(ClaveRol::Soporte);
        $gestor = app(GestorEquipoInterno::class);

        $this->assertTrue($gestor->esElUnicoSuperAdmin($unico));

        // Otro Super-admin no puede dejar al sistema sin administradores… porque no hay otro:
        // el único que podría hacerlo es él mismo, y tampoco puede tocarse a sí mismo.
        foreach (['desactivar' => fn () => $gestor->desactivar($unico, $unico), 'degradar' => fn () => $gestor->cambiarRol($unico, Rol::porClave(ClaveRol::Soporte), $unico)] as $accion => $intento) {
            try {
                $intento();
                $this->fail("Se permitió {$accion} al único Super-admin.");
            } catch (ValidationException) {
                $this->assertTrue($unico->fresh()->estaActivo());
            }
        }

        // Con un segundo Super-admin, el primero sí puede ser desactivado por el otro.
        $segundo = $this->crearInterno(ClaveRol::SuperAdmin);
        $gestor->desactivar($unico, $segundo);

        $this->assertSame(EstadoUsuario::Desactivado, $unico->fresh()->estado);
        $this->assertTrue($gestor->esElUnicoSuperAdmin($segundo->fresh()));
        $this->assertFalse($gestor->esElUnicoSuperAdmin($soporte));
    }

    public function test_el_equipo_interno_solo_usa_el_dominio_de_crokis(): void
    {
        Notification::fake();
        $admin = $this->crearInterno();
        $gestor = app(GestorInvitaciones::class);
        $rol = Rol::porClave(ClaveRol::Soporte);

        try {
            $gestor->invitarInterno('Persona Externa', 'externa@gmail.com', $rol, $admin);
            $this->fail('Se invitó al equipo interno a un correo externo.');
        } catch (ValidationException $excepcion) {
            $this->assertArrayHasKey('correo', $excepcion->errors());
        }

        $invitacion = $gestor->invitarInterno('Fernanda Ríos', 'fernanda@crokis.com', $rol, $admin);

        $this->assertTrue($invitacion->usuario->esInterno());
        $this->assertNull($invitacion->taller_id);
        $this->assertSame(EstadoUsuario::Pendiente, $invitacion->usuario->estado);
    }
}
