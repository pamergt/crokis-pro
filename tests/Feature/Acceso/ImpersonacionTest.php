<?php

namespace Tests\Feature\Acceso;

use App\Enums\ClaveRol;
use App\Enums\EstadoTaller;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\Notificacion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\TokenSesion;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorImpersonacion;
use App\Services\Acceso\GestorSesiones;
use App\Services\Auditoria\Bitacora;
use App\Services\Usuarios\GestorCuenta;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ImpersonacionTest extends TestCase
{
    private const COOKIE = 'crokis_sesion';

    private Taller $taller;

    private Usuario $dueno;

    private Usuario $soporte;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $this->dueno = $this->duenoDe($this->taller);
        $this->soporte = $this->crearInterno(ClaveRol::Soporte);

        // La pantalla de «Entrar como» vive en el panel admin; acá se usa una ruta de prueba
        // que llama al mismo servicio con la misma petición real (sesión y cookie incluidas).
        Route::middleware(['web', 'auth'])->post('/_prueba/entrar/{uuid}', function (Request $request, string $uuid, GestorImpersonacion $impersonacion) {
            $taller = Taller::query()->where('uuid', $uuid)->firstOrFail();

            return redirect()->to($impersonacion->iniciar($request->user(), $taller, (string) $request->input('motivo'), $request));
        });

        Route::middleware(['web', 'auth'])->post('/_prueba/registrar', function (Bitacora $bitacora) {
            $bitacora->registrar('taller', 'prueba.accion', 'Hizo algo');

            return response()->noContent();
        });
    }

    public function test_el_soporte_entra_como_el_dueno_con_una_sesion_propia_de_60_minutos(): void
    {
        $respuesta = $this->entrarComoSoporte('Revisar la carga de máquinas')->assertRedirect(route('taller.inicio'));

        $token = TokenSesion::query()->with('impersonador')->where('impersonador_id', $this->soporte->getKey())->sole();

        $this->assertSame($this->dueno->getKey(), $token->usuario_id);
        $this->assertSame($this->taller->getKey(), $token->impersonacion_taller_id);
        $this->assertSame('Revisar la carga de máquinas', $token->impersonacion_motivo);
        $this->assertTrue($token->esImpersonacion());
        $this->assertFalse($token->recordada);
        $this->assertEqualsWithDelta(60, now()->diffInMinutes($token->expira_at, false), 1);

        $cookie = $respuesta->getCookie(self::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertSame(0, $cookie->getExpiresTime(), 'La cookie muere al cerrar el navegador.');
        $this->assertTrue($cookie->isHttpOnly());
    }

    public function test_dentro_del_taller_se_ve_el_aviso_y_se_trabaja_con_el_dueno(): void
    {
        $respuesta = $this->entrarComoSoporte('Ayudar con un pedido');

        $this->conCookie($respuesta)->get(route('taller.inicio'))
            ->assertOk()
            ->assertSee('Modo soporte')
            ->assertSee($this->soporte->nombre)
            ->assertSee('Salir del taller')
            ->assertDontSee('Cambiar de taller');
    }

    public function test_queda_en_la_bitacora_y_el_dueno_recibe_un_aviso(): void
    {
        $this->entrarComoSoporte('Ayudar con un pedido');

        $registro = RegistroAuditoria::query()->where('evento', 'impersonacion.iniciada')->sole();
        $this->assertSame($this->soporte->getKey(), $registro->usuario_id);
        $this->assertSame($this->taller->getKey(), $registro->taller_id);
        $this->assertSame('Ayudar con un pedido', $registro->datos['motivo']);

        $aviso = Notificacion::query()->where('usuario_id', $this->dueno->getKey())->where('tipo', 'acceso.impersonacion')->sole();
        $this->assertStringContainsString($this->soporte->nombre, $aviso->titulo);
        $this->assertStringContainsString('Ayudar con un pedido', $aviso->titulo);
    }

    public function test_lo_que_se_hace_dentro_queda_a_nombre_de_quien_del_equipo_esta_detras(): void
    {
        $respuesta = $this->entrarComoSoporte('Ayudar con un pedido');

        $this->conCookie($respuesta)->post('/_prueba/registrar')->assertNoContent();

        $registro = RegistroAuditoria::query()->where('evento', 'prueba.accion')->sole();
        $this->assertSame($this->soporte->getKey(), $registro->usuario_id);
        $this->assertSame($this->soporte->nombre, $registro->actor_nombre);
        $this->assertSame($this->dueno->nombre, $registro->datos['impersonando']);
    }

    public function test_exige_permiso_motivo_y_un_taller_que_pueda_recibirlo(): void
    {
        $gestor = $this->app->make(GestorImpersonacion::class);
        $peticion = fn (): Request => Request::create('/');

        try {
            $gestor->iniciar($this->dueno, $this->taller, 'Quiero mirar', $peticion());
            $this->fail('Una persona de taller no puede entrar como otro taller.');
        } catch (AuthorizationException) {
            $this->assertSame(0, TokenSesion::query()->whereNotNull('impersonador_id')->count());
        }

        $this->actingAs($this->soporte);
        $this->assertSame(['motivo'], $this->camposInvalidos(fn () => $gestor->iniciar($this->soporte, $this->taller, '  ', $peticion())));
        $this->assertSame(['motivo'], $this->camposInvalidos(fn () => $gestor->iniciar($this->soporte, $this->taller, str_repeat('a', 201), $peticion())));

        $suspendido = $this->crearTaller(['estado' => EstadoTaller::Suspendido]);
        $this->assertSame(['taller'], $this->camposInvalidos(fn () => $gestor->iniciar($this->soporte, $suspendido, 'Revisar', $peticion())));

        $sinDueno = $this->crearTaller();
        $this->duenoDe($sinDueno)->forceFill(['estado' => 'desactivado'])->save();
        $this->assertSame(['taller'], $this->camposInvalidos(fn () => $gestor->iniciar($this->soporte, $sinDueno, 'Revisar', $peticion())));

        $this->assertSame(0, TokenSesion::query()->whereNotNull('impersonador_id')->count());
    }

    public function test_la_sesion_vence_a_los_60_minutos_aunque_se_use(): void
    {
        $respuesta = $this->entrarComoSoporte('Ayudar con un pedido');

        // Dos horas sin uso no la cierran por inactividad: el vencimiento es el duro.
        TokenSesion::query()->whereNotNull('impersonador_id')->update(['ultimo_uso_at' => now()->subHours(3)]);
        $this->conCookie($respuesta)->get(route('taller.inicio'))->assertOk();

        TokenSesion::query()->whereNotNull('impersonador_id')->update(['expira_at' => now()->subMinute()]);
        $this->conCookie($respuesta)->get(route('taller.inicio'))->assertRedirect(route('acceso.ingresar'));
    }

    public function test_deja_de_valer_si_quien_la_inicio_se_desactiva(): void
    {
        $respuesta = $this->entrarComoSoporte('Ayudar con un pedido');

        $this->soporte->forceFill(['estado' => 'desactivado'])->save();

        $this->conCookie($respuesta)->get(route('taller.inicio'))->assertRedirect(route('acceso.ingresar'));
    }

    public function test_no_se_puede_cambiar_credenciales_ni_al_equipo_mientras_se_esta_dentro(): void
    {
        $respuesta = $this->entrarComoSoporte('Ayudar con un pedido');
        $peticion = Request::create('/', cookies: [self::COOKIE => $respuesta->getCookie(self::COOKIE)->getValue()]);
        $this->app->instance('request', $peticion);

        $this->assertNotNull($this->app->make(GestorSesiones::class)->impersonadorDe($peticion));

        $cuenta = $this->app->make(GestorCuenta::class);
        $this->assertSame(['impersonacion'], $this->camposInvalidos(fn () => $cuenta->cambiarPassword($this->dueno, 'Cualquiera123', 'NuevaClave123', $peticion)));
        $this->assertSame(['impersonacion'], $this->camposInvalidos(fn () => $cuenta->solicitarCambioDeCorreo($this->dueno, 'otro@ejemplo.com')));
    }

    public function test_dentro_del_taller_no_se_exportan_datos_en_masa(): void
    {
        $this->taller->suscripcionVigente()->with('plan')->firstOrFail()->plan->forceFill(['incluye_reportes' => true])->save();

        // El dueño sí exporta; el soporte, mientras está dentro, no.
        $this->entrarComo($this->dueno, $this->taller)->get(route('taller.reportes.exportar'))->assertOk();
        $this->app['auth']->forgetGuards();

        $respuesta = $this->entrarComoSoporte('Ayudar con un reporte');

        $this->conCookie($respuesta)->get(route('taller.reportes.exportar'))->assertForbidden();
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'reportes.exportado')->count(), 'solo quedó la exportación del dueño');
    }

    public function test_lo_que_hace_el_soporte_no_cuenta_como_actividad_del_taller(): void
    {
        $this->assertNull($this->taller->refresh()->ultima_actividad_at);

        $respuesta = $this->entrarComoSoporte('Ayudar con un pedido');
        $this->conCookie($respuesta)->get(route('taller.inicio'))->assertOk();

        $this->assertNull($this->taller->refresh()->ultima_actividad_at);
    }

    public function test_el_taller_lo_fija_el_token_aunque_el_dueno_tenga_otros(): void
    {
        $otro = $this->crearTaller(['nombre' => 'Otro Taller']);
        $this->crearMiembro($otro, ClaveRol::Dueno, usuario: $this->dueno);

        $respuesta = $this->entrarComoSoporte('Ayudar con un pedido');
        $conCookie = fn (): static => $this->conCookie($respuesta);

        $conCookie()->get(route('taller.inicio'))->assertOk()->assertSee('Mono Branding')->assertDontSee('Otro Taller');

        // Elegir otro taller no sirve: la pantalla de selección ni se muestra.
        $conCookie()->get(route('acceso.talleres'))->assertRedirect(route('taller.inicio'));
        $conCookie()->post(route('acceso.talleres'), ['taller' => $otro->uuid])->assertRedirect(route('taller.inicio'));
        $conCookie()->get(route('taller.inicio'))->assertOk()->assertSee('Mono Branding')->assertDontSee('Otro Taller');
    }

    public function test_salir_cierra_la_sesion_del_taller_y_devuelve_al_equipo_a_su_panel(): void
    {
        $respuesta = $this->entrarComoSoporte('Ayudar con un pedido');

        $salida = $this->conCookie($respuesta)->post(route('acceso.impersonacion.terminar'));

        $salida->assertRedirect();
        $this->assertNotNull(TokenSesion::query()->whereNotNull('impersonador_id')->sole()->revocado_at);

        // La cookie del taller ya no sirve…
        $this->conCookie($respuesta)->get(route('taller.inicio'))->assertRedirect(route('acceso.ingresar'));

        // …y quien estaba detrás vuelve a su panel con una sesión propia nueva, sin pedir código otra vez.
        $nueva = $salida->getCookie(self::COOKIE);
        $this->assertNotNull($nueva);
        $this->assertNotSame($respuesta->getCookie(self::COOKIE)->getValue(), $nueva->getValue());
        $this->assertSame(
            1,
            TokenSesion::query()->where('usuario_id', $this->soporte->getKey())->whereNull('impersonador_id')->whereNull('revocado_at')->count(),
        );

        $this->conCookie($salida)->get('/admin')->assertOk();

        $registro = RegistroAuditoria::query()->where('evento', 'impersonacion.terminada')->sole();
        $this->assertSame($this->soporte->getKey(), $registro->usuario_id);
        $this->assertSame($this->taller->getKey(), $registro->taller_id);
    }

    public function test_salir_sin_estar_dentro_de_un_taller_no_hace_nada(): void
    {
        $this->entrarComo($this->dueno)
            ->post(route('acceso.impersonacion.terminar'))
            ->assertRedirect(route('taller.inicio'));

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'impersonacion.terminada')->count());
    }

    /**
     * El soporte —ya autenticado— entra como el taller.
     */
    private function entrarComoSoporte(string $motivo): TestResponse
    {
        $this->actingAs($this->soporte);

        $respuesta = $this->post('/_prueba/entrar/'.$this->taller->uuid, ['motivo' => $motivo]);

        $this->app['auth']->forgetGuards();

        return $respuesta;
    }

    /**
     * Las pruebas no llevan la cookie de una petición a la siguiente: se pasa a mano.
     */
    private function conCookie(TestResponse $respuesta): static
    {
        $this->app['auth']->forgetGuards();
        $cookie = $respuesta->getCookie(self::COOKIE);

        return $cookie === null ? $this : $this->withCookie(self::COOKIE, $cookie->getValue());
    }

    /**
     * @return list<string> los campos con error de validación que lanza la acción
     */
    private function camposInvalidos(callable $accion): array
    {
        try {
            $accion();
        } catch (ValidationException $e) {
            return array_keys($e->errors());
        }

        $this->fail('Se esperaba un error de validación.');
    }
}
