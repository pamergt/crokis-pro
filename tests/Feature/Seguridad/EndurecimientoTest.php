<?php

namespace Tests\Feature\Seguridad;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Http\Middleware\EstablecerTallerActual;
use App\Http\Middleware\UsarAmbitoDePlataforma;
use App\Models\Plataforma\Plan;
use App\Models\Seguridad\CodigoVerificacion;
use App\Models\Seguridad\DispositivoConfianza;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\TokenSesion;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\InvitacionEnviada;
use App\Services\Acceso\GestorCodigos;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Acceso\GestorSesiones;
use App\Services\Acceso\ServicioIngreso;
use App\Services\Usuarios\GestorCuenta;
use App\Services\Usuarios\GestorEquipoInterno;
use App\Services\Usuarios\GestorEquipoTaller;
use Database\Factories\Seguridad\UsuarioFactory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Casos que salieron de la revisión de seguridad: cada prueba fija un
 * defecto concreto para que no vuelva.
 */
class EndurecimientoTest extends TestCase
{
    public function test_el_taller_sigue_fijado_despues_del_middleware_como_necesita_livewire(): void
    {
        // Livewire corre el middleware persistente en un pipeline aparte y
        // después actualiza el componente: el ámbito no puede perderse ahí.
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);

        $peticion = Request::create('/livewire/update', 'POST');
        $peticion->setLaravelSession($this->app['session.store']);
        $peticion->session()->put(ServicioIngreso::SESION_TALLER, $taller->id);
        $peticion->setUserResolver(fn () => $duenio);

        $this->contexto()->limpiar();

        $this->app->make(EstablecerTallerActual::class)->handle($peticion, fn () => new Response);

        $this->assertSame($taller->id, $this->contexto()->tallerId());
        $this->assertTrue($duenio->can('usuarios.gestionar'));

        // Al terminar la petición vuelve el ámbito anterior (ninguno).
        $this->app->terminate();

        $this->assertNull($this->contexto()->ambito());
    }

    public function test_el_ambito_de_plataforma_sigue_fijado_despues_del_middleware(): void
    {
        $this->contexto()->limpiar();

        $this->app->make(UsarAmbitoDePlataforma::class)->handle(Request::create('/admin'), fn () => new Response);

        $this->assertTrue($this->contexto()->esPlataforma());

        $this->app->terminate();

        $this->assertNull($this->contexto()->ambito());
    }

    public function test_desactivar_a_alguien_anula_su_invitacion_pendiente(): void
    {
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);
        $token = $this->invitar($taller, 'equivocado@taller.gt', ClaveRol::Gerente, $duenio);
        $gestor = app(GestorInvitaciones::class);

        $this->assertNotNull($gestor->buscarVigente($token));

        $membresia = $taller->membresias()->whereHas('usuario', fn ($q) => $q->where('correo', 'equivocado@taller.gt'))->sole();
        app(GestorEquipoTaller::class)->desactivar($membresia, $duenio);

        $this->assertNull($gestor->buscarVigente($token));
        $this->get("/invitacion/{$token}")->assertOk()->assertViewHas('variante', 'invalido');
        $this->assertSame(EstadoMembresia::Desactivado, $membresia->fresh()->estado);
    }

    public function test_no_se_reenvia_la_invitacion_a_quien_fue_desactivado_ni_a_quien_ya_activo_su_cuenta(): void
    {
        Notification::fake();
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);
        $gestor = app(GestorInvitaciones::class);

        $this->invitar($taller, 'desactivado@taller.gt', ClaveRol::Ventas, $duenio);
        $membresia = $taller->membresias()->whereHas('usuario', fn ($q) => $q->where('correo', 'desactivado@taller.gt'))->sole();
        app(GestorEquipoTaller::class)->desactivar($membresia, $duenio);

        try {
            $gestor->reenviar($membresia->usuario, $taller, $duenio);
            $this->fail('Se reenvió la invitación a una persona desactivada.');
        } catch (ValidationException $excepcion) {
            $this->assertArrayHasKey('invitacion', $excepcion->errors());
        }

        // Quien ya es miembro activo tampoco tiene invitación que reenviar.
        $activo = $this->crearMiembro($taller, ClaveRol::Operario);

        $this->expectException(ValidationException::class);

        $gestor->reenviar($activo, $taller, $duenio);
    }

    public function test_desactivar_a_un_interno_anula_su_invitacion_pendiente(): void
    {
        Notification::fake();
        $admin = $this->crearInterno();
        $invitacion = app(GestorInvitaciones::class)->invitarInterno('Persona Nueva', 'nueva@crokis.com', Rol::porClave(ClaveRol::SuperAdmin), $admin);

        app(GestorEquipoInterno::class)->desactivar($invitacion->usuario, $admin);

        $this->assertNotNull($invitacion->fresh()->revocada_at);
    }

    public function test_una_invitacion_no_cambia_la_contrasena_de_una_cuenta_que_ya_existe(): void
    {
        $propio = $this->crearTaller();
        $victima = $this->duenoDe($propio);
        $ajeno = $this->crearTaller();
        $token = $this->invitar($ajeno, $victima->correo, ClaveRol::Operario, $this->duenoDe($ajeno));
        $hashOriginal = $victima->fresh()->password;

        // Con el enlace en la mano, definir contraseña no funciona…
        $this->post("/invitacion/{$token}", [
            'nombre' => 'Atacante', 'password' => 'ClaveNueva1', 'password_confirmation' => 'ClaveNueva1', 'terminos' => '1',
        ])->assertOk()->assertViewHas('variante', 'invalido');

        $this->assertSame($hashOriginal, $victima->fresh()->password);
        $this->assertSame($victima->nombre, $victima->fresh()->nombre);
        $this->assertGuest();

        // …y abrirlo sin sesión manda a iniciar sesión, sin aceptar nada.
        $this->get("/invitacion/{$token}")->assertRedirect('/ingresar');
        $this->assertSame(EstadoMembresia::Pendiente, $ajeno->membresias()->where('usuario_id', $victima->id)->sole()->estado);

        // La persona, con su propia sesión, sí se suma al taller.
        $this->entrarComo($victima, $propio)->get("/invitacion/{$token}")->assertRedirect('/talleres');
        $this->assertSame(EstadoMembresia::Activo, $ajeno->membresias()->where('usuario_id', $victima->id)->sole()->estado);
        $this->assertTrue(Hash::check(UsuarioFactory::PASSWORD, $victima->fresh()->password));
    }

    public function test_un_enlace_de_invitacion_inventado_no_cierra_la_sesion_de_nadie(): void
    {
        $taller = $this->crearTaller();

        $this->entrarComo($this->duenoDe($taller))->get('/invitacion/'.str_repeat('x', 64))->assertOk();

        $this->get('/')->assertSuccessful();
    }

    public function test_el_codigo_no_admite_mas_intentos_que_el_limite_aunque_sea_el_correcto(): void
    {
        Notification::fake();
        $usuario = $this->duenoDe($this->crearTaller());
        $codigos = app(GestorCodigos::class);

        $codigos->enviar($usuario, Request::create('/'));
        $registro = CodigoVerificacion::query()->sole();

        // Simula que otras peticiones simultáneas ya gastaron todos los intentos.
        $registro->forceFill(['intentos' => config('crokis.acceso.codigo.intentos_maximos')])->save();

        $this->assertFalse($codigos->verificar($usuario, '000000'));
        $this->assertSame((int) config('crokis.acceso.codigo.intentos_maximos'), $registro->fresh()->intentos);
    }

    public function test_un_codigo_ya_consumido_no_sirve_otra_vez(): void
    {
        Notification::fake();
        $usuario = $this->duenoDe($this->crearTaller());
        $codigos = app(GestorCodigos::class);

        $codigos->enviar($usuario, Request::create('/'));
        CodigoVerificacion::query()->sole()->forceFill(['consumido_at' => now()])->save();

        $this->assertNull($codigos->vigente($usuario));
        $this->assertFalse($codigos->verificar($usuario, '123456'));
    }

    public function test_bloquear_un_correo_no_deja_afuera_a_su_dispositivo_de_confianza(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());

        DispositivoConfianza::query()->create([
            'usuario_id' => $usuario->id, 'token_hash' => GestorSesiones::hash(str_repeat('d', 64)), 'nombre' => 'Chrome en macOS',
            'ultimo_uso_at' => now(), 'expira_at' => now()->addDays(30),
        ]);

        // Alguien, desde otro lado, agota los intentos de ese correo.
        foreach (range(1, 5) as $intento) {
            $this->post('/ingresar', ['correo' => $usuario->correo, 'password' => 'Incorrecta123']);
        }

        $this->post('/ingresar', ['correo' => $usuario->correo, 'password' => UsuarioFactory::PASSWORD])
            ->assertRedirect('/ingresar')
            ->assertSessionHas('acceso.bloqueo');

        // La persona real, desde su navegador de siempre, sigue pudiendo entrar.
        $this->withCookie('crokis_dispositivo', str_repeat('d', 64))
            ->post('/ingresar', ['correo' => $usuario->correo, 'password' => UsuarioFactory::PASSWORD])
            ->assertRedirect('/')
            ->assertCookie('crokis_sesion');
    }

    public function test_el_dispositivo_de_confianza_tambien_tiene_limite_de_intentos(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());

        DispositivoConfianza::query()->create([
            'usuario_id' => $usuario->id, 'token_hash' => GestorSesiones::hash(str_repeat('d', 64)), 'nombre' => 'Chrome en macOS',
            'ultimo_uso_at' => now(), 'expira_at' => now()->addDays(30),
        ]);

        foreach (range(1, 5) as $intento) {
            $this->withCookie('crokis_dispositivo', str_repeat('d', 64))
                ->post('/ingresar', ['correo' => $usuario->correo, 'password' => 'Incorrecta123']);
        }

        $this->withCookie('crokis_dispositivo', str_repeat('d', 64))
            ->post('/ingresar', ['correo' => $usuario->correo, 'password' => UsuarioFactory::PASSWORD])
            ->assertRedirect('/ingresar')
            ->assertSessionHas('acceso.bloqueo');
    }

    public function test_cambiar_la_contrasena_retira_las_otras_sesiones_y_dispositivos(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());

        [$este, $otro] = collect(['a', 'b'])->map(fn (string $letra) => DispositivoConfianza::query()->create([
            'usuario_id' => $usuario->id, 'token_hash' => GestorSesiones::hash(str_repeat($letra, 64)), 'nombre' => 'Navegador',
            'ultimo_uso_at' => now(), 'expira_at' => now()->addDays(30),
        ]))->all();

        [$sesionActual, $sesionVieja] = collect([[$este, 's'], [$otro, 't']])->map(fn (array $par) => TokenSesion::query()->create([
            'usuario_id' => $usuario->id, 'dispositivo_id' => $par[0]->id, 'token_hash' => GestorSesiones::hash(str_repeat($par[1], 64)),
            'ultimo_uso_at' => now(), 'expira_at' => now()->addHour(),
        ]))->all();

        $peticion = Request::create('/mi-cuenta', 'POST');
        $peticion->cookies->set('crokis_sesion', str_repeat('s', 64));

        app(GestorCuenta::class)->cambiarPassword($usuario, UsuarioFactory::PASSWORD, 'OtraClave2026', $peticion);

        $this->assertNull($sesionActual->fresh()->revocado_at);
        $this->assertNotNull($sesionVieja->fresh()->revocado_at);
        $this->assertNull($este->fresh()->revocado_at);
        $this->assertNotNull($otro->fresh()->revocado_at);
    }

    public function test_reactivar_respeta_el_cupo_de_usuarios_del_plan(): void
    {
        Notification::fake();
        $plan = Plan::query()->create(['clave' => 'dos', 'nombre' => 'Dos', 'limite_usuarios' => 2]);
        $taller = $this->crearTaller(plan: $plan);
        $duenio = $this->duenoDe($taller);
        $equipo = app(GestorEquipoTaller::class);

        $primero = $this->crearMiembro($taller, ClaveRol::Ventas);
        $membresia = $taller->membresias()->where('usuario_id', $primero->id)->sole();

        // Desactivar libera el lugar, invitar lo ocupa, y reactivar ya no cabe.
        $equipo->desactivar($membresia, $duenio);
        app(GestorInvitaciones::class)->invitarATaller($taller, 'reemplazo@taller.gt', Rol::porClave(ClaveRol::Ventas), $duenio);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Tu plan permite hasta 2 usuarios');

        $equipo->reactivar($membresia->fresh(), $duenio);
    }

    public function test_nadie_gestiona_membresias_de_un_taller_que_no_es_el_suyo(): void
    {
        $propio = $this->crearTaller();
        $ajeno = $this->crearTaller();
        $victima = $this->crearMiembro($ajeno, ClaveRol::Ventas);
        $membresia = $ajeno->membresias()->where('usuario_id', $victima->id)->sole();
        $equipo = app(GestorEquipoTaller::class);

        foreach ([
            fn () => $equipo->cambiarRol($membresia, Rol::porClave(ClaveRol::Operario), $this->duenoDe($propio)),
            fn () => $equipo->desactivar($membresia, $this->duenoDe($propio)),
        ] as $intento) {
            try {
                $intento();
                $this->fail('Se permitió tocar una membresía de otro taller.');
            } catch (ValidationException) {
                $this->assertSame(EstadoMembresia::Activo, $membresia->fresh()->estado);
            }
        }
    }

    public function test_un_parametro_de_correo_malformado_no_rompe_la_pagina(): void
    {
        $this->get('/restablecer/cualquier-token?correo[]=a')->assertOk()->assertViewHas('paso', 'invalido');
    }

    public function test_la_bitacora_tampoco_se_puede_vaciar(): void
    {
        try {
            DB::transaction(fn () => DB::statement('TRUNCATE auditoria.registros'));
            $this->fail('La base aceptó un TRUNCATE sobre la bitácora.');
        } catch (QueryException $excepcion) {
            $this->assertStringContainsString('solo inserción', $excepcion->getMessage());
        }
    }

    /**
     * Invita a un correo y devuelve el token que viajó en el enlace.
     */
    private function invitar($taller, string $correo, ClaveRol $rol, Usuario $invitador): string
    {
        Notification::fake();

        $invitacion = app(GestorInvitaciones::class)->invitarATaller($taller, $correo, Rol::porClave($rol), $invitador);
        $token = null;

        Notification::assertSentTo($invitacion->usuario, InvitacionEnviada::class, function (InvitacionEnviada $aviso, array $canales, Usuario $destino) use (&$token): bool {
            $token = basename((string) $aviso->toMail($destino)->actionUrl);

            return true;
        });

        return $token;
    }
}
