<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Livewire\Taller\MiCuenta\Avisos;
use App\Livewire\Taller\MiCuenta\Perfil;
use App\Livewire\Taller\MiCuenta\Seguridad;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\PreferenciaNotificacion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\TokenSesion;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\ConfirmarCorreoNuevo;
use App\Notifications\Acceso\CorreoDeAccesoCambiado;
use App\Services\Acceso\GestorSesiones;
use App\Services\Comunicacion\Notificador;
use App\Services\Usuarios\GestorCuenta;
use Database\Factories\Seguridad\UsuarioFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MiCuentaTest extends TestCase
{
    private const COOKIE_SESION = 'crokis_sesion';

    private const NUEVA = 'Serigrafia2027!';

    // --- Quién entra ---------------------------------------------------------

    /**
     * @return array<string, array{ClaveRol, string}>
     */
    public static function rolesDeTaller(): array
    {
        return [
            'dueño' => [ClaveRol::Dueno, 'Dueño / Admin'],
            'gerente' => [ClaveRol::Gerente, 'Gerente / Producción'],
            'ventas' => [ClaveRol::Ventas, 'Ventas / Recepción'],
            'operario' => [ClaveRol::Operario, 'Operario'],
        ];
    }

    #[DataProvider('rolesDeTaller')]
    public function test_cualquier_rol_del_taller_entra_a_su_cuenta(ClaveRol $rol, string $nombreDelRol): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $usuario = $this->crearMiembro($taller, $rol)->refresh();

        $this->entrarComo($usuario)->get('/mi-cuenta')
            ->assertOk()
            ->assertSee('Tus datos, tu seguridad y cómo querés que te avisemos')
            ->assertSee('Datos personales')
            ->assertSee($usuario->correo)
            ->assertSee('Tu rol en Mono Branding')
            ->assertSee($nombreDelRol)
            ->assertSee('El rol lo cambia un administrador desde Configuración del taller.');

        $this->get('/mi-cuenta/seguridad')->assertOk()->assertSee('Cambiar contraseña')->assertSee('Un símbolo');
        $this->get('/mi-cuenta/avisos')->assertOk()->assertSee('Qué te avisamos y por dónde');
    }

    public function test_el_rol_que_se_muestra_es_el_del_taller_en_el_que_trabaja(): void
    {
        $uno = $this->crearTaller(['nombre' => 'Serigrafía El Quetzal']);
        $otro = $this->crearTaller(['nombre' => 'Bordados La Antigua']);
        $usuario = $this->crearMiembro($uno, ClaveRol::Gerente)->refresh();
        $this->crearMiembro($otro, ClaveRol::Operario, usuario: $usuario);

        $this->entrarComo($usuario, $otro)->get('/mi-cuenta')
            ->assertOk()
            ->assertSee('Tu rol en Bordados La Antigua')
            ->assertSee('Operario')
            ->assertDontSee('Serigrafía El Quetzal')
            ->assertDontSee('Gerente / Producción');
    }

    public function test_quien_no_es_del_taller_no_entra(): void
    {
        $this->get('/mi-cuenta')->assertRedirect('/ingresar');

        // Una persona del equipo interno no ve el workspace: 404, sin confirmar que la ruta existe.
        foreach ([ClaveRol::SuperAdmin, ClaveRol::Soporte] as $rol) {
            $this->entrarComo($this->crearInterno($rol))->get('/mi-cuenta')->assertNotFound();
            $this->get('/mi-cuenta/seguridad')->assertNotFound();
        }
    }

    public function test_una_seccion_que_no_existe_da_404(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());

        $this->entrarComo($usuario)->get('/mi-cuenta/facturacion')->assertNotFound();
    }

    // --- Perfil personal -------------------------------------------------------

    public function test_el_perfil_se_ve_de_solo_lectura_hasta_tocar_editar(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();
        $nombre = $usuario->nombre;

        $pantalla = Livewire::test(Perfil::class)
            ->assertSet('editando', false)
            ->assertSee('Tocá Editar para cambiar tus datos.')
            ->set('nombre', 'Otro Nombre')
            ->call('guardar');

        $this->assertSame($nombre, $usuario->fresh()->nombre);

        // El modo no se puede forzar desde el navegador: solo lo cambian las acciones.
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $pantalla->set('editando', true);
    }

    public function test_actualizar_los_datos_valida_y_persiste(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();

        Livewire::test(Perfil::class)
            ->call('editar')
            ->assertSee('Estás editando tu cuenta. Guardá para aplicar los cambios.')
            ->set('nombre', '  Marta   Cifuentes de León ')
            ->set('telefono', '+502 5548-2210')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.cuenta'));

        $usuario->refresh();

        $this->assertSame('Marta Cifuentes de León', $usuario->nombre);
        $this->assertSame('5548 2210', $usuario->telefono);
        $this->assertSame(0, RegistroAuditoria::query()->count());
    }

    public function test_los_datos_invalidos_se_marcan_y_no_se_guardan(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();
        $antes = $usuario->only(['nombre', 'telefono', 'correo']);

        Livewire::test(Perfil::class)
            ->call('editar')
            ->set('nombre', ' ')
            ->set('telefono', '5548 22')
            ->set('correo', 'no-es-un-correo')
            ->call('guardar')
            ->assertHasErrors(['nombre', 'telefono', 'correo'])
            ->assertSet('editando', true)
            ->assertSee('Revisá lo marcado en rojo: no pudimos guardar tus cambios.')
            ->assertSee('Poné un teléfono de 8 dígitos.')
            ->assertSee('Corregí lo marcado en rojo y volvé a guardar.');

        $this->assertSame($antes, $usuario->fresh()->only(['nombre', 'telefono', 'correo']));
    }

    public function test_el_telefono_es_opcional_y_cancelar_descarta_los_cambios(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();
        $usuario->update(['telefono' => '2245 8890']);

        Livewire::test(Perfil::class)
            ->call('editar')
            ->set('nombre', 'No Se Guarda')
            ->call('cancelar')
            ->assertSet('editando', false)
            ->assertSet('nombre', $usuario->nombre)
            ->call('editar')
            ->set('telefono', '')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertNull($usuario->fresh()->telefono);
        $this->assertNotSame('No Se Guarda', $usuario->fresh()->nombre);
    }

    public function test_cambiar_el_correo_no_lo_cambia_hasta_confirmar_el_enlace_del_buzon_nuevo(): void
    {
        Notification::fake();
        [$taller, $usuario] = $this->tallerConPersona();
        $anterior = $usuario->correo;

        Livewire::test(Perfil::class)
            ->call('editar')
            ->set('correo', '  Marta.Nueva@MonoBranding.GT ')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', false)
            // Sigue mostrando el correo vigente, con el aviso del pendiente.
            ->assertSet('correo', $anterior)
            ->assertSee('Te enviamos un enlace a marta.nueva@monobranding.gt');

        $this->assertSame($anterior, $usuario->fresh()->correo);

        // El enlace va al buzón nuevo, no al de siempre.
        $token = null;
        Notification::assertSentOnDemand(ConfirmarCorreoNuevo::class, function (ConfirmarCorreoNuevo $aviso, array $canales, object $destino) use (&$token): bool {
            $token = basename((string) $aviso->toMail($destino)->actionUrl);

            return $destino->routes['mail'] === 'marta.nueva@monobranding.gt';
        });

        // Un enlace inventado no cambia nada.
        $this->get('/correo/confirmar/'.str_repeat('x', 64))->assertRedirect();
        $this->assertSame($anterior, $usuario->fresh()->correo);

        $this->get("/correo/confirmar/{$token}")->assertRedirect()->assertSessionHas('estado');
        $this->assertSame('marta.nueva@monobranding.gt', $usuario->fresh()->correo);

        // Queda en la bitácora y el buzón anterior se entera.
        $registro = RegistroAuditoria::query()->where('evento', 'acceso.correo_cambiado')->sole();
        $this->assertSame(['antes' => $anterior, 'despues' => 'marta.nueva@monobranding.gt'], $registro->datos);
        $this->assertSame($usuario->id, $registro->usuario_id);

        Notification::assertSentOnDemand(CorreoDeAccesoCambiado::class, fn ($aviso, array $canales, object $destino): bool => $destino->routes['mail'] === $anterior);

        // El enlace sirve una sola vez.
        $usuario->refresh()->forceFill(['correo' => $anterior])->save();
        $this->get("/correo/confirmar/{$token}")->assertRedirect();
        $this->assertSame($anterior, $usuario->fresh()->correo);
    }

    public function test_el_enlace_de_cambio_de_correo_no_sirve_si_alguien_tomo_ese_correo_mientras_tanto(): void
    {
        Notification::fake();
        [, $usuario] = $this->tallerConPersona();
        $anterior = $usuario->correo;

        $cambio = app(GestorCuenta::class)->solicitarCambioDeCorreo($usuario, 'disputado@taller.gt');
        Usuario::factory()->create(['correo' => 'disputado@taller.gt']);

        $token = null;
        Notification::assertSentOnDemand(ConfirmarCorreoNuevo::class, function (ConfirmarCorreoNuevo $aviso, array $canales, object $destino) use (&$token): bool {
            $token = basename((string) $aviso->toMail($destino)->actionUrl);

            return true;
        });

        $this->assertNull(app(GestorCuenta::class)->confirmarCambioDeCorreo($token));
        $this->assertSame($anterior, $usuario->fresh()->correo);
        $this->assertNull($cambio->fresh()->confirmado_at);
    }

    public function test_no_se_puede_tomar_el_correo_de_otra_cuenta(): void
    {
        $deOtroTaller = $this->duenoDe($this->crearTaller());
        $eliminada = Usuario::factory()->create();
        $eliminada->delete();

        [$taller, $usuario] = $this->tallerConPersona();
        $companero = $this->crearMiembro($taller, ClaveRol::Operario);
        $anterior = $usuario->correo;

        foreach ([$companero, $deOtroTaller, $eliminada] as $ajena) {
            Livewire::test(Perfil::class)
                ->call('editar')
                ->set('correo', Str::upper($ajena->correo))
                ->call('guardar')
                ->assertHasErrors(['correo' => 'unique'])
                ->assertSee('Ese correo ya lo usa otra cuenta.');
        }

        $this->assertSame($anterior, $usuario->fresh()->correo);
        $this->assertSame(0, RegistroAuditoria::query()->count());
    }

    public function test_la_foto_se_guarda_en_el_disco_publico_y_reemplaza_a_la_anterior(): void
    {
        Storage::fake('public');
        [$taller, $usuario] = $this->tallerConPersona();

        Livewire::test(Perfil::class)
            ->call('editar')
            ->set('foto', UploadedFile::fake()->image('yo.jpg', 400, 300))
            ->assertHasNoErrors()
            ->call('guardar')
            ->assertHasNoErrors();

        $primera = $usuario->fresh()->foto_ruta;

        $this->assertStringStartsWith("usuarios/{$usuario->uuid}/", $primera);
        $this->assertStringEndsWith('.jpg', $primera);
        Storage::disk('public')->assertExists($primera);

        Livewire::test(Perfil::class)
            ->call('editar')
            ->set('foto', UploadedFile::fake()->image('otra.png', 200, 200))
            ->call('guardar')
            ->assertHasNoErrors();

        $segunda = $usuario->fresh()->foto_ruta;

        $this->assertNotSame($primera, $segunda);
        Storage::disk('public')->assertMissing($primera);
        Storage::disk('public')->assertExists($segunda);

        Livewire::test(Perfil::class)
            ->call('editar')
            ->call('quitarFoto')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertNull($usuario->fresh()->foto_ruta);
        Storage::disk('public')->assertMissing($segunda);
    }

    public function test_una_foto_chica_pesada_o_que_no_es_jpg_ni_png_se_rechaza(): void
    {
        Storage::fake('public');
        [$taller, $usuario] = $this->tallerConPersona();

        $rechazadas = [
            'menos de 200×200' => UploadedFile::fake()->image('chica.png', 199, 400),
            'más de 5 MB' => UploadedFile::fake()->image('pesada.jpg', 400, 400)->size(5121),
            'otro formato de imagen' => UploadedFile::fake()->image('animada.gif', 400, 400),
            'no es imagen' => UploadedFile::fake()->create('contrato.pdf', 20, 'application/pdf'),
        ];

        foreach ($rechazadas as $caso => $archivo) {
            Livewire::test(Perfil::class)
                ->call('editar')
                ->set('foto', $archivo)
                ->assertHasErrors('foto')
                ->assertSet('foto', null)
                ->assertSee('Subí una foto JPG o PNG de al menos 200×200 px y hasta 5 MB.')
                ->call('guardar');

            $this->assertNull($usuario->fresh()->foto_ruta, $caso);
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_una_subida_que_falla_avisa_con_el_mensaje_de_la_pantalla(): void
    {
        $this->tallerConPersona();

        // Así avisa Livewire cuando el archivo ni siquiera llega (muy pesado para el servidor, corte de red).
        Livewire::test(Perfil::class)
            ->call('editar')
            ->call('_uploadErrored', 'foto', null, false)
            ->assertHasErrors('foto')
            ->assertSee('Subí una foto JPG o PNG de al menos 200×200 px y hasta 5 MB.');
    }

    // --- Seguridad ---------------------------------------------------------------

    public function test_cambiar_la_contrasena_exige_la_actual(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();

        Livewire::test(Seguridad::class)
            ->assertSet('editando', true)
            ->set('actual', 'NoEsLaActual1')
            ->set('nueva', self::NUEVA)
            ->set('confirmacion', self::NUEVA)
            ->call('guardar')
            ->assertHasErrors('actual')
            ->assertSee('La contraseña actual no coincide.')
            ->assertSet('editando', true);

        Livewire::test(Seguridad::class)
            ->set('nueva', self::NUEVA)
            ->set('confirmacion', self::NUEVA)
            ->call('guardar')
            ->assertHasErrors(['actual' => 'required']);

        $this->assertTrue(Hash::check(UsuarioFactory::PASSWORD, $usuario->fresh()->password));
        $this->assertSame(0, RegistroAuditoria::query()->count());
    }

    public function test_rechaza_contrasenas_debiles_repetidas_o_sin_confirmar(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();

        foreach (['Corta1A', 'sinmayuscula2027', 'SinNumeroAlguno'] as $debil) {
            Livewire::test(Seguridad::class)
                ->set('actual', UsuarioFactory::PASSWORD)
                ->set('nueva', $debil)
                ->set('confirmacion', $debil)
                ->call('guardar')
                ->assertHasErrors('nueva');
        }

        Livewire::test(Seguridad::class)
            ->set('actual', UsuarioFactory::PASSWORD)
            ->set('nueva', self::NUEVA)
            ->set('confirmacion', 'Serigrafia2027?')
            ->call('guardar')
            ->assertHasErrors(['confirmacion' => 'same']);

        Livewire::test(Seguridad::class)
            ->set('actual', UsuarioFactory::PASSWORD)
            ->set('nueva', self::NUEVA)
            ->call('guardar')
            ->assertHasErrors(['confirmacion' => 'required']);

        // La nueva no puede ser la misma que ya tiene.
        Livewire::test(Seguridad::class)
            ->set('actual', UsuarioFactory::PASSWORD)
            ->set('nueva', UsuarioFactory::PASSWORD)
            ->set('confirmacion', UsuarioFactory::PASSWORD)
            ->call('guardar')
            ->assertHasErrors('nueva');

        $this->assertTrue(Hash::check(UsuarioFactory::PASSWORD, $usuario->fresh()->password));
    }

    public function test_cambiar_la_contrasena_revoca_las_otras_sesiones_y_deja_bitacora(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();
        $companero = $this->crearMiembro($taller, ClaveRol::Operario);

        [$plano, $actual] = $this->abrirSesion($usuario);
        [, $otra] = $this->abrirSesion($usuario);
        [, $ajena] = $this->abrirSesion($companero);

        Livewire::withCookies([self::COOKIE_SESION => $plano])
            ->test(Seguridad::class)
            ->set('actual', UsuarioFactory::PASSWORD)
            ->set('nueva', self::NUEVA)
            ->set('confirmacion', self::NUEVA)
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', false)
            ->assertSet('actual', '')
            ->assertSet('nueva', '')
            ->assertSet('confirmacion', '')
            ->assertSee('Tocá Editar para cambiar tus datos.');

        $this->assertTrue(Hash::check(self::NUEVA, $usuario->fresh()->password));

        $this->assertNull($actual->fresh()->revocado_at);
        $this->assertNull($ajena->fresh()->revocado_at);
        $this->assertNotNull($otra->fresh()->revocado_at);
        $this->assertSame(GestorSesiones::MOTIVO_CAMBIO_PASSWORD, $otra->fresh()->motivo_revocacion);

        $registro = RegistroAuditoria::query()->sole();

        $this->assertSame('acceso.password_cambiada', $registro->evento);
        $this->assertSame($usuario->id, $registro->usuario_id);
    }

    public function test_demasiados_intentos_con_la_actual_equivocada_frenan_el_cambio(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();
        $maximo = (int) config('crokis.acceso.intentos_maximos');

        foreach (range(1, $maximo) as $intento) {
            Livewire::test(Seguridad::class)
                ->set('actual', "Adivinando{$intento}")
                ->set('nueva', self::NUEVA)
                ->set('confirmacion', self::NUEVA)
                ->call('guardar')
                ->assertSee('La contraseña actual no coincide.');
        }

        // Ya frenado, ni con la contraseña correcta pasa.
        Livewire::test(Seguridad::class)
            ->set('actual', UsuarioFactory::PASSWORD)
            ->set('nueva', self::NUEVA)
            ->set('confirmacion', self::NUEVA)
            ->call('guardar')
            ->assertHasErrors('actual')
            ->assertSee('Demasiados intentos.');

        $this->assertTrue(Hash::check(UsuarioFactory::PASSWORD, $usuario->fresh()->password));
    }

    // --- Notificaciones ----------------------------------------------------------

    public function test_los_avisos_son_los_del_diseno_con_sus_valores_por_defecto(): void
    {
        $this->tallerConPersona();

        $this->assertSame(
            ['nuevo_pedido', 'mockup_aprobado', 'mensaje_de_cliente', 'pedido_proximo_a_vencer', 'stock_bajo'],
            array_keys(config('avisos.catalogo')),
        );

        Livewire::test(Avisos::class)
            ->assertSeeInOrder(['Nuevo pedido', 'Mockup aprobado', 'Mensaje de cliente', 'Pedido próximo a vencer', 'Stock bajo'])
            ->assertSet('canales.mensaje_de_cliente', ['en_app' => true, 'por_correo' => false])
            ->assertSet('canales.pedido_proximo_a_vencer', ['en_app' => true, 'por_correo' => true])
            ->assertSee('5 de 5 avisos en la app · 3 también por correo');
    }

    public function test_las_preferencias_de_avisos_se_guardan_por_usuario(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();
        $companero = $this->crearMiembro($taller, ClaveRol::Operario);

        Livewire::test(Avisos::class)
            ->call('editar')
            ->set('canales.nuevo_pedido.en_app', false)
            ->set('canales.nuevo_pedido.por_correo', false)
            ->set('canales.stock_bajo.por_correo', true)
            ->assertSee('4 de 5 avisos en la app · 3 también por correo')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', false);

        $notificador = app(Notificador::class);

        $this->assertSame(['en_app' => false, 'por_correo' => false], $notificador->preferencia($usuario, 'nuevo_pedido'));
        $this->assertSame(['en_app' => true, 'por_correo' => true], $notificador->preferencia($usuario, 'stock_bajo'));
        $this->assertSame(5, PreferenciaNotificacion::query()->where('usuario_id', $usuario->id)->count());

        // La otra persona del taller sigue con lo suyo.
        $this->assertSame(0, PreferenciaNotificacion::query()->where('usuario_id', $companero->id)->count());
        $this->assertSame(['en_app' => true, 'por_correo' => true], $notificador->preferencia($companero, 'nuevo_pedido'));

        $this->trabajarEn($taller, $companero);

        Livewire::test(Avisos::class)
            ->assertSet('canales.nuevo_pedido', ['en_app' => true, 'por_correo' => true])
            ->assertSee('5 de 5 avisos en la app · 3 también por correo');
    }

    public function test_solo_lo_importante_y_cancelar(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();

        $pantalla = Livewire::test(Avisos::class)
            ->call('soloLoImportante')
            ->assertSee('5 de 5 avisos en la app · 3 también por correo')
            ->call('editar')
            ->call('soloLoImportante')
            ->assertSet('canales.nuevo_pedido', ['en_app' => false, 'por_correo' => false])
            ->assertSet('canales.pedido_proximo_a_vencer', ['en_app' => true, 'por_correo' => true])
            ->assertSet('canales.stock_bajo', ['en_app' => true, 'por_correo' => true])
            ->assertSee('2 de 5 avisos en la app · 2 también por correo');

        $pantalla->call('cancelar')->assertSee('5 de 5 avisos en la app · 3 también por correo');
        $this->assertSame(0, PreferenciaNotificacion::query()->count());

        $pantalla->call('editar')->call('soloLoImportante')->call('guardar')->assertHasNoErrors();

        $this->assertFalse(app(Notificador::class)->quiereEnApp($usuario, 'mockup_aprobado'));
        $this->assertTrue(app(Notificador::class)->quierePorCorreo($usuario, 'stock_bajo'));
    }

    public function test_un_borrador_manipulado_no_guarda_avisos_que_no_existen(): void
    {
        [$taller, $usuario] = $this->tallerConPersona();

        Livewire::test(Avisos::class)
            ->call('editar')
            ->set('canales.inventado', ['en_app' => true, 'por_correo' => true])
            ->set('canales.stock_bajo', 'cualquier cosa')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame(0, PreferenciaNotificacion::query()->where('aviso', 'inventado')->count());
        $this->assertSame(['en_app' => false, 'por_correo' => false], app(Notificador::class)->preferencia($usuario, 'stock_bajo'));
    }

    // --- Ayudas ------------------------------------------------------------------

    /**
     * Taller con una persona de Ventas ya trabajando en él. La persona se
     * vuelve a leer de la base, como llega en una petición real.
     *
     * @return array{Taller, Usuario}
     */
    private function tallerConPersona(): array
    {
        $taller = $this->crearTaller();
        $usuario = $this->crearMiembro($taller, ClaveRol::Ventas)->refresh();

        $this->trabajarEn($taller, $usuario);

        return [$taller, $usuario];
    }

    /**
     * Sesión vigente de la persona: devuelve el token de la cookie y su fila.
     *
     * @return array{string, TokenSesion}
     */
    private function abrirSesion(Usuario $usuario): array
    {
        $plano = Str::random(64);

        $token = TokenSesion::query()->create([
            'usuario_id' => $usuario->id,
            'token_hash' => GestorSesiones::hash($plano),
            'recordada' => true,
            'ultimo_uso_at' => now(),
            'expira_at' => now()->addDay(),
        ]);

        return [$plano, $token];
    }
}
