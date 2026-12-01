<?php

namespace Tests\Feature\AdminTalleres;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Livewire\Admin\TalleresCrear;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\InvitacionEnviada;
use App\Services\Acceso\GestorInvitaciones;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Crear taller: no hay registro abierto, lo da de alta el equipo de Crokis con
 * su plan y el usuario que será su Dueño.
 */
class TalleresCrearTest extends PruebaDeTalleres
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->plan('gratis');
        $this->plan('pro');
        $this->plan('multi');
    }

    public function test_el_formulario_ofrece_los_departamentos_y_los_planes_con_la_prueba_de_30_dias(): void
    {
        $this->crear($this->crearInterno())
            ->assertSee('Crear taller')
            ->assertSee('En Crokis no hay registro abierto')
            ->assertSee('Nombre del taller')
            ->assertSee('Usuario administrador inicial')
            ->assertSee('Qué pasa al crearlo')
            ->assertSeeInOrder(['Sin definir', 'Guatemala', 'Quetzaltenango', 'Sacatepéquez', 'Escuintla', 'Alta Verapaz', 'Petén', 'Otro'])
            ->assertSeeInOrder(['Plan gratis', 'Crokis Pro · Taller', 'Crokis Pro · Taller (prueba 30 días)', 'Crokis Pro · Multitaller'])
            ->assertSet('plan', 'gratis');
    }

    public function test_crea_el_taller_pendiente_con_su_plan_su_dueno_su_invitacion_y_su_bitacora(): void
    {
        Notification::fake();
        $admin = $this->crearInterno();

        $this->llenar($this->crear($admin))->call('crear')->assertHasNoErrors();

        $taller = Taller::query()->where('nombre', 'Bordados Xela')->firstOrFail();

        $this->assertSame(EstadoTaller::Pendiente, $taller->estado);
        $this->assertSame('Quetzaltenango', $taller->departamento);
        $this->assertSame('Centro', $taller->municipio_zona);
        $this->assertSame($admin->getKey(), $taller->creado_por_id);

        // Suscripción vigente al plan gratis.
        $suscripcion = $taller->suscripcionVigente()->with('plan')->firstOrFail();
        $this->assertSame('gratis', $suscripcion->plan->clave);
        $this->assertSame('sin_cobro', $suscripcion->ciclo);
        $this->assertSame(EstadoSuscripcion::AlDia, $suscripcion->estado);

        // El dueño: cuenta pendiente con el nombre que escribió el equipo y membresía principal como Dueño / Admin.
        $dueno = Usuario::query()->where('correo', 'elena@bordadosxela.gt')->firstOrFail();
        $this->assertSame('Elena Cocón', $dueno->nombre);
        $this->assertSame(TipoUsuario::Taller, $dueno->tipo);
        $this->assertSame(EstadoUsuario::Pendiente, $dueno->estado);
        $this->assertNull($dueno->password);

        $membresia = Membresia::query()->with('rol')->where('taller_id', $taller->getKey())->sole();
        $this->assertSame($dueno->getKey(), $membresia->usuario_id);
        $this->assertSame(ClaveRol::Dueno->value, $membresia->rol->clave);
        $this->assertTrue($membresia->es_principal);
        $this->assertSame(EstadoMembresia::Pendiente, $membresia->estado);

        // La invitación de activación vence en 7 días y le llega por correo, saludándola por su nombre.
        $invitacion = Invitacion::query()->where('taller_id', $taller->getKey())->sole();
        $this->assertSame($dueno->getKey(), $invitacion->usuario_id);
        $this->assertSame($admin->getKey(), $invitacion->invitado_por_id);
        $this->assertTrue($invitacion->expira_at->equalTo(now()->addDays(7)));
        Notification::assertSentTo($dueno, InvitacionEnviada::class, fn (InvitacionEnviada $aviso) => str_contains(
            implode(' ', $aviso->toMail($dueno)->introLines).$aviso->toMail($dueno)->greeting,
            'Hola Elena,',
        ));

        // Bitácora de plataforma: el taller creado y la invitación.
        $registro = RegistroAuditoria::query()->where('evento', 'taller.creado')->sole();
        $this->assertSame($taller->getKey(), $registro->taller_id);
        $this->assertSame('taller', $registro->categoria);
        $this->assertSame($admin->getKey(), $registro->usuario_id);
        $this->assertSame('Creó el taller Bordados Xela', $registro->descripcion);
        $this->assertTrue(RegistroAuditoria::query()->where('evento', 'usuario.invitado')->where('taller_id', $taller->getKey())->exists());
    }

    public function test_al_terminar_muestra_la_confirmacion_con_el_resumen_y_el_enlace_al_taller(): void
    {
        Notification::fake();

        $componente = $this->llenar($this->crear($this->crearInterno()))->call('crear');
        $taller = Taller::query()->where('nombre', 'Bordados Xela')->firstOrFail();

        $componente
            ->assertSee('Taller creado y enlace enviado')
            ->assertSee('Le mandamos el enlace de activación a elena@bordadosxela.gt.')
            ->assertSee('Administrador')
            ->assertSee('Elena Cocón')
            ->assertSee('Plan inicial')
            ->assertSee('Plan gratis')
            ->assertSee('El enlace vence en 7 días.')
            ->assertSee(route('admin.talleres.detalle', $taller->uuid), false)
            ->assertSee('Crear otro taller')
            ->assertDontSee('Crear taller y enviar enlace');

        $componente->call('nuevo')->assertSet('nombre', '')->assertSet('creado', null)->assertSet('plan', 'gratis')->assertSee('Crear taller y enviar enlace');
    }

    public function test_un_plan_de_pago_con_prueba_abre_una_suscripcion_de_prueba_a_30_dias(): void
    {
        Notification::fake();

        $this->llenar($this->crear($this->crearInterno()))->set('plan', 'pro:prueba')->call('crear')->assertHasNoErrors();

        $suscripcion = Taller::query()->where('nombre', 'Bordados Xela')->firstOrFail()->suscripcionVigente()->with('plan')->firstOrFail();

        $this->assertSame('pro', $suscripcion->plan->clave);
        $this->assertSame('prueba', $suscripcion->ciclo);
        $this->assertSame(EstadoSuscripcion::Prueba, $suscripcion->estado);
        $this->assertSame(34_900, $suscripcion->monto_centavos, 'el precio mensual que se cobra al terminar la prueba');
        $this->assertSame('2026-10-09', $suscripcion->prueba_termina_el->toDateString());
    }

    public function test_un_plan_de_pago_sin_prueba_queda_mensual_y_al_dia(): void
    {
        Notification::fake();

        $this->llenar($this->crear($this->crearInterno()))->set('plan', 'multi')->call('crear')->assertHasNoErrors();

        $suscripcion = Taller::query()->where('nombre', 'Bordados Xela')->firstOrFail()->suscripcionVigente()->firstOrFail();

        $this->assertSame('mensual', $suscripcion->ciclo);
        $this->assertSame(EstadoSuscripcion::AlDia, $suscripcion->estado);
        $this->assertSame(59_900, $suscripcion->monto_centavos);
        $this->assertNull($suscripcion->prueba_termina_el);
    }

    public function test_departamento_y_zona_son_opcionales(): void
    {
        Notification::fake();

        $this->llenar($this->crear($this->crearInterno()))->set('departamento', 'Sin definir')->set('zona', '  ')->call('crear')->assertHasNoErrors();

        $taller = Taller::query()->where('nombre', 'Bordados Xela')->firstOrFail();

        $this->assertNull($taller->departamento);
        $this->assertNull($taller->municipio_zona);
    }

    public function test_valida_el_nombre_el_administrador_el_correo_y_el_plan(): void
    {
        Notification::fake();

        $this->crear($this->crearInterno())
            ->set('nombre', 'ab')->set('administrador', 'El')->set('correo', 'no-es-un-correo')->set('plan', 'inventado')->set('departamento', 'Marte')
            ->call('crear')
            ->assertHasErrors(['nombre', 'administrador', 'correo', 'plan', 'departamento'])
            ->assertSee('Ese correo no se ve bien. Revisalo antes de enviar el enlace.');

        $this->assertSame(0, Taller::query()->count());
        Notification::assertNothingSent();
    }

    public function test_el_nombre_y_el_correo_se_limpian_antes_de_guardarse(): void
    {
        Notification::fake();

        $this->llenar($this->crear($this->crearInterno()))
            ->set('nombre', '  Bordados   Xela ')->set('correo', '  Elena@BordadosXela.GT ')->set('administrador', ' Elena   Cocón ')
            ->call('crear')->assertHasNoErrors();

        $this->assertSame('Bordados Xela', Taller::query()->sole()->nombre);
        $this->assertSame('Elena Cocón', Usuario::query()->where('correo', 'elena@bordadosxela.gt')->sole()->nombre);
    }

    public function test_un_correo_del_equipo_interno_no_se_puede_invitar_y_no_queda_nada_a_medias(): void
    {
        Notification::fake();
        $interno = $this->crearInterno(ClaveRol::Soporte);

        $this->llenar($this->crear($this->crearInterno()))->set('correo', $interno->correo)->call('crear')
            ->assertHasErrors(['correo'])
            ->assertSee('Ese correo no se puede invitar a un taller.');

        $this->assertSame(0, Taller::query()->count());
        $this->assertSame(0, RegistroAuditoria::query()->count());
        Notification::assertNothingSent();
    }

    public function test_si_el_dueno_ya_tiene_cuenta_se_respeta_su_nombre_y_queda_como_dueno_del_nuevo_taller(): void
    {
        Notification::fake();
        $otro = $this->tallerDe('Mono Branding');
        $existente = $this->duenoDe($otro);

        $this->llenar($this->crear($this->crearInterno()))->set('correo', $existente->correo)->set('administrador', 'Otro Nombre')->call('crear')->assertHasNoErrors();

        $taller = Taller::query()->where('nombre', 'Bordados Xela')->firstOrFail();

        $this->assertSame($existente->nombre, $existente->fresh()->nombre);
        $this->assertSame($existente->getKey(), Membresia::query()->where('taller_id', $taller->getKey())->sole()->usuario_id);
        Notification::assertSentTo($existente, InvitacionEnviada::class);
    }

    public function test_un_segundo_envio_no_repite_el_alta(): void
    {
        Notification::fake();

        $componente = $this->llenar($this->crear($this->crearInterno()))->call('crear')->call('crear');

        $this->assertSame(1, Taller::query()->count());
        $this->assertSame(1, Invitacion::query()->count());
        $componente->assertSee('Taller creado y enlace enviado');
    }

    public function test_el_dueno_al_activar_su_cuenta_deja_el_taller_activo(): void
    {
        Notification::fake();

        $this->llenar($this->crear($this->crearInterno()))->call('crear');

        $taller = Taller::query()->where('nombre', 'Bordados Xela')->firstOrFail();
        $invitacion = Invitacion::query()->with(['usuario', 'taller', 'rol', 'invitadoPor'])->where('taller_id', $taller->getKey())->sole();

        app(GestorInvitaciones::class)->aceptar($invitacion, 'Elena Cocón', 'UnaClaveSegura2026!');

        $this->assertSame(EstadoTaller::Activo, $taller->fresh()->estado);
    }

    public function test_el_alta_la_hace_solo_quien_tiene_el_permiso(): void
    {
        $this->darPermisosASoporte('admin.talleres.ver');

        $this->actingAs($this->crearInterno(ClaveRol::Soporte));

        Livewire::test(TalleresCrear::class)->assertForbidden();
    }

    private function llenar(Testable $formulario): Testable
    {
        return $formulario
            ->set('nombre', 'Bordados Xela')
            ->set('departamento', 'Quetzaltenango')
            ->set('zona', 'Centro')
            ->set('administrador', 'Elena Cocón')
            ->set('correo', 'elena@bordadosxela.gt');
    }
}
