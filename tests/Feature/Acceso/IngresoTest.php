<?php

namespace Tests\Feature\Acceso;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Models\Seguridad\CodigoVerificacion;
use App\Models\Seguridad\DispositivoConfianza;
use App\Models\Seguridad\TokenSesion;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\CodigoDeVerificacion;
use App\Services\Acceso\GestorSesiones;
use Database\Factories\Seguridad\UsuarioFactory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class IngresoTest extends TestCase
{
    private const COOKIE_SESION = 'crokis_sesion';

    private const COOKIE_DISPOSITIVO = 'crokis_dispositivo';

    public function test_la_pantalla_de_ingreso_carga_con_cabeceras_de_seguridad(): void
    {
        $this->get('/ingresar')
            ->assertOk()
            ->assertSee('Iniciá sesión')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_un_visitante_va_al_ingreso(): void
    {
        $this->get('/')->assertRedirect('/ingresar');
        $this->get('/admin')->assertRedirect('/ingresar');
    }

    public function test_el_error_es_el_mismo_exista_o_no_el_correo(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());

        $conocido = $this->post('/ingresar', ['correo' => $usuario->correo, 'password' => 'Incorrecta123']);
        $desconocido = $this->post('/ingresar', ['correo' => 'nadie@ejemplo.com', 'password' => 'Incorrecta123']);

        foreach ([$conocido, $desconocido] as $respuesta) {
            $respuesta->assertRedirect('/ingresar')->assertSessionHasErrors(['credenciales' => 'Correo o contraseña incorrectos']);
        }

        $this->assertGuest();
    }

    public function test_un_dispositivo_nuevo_pide_el_codigo_antes_de_entrar(): void
    {
        Notification::fake();
        $usuario = $this->duenoDe($this->crearTaller());

        $this->post('/ingresar', ['correo' => $usuario->correo, 'password' => UsuarioFactory::PASSWORD])
            ->assertRedirect('/verificar')
            ->assertCookieMissing(self::COOKIE_SESION);

        Notification::assertSentTo($usuario, CodigoDeVerificacion::class);
        $this->assertSame(0, TokenSesion::query()->count());
        $this->get('/')->assertRedirect('/ingresar');
    }

    public function test_el_codigo_correcto_abre_la_sesion_y_confia_en_el_dispositivo(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());
        $codigo = $this->ingresarYCapturarCodigo($usuario);

        $respuesta = $this->post('/verificar', ['codigo' => $codigo])
            ->assertRedirect('/')
            ->assertCookie(self::COOKIE_SESION)
            ->assertCookie(self::COOKIE_DISPOSITIVO);

        // La base guarda el hash del token, nunca el token.
        $plano = $respuesta->getCookie(self::COOKIE_SESION)->getValue();
        $token = TokenSesion::query()->sole();

        $this->assertSame(GestorSesiones::hash($plano), $token->token_hash);
        $this->assertNotSame($plano, $token->token_hash);
        $this->assertSame(1, DispositivoConfianza::query()->where('usuario_id', $usuario->id)->count());
        $this->assertNotNull(CodigoVerificacion::query()->sole()->consumido_at);

        $this->conCookiesDe($respuesta)->get('/')->assertOk();
    }

    public function test_un_codigo_incorrecto_no_abre_la_sesion_y_se_agota_a_los_cinco_intentos(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());
        $codigo = $this->ingresarYCapturarCodigo($usuario);
        $malo = $codigo === '000000' ? '111111' : '000000';

        foreach (range(1, 4) as $intento) {
            $this->post('/verificar', ['codigo' => $malo])->assertRedirect('/verificar')->assertSessionHasErrors('codigo');
        }

        // Al quinto fallo el código muere, aunque después se escriba el correcto.
        $this->post('/verificar', ['codigo' => $malo])->assertRedirect('/ingresar');
        $this->post('/verificar', ['codigo' => $codigo])->assertRedirect('/ingresar');

        $this->assertSame(0, TokenSesion::query()->count());
    }

    public function test_un_dispositivo_de_confianza_entra_sin_codigo(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());
        $primera = $this->post('/verificar', ['codigo' => $this->ingresarYCapturarCodigo($usuario)]);

        $this->post('/salir');
        Notification::fake();

        $this->withCookie(self::COOKIE_DISPOSITIVO, $primera->getCookie(self::COOKIE_DISPOSITIVO)->getValue())
            ->post('/ingresar', ['correo' => $usuario->correo, 'password' => UsuarioFactory::PASSWORD])
            ->assertRedirect('/')
            ->assertCookie(self::COOKIE_SESION);

        Notification::assertNothingSent();
    }

    public function test_el_dispositivo_de_confianza_de_otra_persona_no_sirve(): void
    {
        $taller = $this->crearTaller();
        $uno = $this->duenoDe($taller);
        $otro = $this->crearMiembro($taller, ClaveRol::Ventas);

        $respuesta = $this->post('/verificar', ['codigo' => $this->ingresarYCapturarCodigo($uno)]);
        $this->post('/salir');

        $this->withCookie(self::COOKIE_DISPOSITIVO, $respuesta->getCookie(self::COOKIE_DISPOSITIVO)->getValue())
            ->post('/ingresar', ['correo' => $otro->correo, 'password' => UsuarioFactory::PASSWORD])
            ->assertRedirect('/verificar');
    }

    public function test_cinco_fallos_bloquean_el_ingreso_incluso_con_la_contrasena_correcta(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());

        foreach (range(1, 5) as $intento) {
            $this->post('/ingresar', ['correo' => $usuario->correo, 'password' => 'Incorrecta123']);
        }

        $this->post('/ingresar', ['correo' => $usuario->correo, 'password' => UsuarioFactory::PASSWORD])
            ->assertRedirect('/ingresar')
            ->assertSessionHas('acceso.bloqueo', fn (array $bloqueo): bool => $bloqueo['correo'] === $usuario->correo
                && $bloqueo['hasta'] > now()->getTimestamp());

        $this->get('/ingresar')->assertSee('Demasiados intentos');
    }

    public function test_cerrar_sesion_revoca_el_token_en_el_servidor(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());
        $respuesta = $this->post('/verificar', ['codigo' => $this->ingresarYCapturarCodigo($usuario)]);

        $this->conCookiesDe($respuesta)->post('/salir')->assertRedirect('/ingresar');

        $this->assertNotNull(TokenSesion::query()->sole()->revocado_at);

        // La cookie vieja ya no sirve, aunque alguien la haya copiado.
        $this->conCookiesDe($respuesta)->get('/')->assertRedirect('/ingresar');
    }

    public function test_un_token_revocado_o_vencido_no_autentica(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());
        $respuesta = $this->post('/verificar', ['codigo' => $this->ingresarYCapturarCodigo($usuario)]);
        $token = TokenSesion::query()->sole();

        $token->forceFill(['ultimo_uso_at' => now()->subHours(3)])->save();
        $this->reiniciarGuard();
        $this->conCookiesDe($respuesta)->get('/')->assertRedirect('/ingresar');

        $token->forceFill(['ultimo_uso_at' => now(), 'expira_at' => now()->subMinute()])->save();
        $this->reiniciarGuard();
        $this->conCookiesDe($respuesta)->get('/')->assertRedirect('/ingresar');
    }

    public function test_una_cuenta_desactivada_o_sin_taller_activo_no_entra(): void
    {
        $taller = $this->crearTaller();
        $desactivada = Usuario::factory()->desactivado()->create();
        $sinTaller = $this->crearMiembro($taller, ClaveRol::Operario, EstadoMembresia::Desactivado);

        foreach ([$desactivada, $sinTaller] as $usuario) {
            $this->post('/ingresar', ['correo' => $usuario->correo, 'password' => UsuarioFactory::PASSWORD])
                ->assertRedirect('/ingresar')
                ->assertSessionHasErrors('credenciales');
        }
    }

    public function test_el_equipo_interno_va_al_panel_admin_y_no_ve_el_workspace(): void
    {
        $interno = $this->crearInterno();
        $respuesta = $this->post('/verificar', ['codigo' => $this->ingresarYCapturarCodigo($interno)])
            ->assertRedirect('/admin');

        $this->conCookiesDe($respuesta)->get('/admin')->assertOk();
        $this->conCookiesDe($respuesta)->get('/')->assertNotFound();
    }

    public function test_quien_tiene_varios_talleres_elige_con_cual_trabajar(): void
    {
        $uno = $this->crearTaller(['nombre' => 'Taller Uno']);
        $dos = $this->crearTaller(['nombre' => 'Taller Dos']);
        $ajeno = $this->crearTaller(['nombre' => 'Taller Ajeno']);

        $usuario = $this->crearMiembro($uno, ClaveRol::Ventas);
        $this->crearMiembro($dos, ClaveRol::Operario, usuario: $usuario);

        $respuesta = $this->post('/verificar', ['codigo' => $this->ingresarYCapturarCodigo($usuario)])
            ->assertRedirect('/talleres');

        $this->conCookiesDe($respuesta)->get('/talleres')
            ->assertOk()
            ->assertSee('Taller Uno')
            ->assertSee('Taller Dos')
            ->assertDontSee('Taller Ajeno');

        // No puede elegir un taller al que no pertenece.
        $this->conCookiesDe($respuesta)->post('/talleres', ['taller' => $ajeno->uuid])->assertNotFound();
        $this->conCookiesDe($respuesta)->post('/talleres', ['taller' => $dos->uuid])->assertRedirect('/');
    }

    // --- Ayudas -------------------------------------------------------------

    /**
     * Hace el paso de la contraseña y devuelve el código que se habría enviado por correo.
     */
    private function ingresarYCapturarCodigo(Usuario $usuario): string
    {
        Notification::fake();

        $this->post('/ingresar', ['correo' => $usuario->correo, 'password' => UsuarioFactory::PASSWORD])
            ->assertRedirect('/verificar');

        $codigo = null;

        Notification::assertSentTo($usuario, CodigoDeVerificacion::class, function (CodigoDeVerificacion $aviso) use (&$codigo, $usuario): bool {
            preg_match('/\*\*(\d{6})\*\*/', implode(' ', $aviso->toMail($usuario)->introLines), $partes);
            $codigo = $partes[1] ?? null;

            return true;
        });

        $this->assertNotNull($codigo);

        return $codigo;
    }

    /**
     * Las pruebas no llevan cookies de una petición a la siguiente: se pasan a mano.
     */
    private function conCookiesDe(TestResponse $respuesta): static
    {
        $this->reiniciarGuard();

        foreach ([self::COOKIE_SESION, self::COOKIE_DISPOSITIVO] as $nombre) {
            $cookie = $respuesta->getCookie($nombre);

            if ($cookie !== null) {
                $this->withCookie($nombre, $cookie->getValue());
            }
        }

        return $this;
    }

    /**
     * En producción cada petición estrena aplicación; en las pruebas hay que
     * olvidar a mano la persona que resolvió la petición anterior.
     */
    private function reiniciarGuard(): void
    {
        $this->app['auth']->forgetGuards();
    }
}
