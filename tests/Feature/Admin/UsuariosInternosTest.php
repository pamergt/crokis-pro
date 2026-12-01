<?php

namespace Tests\Feature\Admin;

use App\Enums\ClaveRol;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Livewire\Admin\UsuariosInternos;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\TokenSesion;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\InvitacionEnviada;
use App\Services\Acceso\GestorSesiones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class UsuariosInternosTest extends TestCase
{
    private const RUTA = '/admin/usuarios-internos';

    // --- Quién entra --------------------------------------------------------

    public function test_un_super_admin_ve_al_equipo_interno_y_a_nadie_mas(): void
    {
        $admin = $this->crearInterno();
        $soporte = $this->crearInterno(ClaveRol::Soporte);
        Usuario::factory()->interno(ClaveRol::Soporte)->desactivado()->create();
        $deTaller = $this->duenoDe($this->crearTaller());

        $this->entrarComo($admin)->get(self::RUTA)
            ->assertOk()
            ->assertSee('Equipo de Crokis')
            ->assertSee('3 usuarios · 2 activos · 1 desactivado')
            ->assertSee($admin->correo)
            ->assertSee($soporte->correo)
            ->assertSee('Último acceso: Ahora mismo')
            ->assertSee('Buscar por nombre o correo')
            ->assertDontSee($deTaller->correo);
    }

    public function test_soporte_recibe_403(): void
    {
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $this->entrarComo($soporte)->get(self::RUTA)->assertForbidden();

        // Tampoco llega al componente por una petición de Livewire.
        Livewire::test(UsuariosInternos::class)->assertForbidden();
    }

    public function test_una_persona_de_taller_recibe_404_y_un_visitante_va_al_ingreso(): void
    {
        $this->get(self::RUTA)->assertRedirect('/ingresar');

        $this->entrarComo($this->duenoDe($this->crearTaller()))->get(self::RUTA)->assertNotFound();
    }

    public function test_quien_solo_puede_ver_no_puede_cambiar_nada(): void
    {
        $this->darPermisosASoporte('admin.internos.ver');

        $otro = $this->crearInterno();
        $soloVe = $this->crearInterno(ClaveRol::Soporte);

        $this->pantalla($soloVe)->assertOk()->assertSee($otro->correo)->assertDontSee('Invitar usuario interno');

        // Cada intento parte de una pantalla recién cargada: tras un 403 el componente no sigue.
        $this->pantalla($soloVe)->call('abrirInvitacion')->assertForbidden();
        $this->pantalla($soloVe)->set('correo', 'nueva@crokis.com')->call('invitar')->assertForbidden();
        $this->pantalla($soloVe)->call('editar', $otro->uuid)->assertForbidden();
        $this->pantalla($soloVe)->call('guardarEdicion')->assertForbidden();
        $this->pantalla($soloVe)->call('cambiarRol', $otro->uuid, ClaveRol::Soporte->value)->assertForbidden();
        $this->pantalla($soloVe)->call('desactivar', $otro->uuid)->assertForbidden();
        $this->pantalla($soloVe)->call('reactivar', $otro->uuid)->assertForbidden();
        $this->pantalla($soloVe)->call('reenviar', $otro->uuid)->assertForbidden();

        $this->assertTrue($otro->refresh()->estaActivo());
        $this->assertTrue($otro->rolInterno->es(ClaveRol::SuperAdmin));
        $this->assertSame(0, Usuario::query()->where('correo', 'nueva@crokis.com')->count());
    }

    // --- Lista ---------------------------------------------------------------

    public function test_el_buscador_filtra_por_nombre_correo_y_rol(): void
    {
        $admin = $this->crearInterno();
        $ana = Usuario::factory()->interno()->create(['nombre' => 'Ana Ruano', 'correo' => 'ana@crokis.com']);
        $carlos = Usuario::factory()->interno(ClaveRol::Soporte)->create(['nombre' => 'Carlos Batz', 'correo' => 'carlos@crokis.com']);

        $pantalla = $this->pantalla($admin);

        $pantalla->set('busqueda', 'RUANO')->assertSee($ana->correo)->assertDontSee($carlos->correo);
        $pantalla->set('busqueda', 'carlos@')->assertSee($carlos->correo)->assertDontSee($ana->correo);
        $pantalla->set('busqueda', 'soporte')->assertSee($carlos->correo)->assertDontSee($ana->correo);

        // Los comodines de LIKE se buscan como texto: no devuelven todo.
        $pantalla->set('busqueda', '%')->assertSee('Ningún usuario coincide')->assertDontSee($ana->correo);

        // El resumen cuenta a todo el equipo, no a los resultados.
        $pantalla->assertSee('3 usuarios · 3 activos');
    }

    public function test_sin_nadie_mas_en_el_equipo_muestra_el_estado_vacio(): void
    {
        $this->pantalla($this->crearInterno())
            ->assertSee('Solo tu cuenta tiene acceso al panel')
            ->assertSee('Sos el único en el panel')
            ->assertSee('Invitar al primero');
    }

    // --- Invitar -------------------------------------------------------------

    public function test_invitar_crea_la_cuenta_pendiente_y_envia_la_invitacion(): void
    {
        Notification::fake();
        $admin = $this->crearInterno();

        $this->pantalla($admin)
            ->call('abrirInvitacion')
            ->assertSet('modal', UsuariosInternos::MODAL_INVITAR)
            ->assertSee('Le llega un correo con el enlace para entrar al panel de Crokis.')
            ->set('correo', '  Fernanda.Rios@Crokis.com ')
            ->set('rol', ClaveRol::Soporte->value)
            ->call('invitar')
            ->assertHasNoErrors()
            ->assertSet('modal', null)
            ->assertSee('fernanda.rios@crokis.com')
            ->assertSee('Invitación pendiente')
            ->assertSee('Invitado hoy')
            ->assertSee('2 usuarios · 1 activo · 1 por activar');

        $invitada = Usuario::query()->where('correo', 'fernanda.rios@crokis.com')->sole();

        $this->assertSame(TipoUsuario::Interno, $invitada->tipo);
        $this->assertSame(EstadoUsuario::Pendiente, $invitada->estado);
        $this->assertSame('Fernanda Rios', $invitada->nombre);
        $this->assertNull($invitada->password);
        $this->assertTrue($invitada->rolInterno->es(ClaveRol::Soporte));

        $invitacion = Invitacion::query()->where('usuario_id', $invitada->id)->sole();

        $this->assertNull($invitacion->taller_id);
        $this->assertSame($admin->id, $invitacion->invitado_por_id);
        Notification::assertSentTo($invitada, InvitacionEnviada::class);
        $this->assertTrue($this->bitacora('interno.invitado', $invitada)->exists());
    }

    public function test_invitar_valida_el_correo_el_dominio_y_los_duplicados(): void
    {
        Notification::fake();
        $admin = $this->crearInterno();
        $deTaller = $this->duenoDe($this->crearTaller());
        $total = Usuario::query()->count();

        $pantalla = $this->pantalla($admin)->call('abrirInvitacion');

        $pantalla->set('correo', 'no-es-un-correo')->call('invitar')
            ->assertHasErrors('correo')
            ->assertSee('Ese correo no se ve bien. Revisalo.');

        $pantalla->set('correo', 'alguien@gmail.com')->call('invitar')
            ->assertHasErrors('correo')
            ->assertSee('El equipo interno usa correos @crokis.com.');

        $pantalla->set('correo', $admin->correo)->call('invitar')->assertHasErrors('correo');

        // Un correo que ya es de una cuenta de taller tampoco entra al equipo interno.
        config(['crokis.acceso.dominio_interno' => '']);
        $pantalla->set('correo', $deTaller->correo)->call('invitar')
            ->assertHasErrors('correo')
            ->assertSee('Ya existe una cuenta con ese correo.')
            ->assertSet('modal', UsuariosInternos::MODAL_INVITAR);

        $this->assertSame($total, Usuario::query()->count());
        $this->assertSame(0, Invitacion::query()->count());
        $this->assertSame(TipoUsuario::Taller, $deTaller->refresh()->tipo);
        Notification::assertNothingSent();
    }

    public function test_no_se_puede_invitar_con_un_rol_de_taller(): void
    {
        Notification::fake();

        $this->pantalla($this->crearInterno())
            ->call('abrirInvitacion')
            ->set('correo', 'nueva@crokis.com')
            ->set('rol', ClaveRol::Dueno->value)
            ->call('invitar')
            ->assertHasErrors('rol');

        $this->assertSame(0, Usuario::query()->where('correo', 'nueva@crokis.com')->count());
        Notification::assertNothingSent();
    }

    public function test_reenviar_manda_un_enlace_nuevo_y_respeta_la_espera(): void
    {
        Notification::fake();
        $admin = $this->crearInterno();
        $pendiente = Usuario::factory()->interno(ClaveRol::Soporte)->pendiente()->create();
        $anterior = $this->invitacionDe($pendiente, $admin, hace: 3);

        $pantalla = $this->pantalla($admin)
            ->assertSee('Invitado hace 3 días')
            ->assertSee('Reenviar')
            ->call('reenviar', $pendiente->uuid)
            ->assertSet('aviso', null)
            ->assertSee('Reenviado')
            ->assertSee('Invitado hoy');

        $this->assertNotNull($anterior->refresh()->revocada_at);
        $this->assertSame(2, Invitacion::query()->where('usuario_id', $pendiente->id)->count());
        Notification::assertSentToTimes($pendiente, InvitacionEnviada::class, 1);

        // Un segundo clic seguido no manda otro correo: lo frena el servicio.
        $pantalla->call('reenviar', $pendiente->uuid)->assertSee('Esperá un minuto antes de reenviar.');
        Notification::assertSentToTimes($pendiente, InvitacionEnviada::class, 1);
    }

    // --- Rol y estado ---------------------------------------------------------

    public function test_cambiar_el_rol_deja_bitacora(): void
    {
        $admin = $this->crearInterno();
        $carlos = $this->crearInterno(ClaveRol::Soporte);

        $this->pantalla($admin)
            ->call('cambiarRol', $carlos->uuid, ClaveRol::SuperAdmin->value)
            ->assertSet('aviso', null);

        $this->assertTrue($carlos->refresh()->rolInterno->es(ClaveRol::SuperAdmin));

        $registro = $this->bitacora('interno.rol_cambiado', $carlos)->sole();

        $this->assertSame($admin->id, $registro->usuario_id);
        $this->assertSame(['antes' => 'soporte', 'despues' => 'super_admin'], $registro->datos);
    }

    public function test_un_rol_de_taller_no_se_asigna_al_equipo_interno(): void
    {
        $carlos = $this->crearInterno(ClaveRol::Soporte);

        $this->pantalla($this->crearInterno())
            ->call('cambiarRol', $carlos->uuid, ClaveRol::Dueno->value)
            ->assertSee('Ese rol no existe en el equipo interno.');

        $this->assertTrue($carlos->refresh()->rolInterno->es(ClaveRol::Soporte));
    }

    public function test_nadie_cambia_su_propio_rol_ni_se_desactiva(): void
    {
        $admin = $this->crearInterno();
        $this->crearInterno();

        $pantalla = $this->pantalla($admin);

        $pantalla->call('cambiarRol', $admin->uuid, ClaveRol::Soporte->value)->assertSee('No podés cambiar tu propio rol.');
        $pantalla->call('desactivar', $admin->uuid)->assertSee('No podés desactivarte a vos mismo.');

        $admin->refresh();

        $this->assertTrue($admin->estaActivo());
        $this->assertTrue($admin->rolInterno->es(ClaveRol::SuperAdmin));
        $this->assertSame(0, RegistroAuditoria::query()->count());
    }

    public function test_siempre_queda_un_super_admin_activo(): void
    {
        // Para llegar a esta regla sin chocar con «tu propia cuenta», actúa alguien de Soporte con el permiso.
        $this->darPermisosASoporte('admin.internos.ver', 'admin.internos.gestionar');

        $unico = $this->crearInterno();
        Usuario::factory()->interno()->desactivado()->create();

        $pantalla = $this->pantalla($this->crearInterno(ClaveRol::Soporte));

        $pantalla->call('cambiarRol', $unico->uuid, ClaveRol::Soporte->value)->assertSee('Tiene que quedar al menos un Super-admin activo.');
        $pantalla->call('desactivar', $unico->uuid)->assertSee('Tiene que quedar al menos un Super-admin activo.');

        $unico->refresh();

        $this->assertTrue($unico->estaActivo());
        $this->assertTrue($unico->rolInterno->es(ClaveRol::SuperAdmin));

        // Con un segundo Super-admin activo, el primero ya se puede desactivar.
        $this->crearInterno();
        $pantalla->call('desactivar', $unico->uuid)->assertSet('aviso', null);

        $this->assertSame(EstadoUsuario::Desactivado, $unico->refresh()->estado);
    }

    public function test_desactivar_revoca_las_sesiones_y_reactivar_devuelve_el_acceso(): void
    {
        $admin = $this->crearInterno();
        $carlos = $this->crearInterno(ClaveRol::Soporte);
        $sesionDeCarlos = $this->sesionDe($carlos);
        $sesionDelAdmin = $this->sesionDe($admin);

        $pantalla = $this->pantalla($admin)
            ->call('desactivar', $carlos->uuid)
            ->assertSet('aviso', null)
            ->assertSee('Desactivado')
            ->assertSee('Reactivar');

        $this->assertSame(EstadoUsuario::Desactivado, $carlos->refresh()->estado);
        $this->assertNotNull($sesionDeCarlos->refresh()->revocado_at);
        $this->assertSame(GestorSesiones::MOTIVO_DESACTIVACION, $sesionDeCarlos->motivo_revocacion);
        $this->assertNull($sesionDelAdmin->refresh()->revocado_at);
        $this->assertSame($admin->id, $this->bitacora('interno.desactivado', $carlos)->sole()->usuario_id);

        $pantalla->call('reactivar', $carlos->uuid)->assertSet('aviso', null);

        $this->assertSame(EstadoUsuario::Activo, $carlos->refresh()->estado);
        $this->assertTrue($this->bitacora('interno.reactivado', $carlos)->exists());
    }

    // --- Editar --------------------------------------------------------------

    public function test_cambiar_el_correo_de_otro_cierra_sus_accesos_y_deja_el_correo_anterior_en_la_bitacora(): void
    {
        $admin = $this->crearInterno();
        $carlos = Usuario::factory()->interno(ClaveRol::Soporte)->create(['nombre' => 'Carlos Batz', 'correo' => 'carlos@crokis.com'])->refresh();
        $this->app->make(GestorSesiones::class)->emitir($carlos, Request::create('/'), false);
        $this->assertNull(TokenSesion::query()->where('usuario_id', $carlos->getKey())->sole()->revocado_at);

        $this->pantalla($admin)
            ->call('editar', $carlos->uuid)
            ->set('correo', 'otro.carlos@crokis.com')
            ->call('guardarEdicion')
            ->assertHasNoErrors();

        $this->assertNotNull(TokenSesion::query()->where('usuario_id', $carlos->getKey())->sole()->revocado_at, 'la sesión abierta con el correo anterior se cierra');

        $registro = RegistroAuditoria::query()->where('evento', 'interno.datos_actualizados')->sole();
        $this->assertSame(['antes' => 'carlos@crokis.com', 'despues' => 'otro.carlos@crokis.com'], $registro->datos['correo']);
        $this->assertSame($admin->getKey(), $registro->usuario_id);
    }

    public function test_editar_guarda_nombre_correo_y_rol(): void
    {
        $admin = $this->crearInterno();
        $carlos = Usuario::factory()->interno(ClaveRol::Soporte)->create(['nombre' => 'Carlos Batz', 'correo' => 'carlos@crokis.com']);

        $this->pantalla($admin)
            ->call('editar', $carlos->uuid)
            ->assertSet('modal', UsuariosInternos::MODAL_EDITAR)
            ->assertSet('nombre', 'Carlos Batz')
            ->assertSet('correo', 'carlos@crokis.com')
            ->assertSet('rol', ClaveRol::Soporte->value)
            ->assertSee('Editar Carlos Batz')
            ->assertSee('Los cambios se aplican de una en el panel.')
            ->set('nombre', ' Carlos Batz López ')
            ->set('correo', 'Carlos.Batz@crokis.com')
            ->set('rol', ClaveRol::SuperAdmin->value)
            ->call('guardarEdicion')
            ->assertHasNoErrors()
            ->assertSet('modal', null)
            ->assertSet('editando', null)
            ->assertSee('carlos.batz@crokis.com');

        $carlos->refresh();

        $this->assertSame('Carlos Batz López', $carlos->nombre);
        $this->assertSame('carlos.batz@crokis.com', $carlos->correo);
        $this->assertTrue($carlos->rolInterno->es(ClaveRol::SuperAdmin));
        $this->assertTrue($this->bitacora('interno.datos_actualizados', $carlos)->exists());
        $this->assertTrue($this->bitacora('interno.rol_cambiado', $carlos)->exists());
    }

    public function test_editar_valida_nombre_correo_unico_y_dominio(): void
    {
        $admin = $this->crearInterno();
        $carlos = Usuario::factory()->interno(ClaveRol::Soporte)->create(['nombre' => 'Carlos Batz', 'correo' => 'carlos@crokis.com']);
        Usuario::factory()->interno()->create(['correo' => 'ana@crokis.com']);

        $pantalla = $this->pantalla($admin)->call('editar', $carlos->uuid);

        $pantalla->set('nombre', 'Ca')->call('guardarEdicion')->assertHasErrors('nombre')->assertSee('Poné el nombre completo.');
        $pantalla->set('nombre', 'Carlos Batz');

        $pantalla->set('correo', 'carlos@')->call('guardarEdicion')->assertHasErrors('correo')->assertSee('Ese correo no se ve bien.');
        $pantalla->set('correo', 'ANA@crokis.com')->call('guardarEdicion')->assertHasErrors('correo')->assertSee('Ya existe una cuenta con ese correo.');
        $pantalla->set('correo', 'carlos@gmail.com')->call('guardarEdicion')->assertHasErrors('correo')->assertSee('El equipo interno usa correos @crokis.com.');

        // Guardar sin tocar el correo propio no choca con la regla de único.
        $pantalla->set('correo', 'carlos@crokis.com')->call('guardarEdicion')->assertHasNoErrors();

        $this->assertSame('carlos@crokis.com', $carlos->refresh()->correo);
        $this->assertSame(0, RegistroAuditoria::query()->count());
    }

    public function test_al_editar_la_propia_cuenta_el_rol_queda_bloqueado(): void
    {
        $admin = $this->crearInterno();
        $this->crearInterno();

        $this->pantalla($admin)
            ->call('editar', $admin->uuid)
            ->assertSee('Es tu propia cuenta: podés cambiar tus datos, pero no tu rol.')
            ->set('nombre', 'Julio Mendoza')
            ->set('rol', ClaveRol::Soporte->value)
            ->call('guardarEdicion')
            ->assertHasErrors('rol')
            ->assertSee('No podés cambiar tu propio rol.');

        // Como el rol no se pudo cambiar, tampoco se guardó el nombre.
        $admin->refresh();

        $this->assertNotSame('Julio Mendoza', $admin->nombre);
        $this->assertTrue($admin->rolInterno->es(ClaveRol::SuperAdmin));
    }

    // --- Aislamiento ----------------------------------------------------------

    public function test_desde_esta_pantalla_no_se_toca_una_cuenta_de_taller(): void
    {
        Notification::fake();

        $taller = $this->crearTaller();
        $dueno = $this->duenoDe($taller);
        $original = $dueno->only(['nombre', 'correo', 'estado', 'rol_interno_id']);
        $sesion = $this->sesionDe($dueno);

        $admin = $this->crearInterno();

        $this->pantalla($admin)->call('editar', $dueno->uuid)->assertNotFound();
        $this->pantalla($admin)->call('cambiarRol', $dueno->uuid, ClaveRol::SuperAdmin->value)->assertNotFound();
        $this->pantalla($admin)->call('desactivar', $dueno->uuid)->assertNotFound();
        $this->pantalla($admin)->call('reactivar', $dueno->uuid)->assertNotFound();
        $this->pantalla($admin)->call('reenviar', $dueno->uuid)->assertNotFound();

        // Un uuid que no existe, o que ni siquiera es un uuid, tampoco pasa.
        $this->pantalla($admin)->call('desactivar', 'no-es-un-uuid')->assertNotFound();
        $this->pantalla($admin)->call('editar', '018f6b1e-0000-7000-8000-000000000000')->assertNotFound();

        $this->assertSame($original, $dueno->refresh()->only(['nombre', 'correo', 'estado', 'rol_interno_id']));
        $this->assertNull($sesion->refresh()->revocado_at);
        $this->assertSame(0, RegistroAuditoria::query()->count());
        Notification::assertNothingSent();
    }

    // --- Ayudas ---------------------------------------------------------------

    /**
     * El componente, como lo vería esa persona dentro del panel.
     */
    private function pantalla(Usuario $actor): Testable
    {
        $this->actingAs($actor);
        $this->contexto()->usarPlataforma();

        return Livewire::test(UsuariosInternos::class);
    }

    /**
     * Cambia los permisos del rol Soporte, para probar reglas que el Super-admin no alcanza.
     */
    private function darPermisosASoporte(string ...$claves): void
    {
        Rol::porClave(ClaveRol::Soporte)->sincronizarPermisos(
            Permiso::query()->whereIn('clave', $claves)->pluck('id')->all(),
        );
    }

    private function invitacionDe(Usuario $usuario, Usuario $invitador, int $hace): Invitacion
    {
        return Invitacion::query()->create([
            'token_hash' => GestorSesiones::hash('token-de-prueba-'.$usuario->id),
            'usuario_id' => $usuario->id,
            'rol_id' => $usuario->rol_interno_id,
            'invitado_por_id' => $invitador->id,
            'envios' => 1,
            'ultimo_envio_at' => now()->subDays($hace),
            'expira_at' => now()->addDays(4),
        ]);
    }

    private function sesionDe(Usuario $usuario): TokenSesion
    {
        return TokenSesion::query()->create([
            'usuario_id' => $usuario->id,
            'token_hash' => GestorSesiones::hash('sesion-de-prueba-'.$usuario->id),
            'recordada' => false,
            'ultimo_uso_at' => now(),
            'expira_at' => now()->addHours(12),
        ]);
    }

    /**
     * @return Builder<RegistroAuditoria>
     */
    private function bitacora(string $evento, Usuario $sujeto): Builder
    {
        return RegistroAuditoria::query()->where('evento', $evento)->where('sujeto_id', $sujeto->id);
    }
}
