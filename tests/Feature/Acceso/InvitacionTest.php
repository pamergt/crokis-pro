<?php

namespace Tests\Feature\Acceso;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\TokenSesion;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\InvitacionEnviada;
use App\Services\Acceso\GestorInvitaciones;
use Database\Factories\Seguridad\UsuarioFactory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvitacionTest extends TestCase
{
    private const PASSWORD = 'Bienvenida2026';

    public function test_un_empleado_ve_quien_lo_invito_y_su_correo_bloqueado(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Motos del Sur']);
        $duenio = $this->duenoDe($taller);
        $duenio->update(['nombre' => 'Marta Pérez']);

        $enlace = $this->invitarATaller($taller, 'sofia@motosdelsur.gt', ClaveRol::Operario, $duenio);

        $this->get($enlace)
            ->assertOk()
            ->assertSee('Marta te invitó a unirse a Motos del Sur en Crokis')
            ->assertSee('Invitación de Marta · Motos del Sur')
            ->assertSee('Ya casi sos parte del equipo.')
            ->assertSee('value="sofia@motosdelsur.gt" disabled', escape: false)
            ->assertSee('Activar mi cuenta')
            ->assertSee(route('legal', 'terminos'))
            ->assertSee(route('legal', 'privacidad'));
    }

    public function test_el_dueno_de_un_taller_nuevo_y_el_equipo_interno_ven_la_variante_admin(): void
    {
        $interno = $this->crearInterno();
        $taller = Taller::factory()->pendiente()->create(['nombre' => 'Bordados Ixchel']);

        $this->get($this->invitarATaller($taller, 'gerencia@ixchel.gt', ClaveRol::Dueno, $interno, principal: true))
            ->assertOk()
            ->assertSee('Te damos la bienvenida a Crokis')
            ->assertSee('Invitación para Bordados Ixchel')
            ->assertSee('Creá tu contraseña para activar la cuenta de tu taller.')
            ->assertSee('Tu taller, listo para trabajar.');

        $this->get($this->invitarInterno('Ana Soporte', 'ana@crokis.com', ClaveRol::Soporte, $interno))
            ->assertOk()
            ->assertSee('Te damos la bienvenida a Crokis')
            ->assertSee('Invitación al equipo de Crokis')
            ->assertSee('value="Ana Soporte"', escape: false)
            ->assertDontSee('tu taller');
    }

    public function test_un_token_valido_activa_la_cuenta_y_la_membresia_y_deja_la_sesion_iniciada(): void
    {
        $taller = $this->crearTaller();
        $enlace = $this->invitarATaller($taller, 'sofia@motosdelsur.gt', ClaveRol::Operario, $this->duenoDe($taller));

        $this->post($enlace, $this->datos(['nombre' => 'Sofía Ramírez']))
            ->assertOk()
            ->assertSee('¡Cuenta activada!')
            ->assertSee('Entrando a tu taller…')
            ->assertSee('href="'.route('taller.inicio').'"', escape: false)
            ->assertCookie('crokis_sesion');

        $usuario = Usuario::query()->where('correo', 'sofia@motosdelsur.gt')->sole();

        $this->assertSame('Sofía Ramírez', $usuario->nombre);
        $this->assertSame(EstadoUsuario::Activo, $usuario->estado);
        $this->assertNotNull($usuario->activado_at);
        $this->assertTrue(Hash::check(self::PASSWORD, $usuario->password));

        $membresia = $taller->membresias()->where('usuario_id', $usuario->id)->sole();
        $this->assertSame(EstadoMembresia::Activo, $membresia->estado);
        $this->assertNotNull($membresia->aceptada_at);

        $this->assertNotNull(Invitacion::query()->where('usuario_id', $usuario->id)->sole()->aceptada_at);
        $this->assertSame(1, TokenSesion::query()->where('usuario_id', $usuario->id)->whereNull('revocado_at')->count());
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_al_activarse_el_dueno_principal_su_taller_queda_activo(): void
    {
        $taller = Taller::factory()->pendiente()->create();
        $enlace = $this->invitarATaller($taller, 'gerencia@ixchel.gt', ClaveRol::Dueno, $this->crearInterno(), principal: true);

        $this->post($enlace, $this->datos())->assertOk()->assertSee('¡Cuenta activada!');

        $this->assertSame(EstadoTaller::Activo, $taller->refresh()->estado);
    }

    public function test_quien_entra_al_equipo_interno_va_al_panel(): void
    {
        $enlace = $this->invitarInterno('Ana Soporte', 'ana@crokis.com', ClaveRol::Soporte, $this->crearInterno());

        $this->post($enlace, $this->datos(['nombre' => 'Ana Soporte']))
            ->assertOk()
            ->assertSee('Entrando al panel…')
            ->assertSee('href="'.route('admin.inicio').'"', escape: false);
    }

    public function test_un_token_vencido_usado_o_inventado_muestra_que_ya_no_es_valido(): void
    {
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);

        $vencido = $this->invitarATaller($taller, 'vencida@ejemplo.com', ClaveRol::Ventas, $duenio);
        Invitacion::query()->latest('id')->firstOrFail()->forceFill(['expira_at' => now()->subMinute()])->save();

        $usado = $this->invitarATaller($taller, 'usada@ejemplo.com', ClaveRol::Ventas, $duenio);
        $this->post($usado, $this->datos())->assertSee('¡Cuenta activada!');
        $this->post('/salir');

        $inventado = route('acceso.invitacion', Str::random(64));

        foreach ([$vencido, $usado, $inventado, route('acceso.invitacion', 'corto')] as $enlace) {
            $this->get($enlace)
                ->assertOk()
                ->assertSee('Esta invitación ya no es válida')
                ->assertSee('Solicitar un nuevo enlace')
                ->assertDontSee('Activar mi cuenta');

            $this->post($enlace, $this->datos())->assertOk()->assertSee('Esta invitación ya no es válida');
        }

        $this->assertSame(EstadoUsuario::Pendiente, Usuario::query()->where('correo', 'vencida@ejemplo.com')->sole()->estado);
    }

    public function test_una_contrasena_debil_se_rechaza(): void
    {
        $taller = $this->crearTaller();
        $enlace = $this->invitarATaller($taller, 'sofia@motosdelsur.gt', ClaveRol::Operario, $this->duenoDe($taller));

        foreach (['corta1A', 'sinmayuscula2026', 'SinNumeroAlguno'] as $debil) {
            $this->from($enlace)
                ->post($enlace, $this->datos(['password' => $debil, 'password_confirmation' => $debil]))
                ->assertRedirect($enlace)
                ->assertSessionHasErrors('password');
        }

        $this->from($enlace)->post($enlace, $this->datos(['password_confirmation' => 'Distinta2026']))
            ->assertSessionHasErrors(['password' => 'Las contraseñas no coinciden.']);

        $usuario = Usuario::query()->where('correo', 'sofia@motosdelsur.gt')->sole();

        $this->assertSame(EstadoUsuario::Pendiente, $usuario->estado);
        $this->assertNull($usuario->password);
        $this->assertGuest();
    }

    public function test_sin_aceptar_los_terminos_o_sin_nombre_no_se_activa(): void
    {
        $taller = $this->crearTaller();
        $enlace = $this->invitarATaller($taller, 'sofia@motosdelsur.gt', ClaveRol::Operario, $this->duenoDe($taller));

        $this->from($enlace)->post($enlace, ['terminos' => null] + $this->datos())
            ->assertRedirect($enlace)
            ->assertSessionHasErrors(['terminos' => 'Tenés que aceptar los términos para activar la cuenta.']);

        // El aviso vuelve a la misma pantalla, con el nombre que se había escrito.
        $this->from($enlace)->post($enlace, ['terminos' => null] + $this->datos(['nombre' => 'Sofía R. de León']))->assertRedirect($enlace);
        $this->get($enlace)
            ->assertSee('Tenés que aceptar los términos para activar la cuenta.')
            ->assertSee('value="Sofía R. de León"', escape: false);

        $this->from($enlace)->post($enlace, $this->datos(['nombre' => ' ']))
            ->assertSessionHasErrors(['nombre' => 'Escribí tu nombre completo.']);

        $this->assertSame(EstadoUsuario::Pendiente, Usuario::query()->where('correo', 'sofia@motosdelsur.gt')->sole()->estado);
        $this->assertSame(0, TokenSesion::query()->count());
    }

    public function test_a_una_cuenta_que_ya_existe_no_se_le_pide_ni_se_le_cambia_la_contrasena(): void
    {
        $taller = $this->crearTaller();
        $persona = $this->duenoDe($this->crearTaller());
        $enlace = $this->invitarATaller($taller, $persona->correo, ClaveRol::Ventas, $this->duenoDe($taller));

        $this->get($enlace)->assertRedirect('/ingresar');
        $this->post($enlace, $this->datos())->assertOk()->assertSee('Esta invitación ya no es válida');

        $this->assertTrue(Hash::check(UsuarioFactory::PASSWORD, $persona->refresh()->password));
    }

    public function test_los_documentos_que_se_aceptan_al_activar_estan_publicados(): void
    {
        $this->get('/legal')->assertOk()->assertSee('Términos de Servicio')->assertSee('Uso del servicio');

        $this->get('/legal/terminos')
            ->assertOk()
            ->assertSee('En esta página')
            ->assertSee('Cambios a estos términos')
            ->assertSee('href="'.route('legal', 'privacidad').'"', escape: false);

        $this->get('/legal/privacidad')
            ->assertOk()
            ->assertSee('Política de Privacidad')
            ->assertSee('Datos que recolectamos')
            ->assertDontSee('Cambios a estos términos');

        $this->get('/legal/otra-cosa')->assertNotFound();
    }

    // --- Ayudas -------------------------------------------------------------

    /**
     * Lo que envía el formulario «Activar cuenta».
     *
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'nombre' => 'Sofía Ramírez',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'terminos' => '1',
        ];
    }

    private function invitarATaller(Taller $taller, string $correo, ClaveRol $rol, Usuario $invitador, bool $principal = false): string
    {
        Notification::fake();

        $invitacion = $this->app->make(GestorInvitaciones::class)
            ->invitarATaller($taller, $correo, Rol::porClave($rol), $invitador, $principal);

        return $this->enlaceEnviadoA($invitacion->usuario);
    }

    private function invitarInterno(string $nombre, string $correo, ClaveRol $rol, Usuario $invitador): string
    {
        Notification::fake();

        $invitacion = $this->app->make(GestorInvitaciones::class)->invitarInterno($nombre, $correo, Rol::porClave($rol), $invitador);

        return $this->enlaceEnviadoA($invitacion->usuario);
    }

    /**
     * El token solo existe en el correo: en la base queda su hash.
     */
    private function enlaceEnviadoA(Usuario $usuario): string
    {
        $enlace = null;

        Notification::assertSentTo($usuario, InvitacionEnviada::class, function (InvitacionEnviada $aviso) use (&$enlace, $usuario): bool {
            $enlace = $aviso->toMail($usuario)->actionUrl;

            return true;
        });

        $this->assertIsString($enlace);

        return $enlace;
    }
}
