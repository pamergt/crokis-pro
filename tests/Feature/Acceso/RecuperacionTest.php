<?php

namespace Tests\Feature\Acceso;

use App\Models\Seguridad\DispositivoConfianza;
use App\Models\Seguridad\TokenSesion;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\RestablecerPassword;
use App\Services\Acceso\GestorSesiones;
use Database\Factories\Seguridad\UsuarioFactory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecuperacionTest extends TestCase
{
    private const NUEVA = 'Renovada2026';

    public function test_la_pantalla_pide_el_correo_con_el_marco_de_acceso(): void
    {
        $this->get('/recuperar')
            ->assertOk()
            ->assertSee('¿Olvidaste tu contraseña?')
            ->assertSee('Recuperá tu acceso en un par de pasos.')
            ->assertSee('Enviar enlace')
            ->assertSee('Volver a iniciar sesión');
    }

    public function test_un_correo_mal_escrito_se_rechaza_en_el_campo(): void
    {
        $this->from('/recuperar')->post('/recuperar', ['correo' => 'no-es-un-correo'])
            ->assertRedirect('/recuperar')
            ->assertSessionHasErrors(['correo' => 'Escribí un correo válido, por ejemplo nombre@taller.com']);
    }

    public function test_la_respuesta_es_identica_exista_o_no_el_correo(): void
    {
        Notification::fake();
        $usuario = $this->duenoDe($this->crearTaller());

        $paginas = [];

        foreach ([$usuario->correo, 'nadie@ejemplo.com'] as $correo) {
            $this->post('/recuperar', ['correo' => $correo])->assertRedirect('/recuperar/enviado');

            $respuesta = $this->get('/recuperar/enviado')
                ->assertOk()
                ->assertSee('Revisá tu correo')
                ->assertSee('Si el correo está registrado, te enviamos un enlace para restablecer tu contraseña.');

            // Lo único que cambia entre una y otra es el correo que se reenvía.
            $paginas[] = str_replace($correo, '', $this->cuerpoDe($respuesta->getContent()));
        }

        $this->assertSame($paginas[0], $paginas[1]);

        // Solo la cuenta que existe recibió el enlace.
        Notification::assertSentToTimes($usuario, RestablecerPassword::class, 1);
        Notification::assertCount(1);
    }

    public function test_reenviar_vuelve_a_pedir_el_enlace_para_el_mismo_correo(): void
    {
        Notification::fake();
        $usuario = $this->duenoDe($this->crearTaller());

        $this->post('/recuperar', ['correo' => $usuario->correo]);

        $this->get('/recuperar/enviado')
            ->assertSee('Reenviar enlace')
            ->assertSee('Reenviar en')
            ->assertSee('name="correo" value="'.$usuario->correo.'"', escape: false);

        // Sin haber pedido un enlace no hay nada que mostrar.
        $this->flushSession();
        $this->get('/recuperar/enviado')->assertRedirect('/recuperar');
    }

    public function test_una_cuenta_desactivada_o_sin_activar_no_recibe_enlace(): void
    {
        Notification::fake();

        foreach ([Usuario::factory()->desactivado()->create(), Usuario::factory()->pendiente()->create()] as $usuario) {
            $this->post('/recuperar', ['correo' => $usuario->correo])->assertRedirect('/recuperar/enviado');
        }

        Notification::assertNothingSent();
    }

    public function test_el_flujo_completo_cambia_la_contrasena_y_cierra_sesiones_y_dispositivos(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());
        $this->abrirSesionConDispositivo($usuario);
        $enlace = $this->pedirEnlace($usuario);

        $this->get($enlace)
            ->assertOk()
            ->assertSee('Creá una nueva contraseña')
            ->assertSee('Al menos 8 caracteres')
            ->assertSee('Una mayúscula')
            ->assertSee('Un número')
            ->assertSee('Guardar contraseña');

        $this->post('/restablecer', $this->datosDe($enlace, $usuario))->assertRedirect('/restablecer-listo');
        $this->get('/restablecer-listo')->assertOk()->assertSee('¡Contraseña actualizada!')->assertSee('Iniciar sesión');

        $usuario->refresh();
        $this->assertTrue(Hash::check(self::NUEVA, $usuario->password));
        $this->assertFalse(Hash::check(UsuarioFactory::PASSWORD, $usuario->password));

        // No queda ninguna sesión ni dispositivo de confianza.
        $this->assertSame(0, TokenSesion::query()->where('usuario_id', $usuario->id)->whereNull('revocado_at')->count());
        $this->assertSame(GestorSesiones::MOTIVO_CAMBIO_PASSWORD, TokenSesion::query()->sole()->motivo_revocacion);
        $this->assertSame(0, DispositivoConfianza::query()->where('usuario_id', $usuario->id)->whereNull('revocado_at')->count());

        // Con la contraseña nueva se entra, pasando otra vez por el código.
        Notification::fake();
        $this->post('/ingresar', ['correo' => $usuario->correo, 'password' => self::NUEVA])->assertRedirect('/verificar');
    }

    public function test_el_enlace_sirve_una_sola_vez(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());
        $enlace = $this->pedirEnlace($usuario);

        $this->post('/restablecer', $this->datosDe($enlace, $usuario))->assertRedirect('/restablecer-listo');

        $this->get($enlace)->assertOk()->assertSee('Este enlace ya no es válido')->assertSee('Solicitar nuevo enlace');

        $this->post('/restablecer', $this->datosDe($enlace, $usuario, 'OtraClave2027'))
            ->assertOk()
            ->assertSee('Este enlace ya no es válido');

        $this->assertTrue(Hash::check(self::NUEVA, $usuario->refresh()->password));
    }

    public function test_un_enlace_inventado_o_de_otra_persona_no_sirve(): void
    {
        $taller = $this->crearTaller();
        $usuario = $this->duenoDe($taller);
        $otra = $this->crearMiembro($taller);
        $enlace = $this->pedirEnlace($usuario);

        $this->get('/restablecer/'.Str::random(64).'?correo='.urlencode($usuario->correo))
            ->assertOk()
            ->assertSee('Este enlace ya no es válido')
            ->assertDontSee('Guardar contraseña');

        // El token de una persona no abre la contraseña de otra.
        $this->post('/restablecer', $this->datosDe($enlace, $otra))->assertOk()->assertSee('Este enlace ya no es válido');

        $this->assertTrue(Hash::check(UsuarioFactory::PASSWORD, $otra->refresh()->password));
        $this->assertTrue(Hash::check(UsuarioFactory::PASSWORD, $usuario->refresh()->password));
    }

    public function test_una_contrasena_debil_o_sin_confirmar_se_rechaza(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());
        $enlace = $this->pedirEnlace($usuario);

        foreach (['corta1A', 'sinmayuscula2026', 'SinNumeroAlguno'] as $debil) {
            $this->from($enlace)->post('/restablecer', $this->datosDe($enlace, $usuario, $debil))
                ->assertRedirect($enlace)
                ->assertSessionHasErrors('password');
        }

        $this->from($enlace)
            ->post('/restablecer', ['password_confirmation' => 'Distinta2026'] + $this->datosDe($enlace, $usuario))
            ->assertSessionHasErrors(['password' => 'Las contraseñas no coinciden.']);

        // El aviso del servidor vuelve a la misma pantalla, y el enlace sigue sirviendo.
        $this->from($enlace)->post('/restablecer', $this->datosDe($enlace, $usuario, 'sinmayuscula2026'))->assertRedirect($enlace);
        $this->get($enlace)->assertSee('La contraseña debe tener al menos una mayúscula.')->assertSee('Creá una nueva contraseña');

        $this->assertTrue(Hash::check(UsuarioFactory::PASSWORD, $usuario->refresh()->password));
    }

    public function test_quien_ya_inicio_sesion_no_entra_a_recuperar(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());

        $this->entrarComo($usuario)->get('/recuperar')->assertRedirect('/');
    }

    // --- Ayudas -------------------------------------------------------------

    /**
     * Pide el enlace y devuelve la dirección que llegaría por correo.
     */
    private function pedirEnlace(Usuario $usuario): string
    {
        Notification::fake();

        $this->post('/recuperar', ['correo' => $usuario->correo])->assertRedirect('/recuperar/enviado');

        $enlace = null;

        Notification::assertSentTo($usuario, RestablecerPassword::class, function (RestablecerPassword $aviso) use (&$enlace, $usuario): bool {
            $enlace = $aviso->toMail($usuario)->actionUrl;

            return true;
        });

        $this->assertIsString($enlace);

        return $enlace;
    }

    /**
     * Lo que envía el formulario «Creá una nueva contraseña» abierto desde el enlace.
     *
     * @return array{token: string, correo: string, password: string, password_confirmation: string}
     */
    private function datosDe(string $enlace, Usuario $usuario, string $password = self::NUEVA): array
    {
        return [
            'token' => basename((string) parse_url($enlace, PHP_URL_PATH)),
            'correo' => $usuario->correo,
            'password' => $password,
            'password_confirmation' => $password,
        ];
    }

    /**
     * El cuerpo de la página sin los scripts de Livewire, que en las pruebas
     * solo se imprimen en la primera respuesta.
     */
    private function cuerpoDe(string $html): string
    {
        $cuerpo = Str::between($html, '<body', '</body>');

        return trim((string) preg_replace('/<!-- Livewire Scripts -->\s*<script[^>]*><\/script>/', '', $cuerpo));
    }

    private function abrirSesionConDispositivo(Usuario $usuario): void
    {
        $dispositivo = DispositivoConfianza::query()->create([
            'usuario_id' => $usuario->id,
            'token_hash' => GestorSesiones::hash(Str::random(64)),
            'nombre' => 'Chrome en Windows',
            'ultimo_uso_at' => now(),
            'expira_at' => now()->addDays(30),
        ]);

        TokenSesion::query()->create([
            'usuario_id' => $usuario->id,
            'dispositivo_id' => $dispositivo->id,
            'token_hash' => GestorSesiones::hash(Str::random(64)),
            'recordada' => false,
            'ultimo_uso_at' => now(),
            'expira_at' => now()->addHours(12),
        ]);
    }
}
