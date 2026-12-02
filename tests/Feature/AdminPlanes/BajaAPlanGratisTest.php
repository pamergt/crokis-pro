<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\Notificacion;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use App\Services\Plataforma\Planes\BajaAPlanGratis;
use App\Services\Plataforma\Planes\SolicitudesDePlan;
use Illuminate\Support\Carbon;

/**
 * «Cancelar suscripción»: pasar al plan Gratis solo si lo que el taller usa
 * cabe en sus límites (2 usuarios, 3 máquinas y 20 pedidos al mes en la prueba).
 */
class BajaAPlanGratisTest extends PruebaDePlanes
{
    private Plan $gratis;

    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->gratis = $this->gratis();
        $this->pro = $this->pro();
    }

    private function baja(): BajaAPlanGratis
    {
        return app(BajaAPlanGratis::class);
    }

    /**
     * Un taller que paga Pro, con su dueño trabajando en él.
     *
     * @return array{0: Taller, 1: Usuario}
     */
    private function tallerEnPro(): array
    {
        $taller = $this->tallerConDueno('Bordados Xela', $this->pro);
        $dueno = $this->duenoDe($taller);
        $this->trabajarEn($taller, $dueno);

        return [$taller, $dueno];
    }

    public function test_si_lo_que_usa_cabe_pasa_al_plan_gratis_sin_cobro_y_queda_en_la_bitacora(): void
    {
        [$taller, $dueno] = $this->tallerEnPro();
        $superAdmin = $this->crearInterno();
        $this->crearMiembro($taller, ClaveRol::Ventas);
        $anterior = $taller->suscripcionVigente()->firstOrFail();

        $nueva = $this->baja()->bajar($taller, $dueno);

        $this->assertFalse($anterior->refresh()->vigente);
        $this->assertTrue($nueva->vigente);
        $this->assertSame($this->gratis->id, $nueva->plan_id);
        $this->assertSame('sin_cobro', $nueva->ciclo);
        $this->assertSame(0, $nueva->monto_centavos);
        $this->assertNull($nueva->proximo_cobro_el);
        $this->assertSame($nueva->id, $taller->suscripcionVigente()->firstOrFail()->id);

        $this->contexto()->usarPlataforma();
        $registro = RegistroAuditoria::query()->where('evento', 'taller.plan_cambiado')->sole();
        $this->assertSame($dueno->id, $registro->usuario_id);
        $this->assertSame('Cambió el plan de Bordados Xela a Gratis', $registro->descripcion);
        $this->assertSame('Ciclo: Sin cobro. Lo pidió el propio taller: canceló su suscripción.', $registro->detalle);
        $this->assertSame('pro', $registro->datos['plan_anterior']);

        $this->assertSame('Tu taller pasó al plan Gratis. Podés volver a pedir un plan de pago cuando quieras.', Notificacion::query()->where('usuario_id', $dueno->id)->where('tipo', 'plan.baja_a_gratis')->sole()->titulo);
        $this->assertSame('Bordados Xela canceló su suscripción y pasó al plan Gratis.', Notificacion::query()->where('usuario_id', $superAdmin->id)->where('tipo', 'plan.baja_a_gratis')->sole()->titulo);
    }

    public function test_justo_en_el_limite_todavia_cabe(): void
    {
        [$taller, $dueno] = $this->tallerEnPro();
        $this->crearMiembro($taller, ClaveRol::Ventas);
        $this->crearMaquinas($taller, 3);
        $this->crearPedidosDelMes($taller, 20);

        $this->assertSame([], $this->baja()->excesos($taller, $this->gratis));
        $this->baja()->bajar($taller, $dueno);

        $this->assertSame($this->gratis->id, $taller->suscripcionVigente()->firstOrFail()->plan_id);
    }

    public function test_si_no_cabe_dice_exactamente_que_hay_que_reducir_y_no_cambia_nada(): void
    {
        [$taller, $dueno] = $this->tallerEnPro();
        foreach ([ClaveRol::Ventas, ClaveRol::Gerente, ClaveRol::Operario, ClaveRol::Ventas] as $rol) {
            $this->crearMiembro($taller, $rol);
        }
        $this->crearMaquinas($taller, 2);
        $this->crearMaquinas($taller, 5);
        $this->crearPedidosDelMes($taller, 21);
        $vigente = $taller->suscripcionVigente()->firstOrFail();

        $mensaje = $this->mensajeDe(fn () => $this->baja()->bajar($taller, $dueno), 'plan');

        $this->assertStringContainsString('Tenés 5 usuarios y el plan Gratis permite 2. Desactivá 3 en Usuarios y roles.', $mensaje);
        $this->assertStringContainsString('Tenés 7 máquinas y el plan Gratis permite 3. Quitá 4 en Máquinas.', $mensaje);
        $this->assertStringContainsString('Este mes registraste 21 pedidos y el plan Gratis permite 20. Podés pasar a ese plan desde el 1 de enero.', $mensaje);

        $this->assertTrue($vigente->refresh()->vigente);
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'taller.plan_cambiado')->count());
    }

    public function test_un_solo_exceso_dice_solo_ese(): void
    {
        [$taller] = $this->tallerEnPro();
        $this->crearMiembro($taller, ClaveRol::Ventas);
        $this->crearMiembro($taller, ClaveRol::Operario);

        $this->assertSame(
            ['Tenés 3 usuarios y el plan Gratis permite 2. Desactivá 1 en Usuarios y roles.'],
            $this->baja()->excesos($taller, $this->gratis),
        );
    }

    public function test_no_cuentan_los_usuarios_desactivados_pero_si_las_invitaciones_pendientes(): void
    {
        [$taller] = $this->tallerEnPro();
        $this->crearMiembro($taller, ClaveRol::Ventas, EstadoMembresia::Desactivado);
        $this->crearMiembro($taller, ClaveRol::Operario, EstadoMembresia::Desactivado);

        $this->assertSame([], $this->baja()->excesos($taller, $this->gratis));

        $this->crearMiembro($taller, ClaveRol::Ventas, EstadoMembresia::Pendiente);
        $this->crearMiembro($taller, ClaveRol::Operario, EstadoMembresia::Pendiente);

        $this->assertCount(1, $this->baja()->excesos($taller, $this->gratis));
    }

    public function test_un_limite_vacio_es_sin_limite(): void
    {
        [$taller] = $this->tallerEnPro();
        $this->gratis->forceFill(['limite_usuarios' => null, 'limite_maquinas' => null, 'limite_pedidos_mes' => null])->save();
        $this->crearMiembro($taller, ClaveRol::Ventas);
        $this->crearMiembro($taller, ClaveRol::Operario);
        $this->crearMaquinas($taller, 30);
        $this->crearPedidosDelMes($taller, 40);

        $this->assertSame([], $this->baja()->excesos($taller, $this->gratis->refresh()));
    }

    public function test_no_cuenta_lo_de_otro_taller(): void
    {
        [$taller] = $this->tallerEnPro();
        $this->contexto()->usarPlataforma();
        $otro = $this->tallerConDueno('Otro', $this->pro);
        $this->crearMaquinas($otro, 9);
        $this->crearPedidosDelMes($otro, 30);
        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->assertSame([], $this->baja()->excesos($taller, $this->gratis));
    }

    public function test_un_taller_que_ya_esta_en_gratis_no_baja_de_nuevo(): void
    {
        $taller = $this->tallerConDueno('Bordados Xela');
        $dueno = $this->duenoDe($taller);
        $this->trabajarEn($taller, $dueno);

        $this->assertSame('Tu taller ya está en el plan Gratis.', $this->mensajeDe(fn () => $this->baja()->bajar($taller, $dueno), 'plan'));
    }

    public function test_con_una_solicitud_abierta_primero_hay_que_cancelarla(): void
    {
        [$taller, $dueno] = $this->tallerEnPro();
        app(SolicitudesDePlan::class)->solicitar($taller, $dueno, $this->pro->uuid, 'anual', null);

        $this->assertSame('Tenés una solicitud en revisión. Cancelala antes de pasar al plan Gratis.', $this->mensajeDe(fn () => $this->baja()->bajar($taller, $dueno), 'solicitud'));
        $this->assertSame($this->pro->id, $taller->suscripcionVigente()->firstOrFail()->plan_id);
    }

    public function test_sin_plan_gratis_no_hay_a_donde_bajar(): void
    {
        [$taller, $dueno] = $this->tallerEnPro();
        $this->gratis->delete();

        $this->assertStringStartsWith('El plan Gratis no está disponible', $this->mensajeDe(fn () => $this->baja()->bajar($taller, $dueno), 'plan'));
    }

    public function test_dentro_de_una_sesion_de_entrar_como_el_taller_no_se_baja(): void
    {
        [$taller, $dueno] = $this->tallerEnPro();
        $soporte = $this->crearInterno(ClaveRol::Soporte);
        app(GestorSesiones::class)->emitirImpersonacion($dueno, $soporte, $taller->id, 'Ayudar con el plan', request(), 60);

        $this->assertSame('No se puede hacer mientras estás dentro del taller como soporte de Crokis.', $this->mensajeDe(fn () => $this->baja()->bajar($taller, $dueno), 'impersonacion'));
        $this->assertSame($this->pro->id, $taller->suscripcionVigente()->firstOrFail()->plan_id);
        $this->assertSame(1, Suscripcion::query()->where('taller_id', $taller->id)->count());
    }
}
