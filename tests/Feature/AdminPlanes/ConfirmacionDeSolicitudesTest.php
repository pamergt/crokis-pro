<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeSolicitud;
use App\Enums\EstadoSuscripcion;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\Notificacion;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Plataforma\Planes\ConfirmacionDeSolicitudes;
use App\Services\Plataforma\Planes\SolicitudesDePlan;
use Illuminate\Support\Carbon;

/**
 * El lado de Crokis del flujo «subir de plan»: marcar pagada una solicitud la
 * activa; rechazarla la cierra. Todo en una transacción, una sola vez.
 */
class ConfirmacionDeSolicitudesTest extends PruebaDePlanes
{
    private Plan $pro;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->gratis();
        $this->pro = $this->pro();
        $this->admin = $this->crearInterno();
    }

    private function confirmacion(): ConfirmacionDeSolicitudes
    {
        return app(ConfirmacionDeSolicitudes::class);
    }

    /**
     * Un taller en Gratis que pide Pro; la solicitud queda abierta y el ámbito vuelve al de la plataforma.
     *
     * @return array{0: Taller, 1: Suscripcion}
     */
    private function conSolicitud(string $nombre = 'Bordados Xela', string $ciclo = 'anual', ?string $cupon = null, ?Plan $desde = null): array
    {
        $taller = $this->tallerConDueno($nombre, $desde);
        $dueno = $this->duenoDe($taller);

        $this->trabajarEn($taller, $dueno);
        $solicitud = app(SolicitudesDePlan::class)->solicitar($taller, $dueno, $this->pro->uuid, $ciclo, $cupon);
        $this->contexto()->usarPlataforma();

        return [$taller, $solicitud];
    }

    public function test_marcar_pagada_cierra_la_vigente_y_deja_la_solicitud_como_la_vigente_al_dia(): void
    {
        [$taller, $solicitud] = $this->conSolicitud();
        $anterior = $taller->suscripcionVigente()->firstOrFail();

        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->confirmacion()->activar($solicitud, $this->admin);

        $this->assertFalse($anterior->refresh()->vigente, 'La anterior queda de historial.');

        $solicitud->refresh();
        $this->assertTrue($solicitud->vigente);
        $this->assertSame(EstadoSuscripcion::AlDia, $solicitud->estado);
        $this->assertSame(EstadoDeSolicitud::Activada, $solicitud->solicitud_estado);
        $this->assertNotNull($solicitud->solicitud_resuelta_at);
        $this->assertSame('2026-12-05', $solicitud->inicia_el->toDateString());
        $this->assertSame('2027-12-05', $solicitud->proximo_cobro_el->toDateString());
        $this->assertSame(349_000, $solicitud->monto_centavos);
        $this->assertSame($solicitud->id, $taller->suscripcionVigente()->firstOrFail()->id);
        $this->assertSame(1, Suscripcion::query()->where('taller_id', $taller->id)->vigentes()->count());
    }

    public function test_el_ciclo_mensual_cobra_de_nuevo_en_un_mes(): void
    {
        [, $solicitud] = $this->conSolicitud(ciclo: 'mensual');

        $this->confirmacion()->activar($solicitud, $this->admin);

        $this->assertSame('2027-01-03', $solicitud->refresh()->proximo_cobro_el->toDateString());
        $this->assertSame(34_900, $solicitud->monto_centavos);
    }

    public function test_salda_la_factura_y_deja_su_registro_en_la_bitacora(): void
    {
        [$taller, $solicitud] = $this->conSolicitud();

        $this->confirmacion()->activar($solicitud, $this->admin);

        $factura = Factura::query()->where('suscripcion_id', $solicitud->id)->sole();
        $this->assertSame('pagada', $factura->estado);
        $this->assertNotNull($factura->pagada_at);

        $registro = RegistroAuditoria::query()->where('evento', 'taller.plan_cambiado')->sole();
        $this->assertSame($this->admin->id, $registro->usuario_id);
        $this->assertSame($taller->id, $registro->taller_id);
        $this->assertSame('Cambió el plan de Bordados Xela a Crokis Pro · Taller', $registro->descripcion);
        $this->assertSame('Ciclo: Anual. Lo pidió el taller y el equipo confirmó el pago.', $registro->detalle);
        $this->assertEquals(['plan_anterior' => 'gratis', 'plan_nuevo' => 'pro', 'ciclo' => 'anual', 'monto_centavos' => 349_000], $registro->datos);
    }

    public function test_avisa_al_dueno_del_taller_y_no_a_los_demas(): void
    {
        [$taller, $solicitud] = $this->conSolicitud();
        $dueno = $this->duenoDe($taller);
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);

        $this->confirmacion()->activar($solicitud, $this->admin);

        $aviso = Notificacion::query()->where('usuario_id', $dueno->id)->where('tipo', 'plan.solicitud_activada')->sole();
        $this->assertSame('Crokis confirmó tu pago: tu taller ya está en Crokis Pro · Taller, anual.', $aviso->titulo);
        $this->assertSame($taller->id, $aviso->taller_id);
        $this->assertSame(0, Notificacion::query()->where('usuario_id', $gerente->id)->count());
    }

    public function test_consume_un_uso_del_cupon_una_sola_vez_aunque_se_pulse_dos_veces(): void
    {
        $cupon = $this->cupon('BIENVENIDA', ['limite_usos' => 5]);
        [$taller, $solicitud] = $this->conSolicitud(cupon: 'BIENVENIDA');

        $this->confirmacion()->activar($solicitud, $this->admin);

        $mensaje = $this->mensajeDe(fn () => $this->confirmacion()->activar($solicitud, $this->admin), 'solicitud');
        $this->assertStringStartsWith('Esa solicitud ya no está abierta', $mensaje);

        $this->assertSame(1, $cupon->refresh()->usos);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'taller.plan_cambiado')->count());
        $this->assertSame(1, Notificacion::query()->where('tipo', 'plan.solicitud_activada')->count());
        $this->assertSame(1, Suscripcion::query()->where('taller_id', $taller->id)->vigentes()->count());
    }

    public function test_un_cupon_sin_limite_tambien_cuenta_sus_usos(): void
    {
        $cupon = $this->cupon('SINTOPE', ['limite_usos' => null]);
        [, $uno] = $this->conSolicitud('Uno', cupon: 'SINTOPE');
        [, $dos] = $this->conSolicitud('Dos', cupon: 'SINTOPE');

        $this->confirmacion()->activar($uno, $this->admin);
        $this->confirmacion()->activar($dos, $this->admin);

        $this->assertSame(2, $cupon->refresh()->usos);
    }

    public function test_si_el_cupon_se_agoto_mientras_tanto_no_se_activa_y_nada_cambia(): void
    {
        $cupon = $this->cupon('BIENVENIDA', ['limite_usos' => 1]);
        [$taller, $solicitud] = $this->conSolicitud(cupon: 'BIENVENIDA');
        $anterior = $taller->suscripcionVigente()->firstOrFail();

        // El equipo le subió el uso a mano: ya no queda ninguno.
        $cupon->forceFill(['usos' => 1])->save();

        $mensaje = $this->mensajeDe(fn () => $this->confirmacion()->activar($solicitud, $this->admin), 'solicitud');

        $this->assertStringStartsWith('El cupón BIENVENIDA ya no tiene usos disponibles.', $mensaje);
        $this->assertTrue($anterior->refresh()->vigente);
        $this->assertSame(EstadoDeSolicitud::Abierta, $solicitud->refresh()->solicitud_estado);
        $this->assertFalse($solicitud->vigente);
        $this->assertSame('pendiente', Factura::query()->where('suscripcion_id', $solicitud->id)->sole()->estado);
        $this->assertSame(1, $cupon->refresh()->usos);
    }

    public function test_no_se_activa_si_el_plan_ya_no_existe_o_la_oferta_es_solo_gratis(): void
    {
        [, $solicitud] = $this->conSolicitud('Uno');
        [, $otra] = $this->conSolicitud('Dos');

        $this->soloGratis();
        $this->assertStringContainsString('Solo Gratis', $this->mensajeDe(fn () => $this->confirmacion()->activar($solicitud, $this->admin), 'plan'));

        $this->pro->delete();
        $this->assertStringStartsWith('El plan de esta solicitud ya no existe.', $this->mensajeDe(fn () => $this->confirmacion()->activar($otra, $this->admin), 'solicitud'));

        $this->assertSame(2, Suscripcion::query()->solicitudesAbiertas()->count());
    }

    public function test_rechazar_cierra_la_solicitud_anula_la_factura_y_avisa_con_el_motivo(): void
    {
        $cupon = $this->cupon('BIENVENIDA', ['limite_usos' => 5]);
        [$taller, $solicitud] = $this->conSolicitud(cupon: 'BIENVENIDA');
        $anterior = $taller->suscripcionVigente()->firstOrFail();

        $this->confirmacion()->rechazar($solicitud, '  No recibimos el depósito  ', $this->admin);

        $solicitud->refresh();
        $this->assertSame(EstadoDeSolicitud::Rechazada, $solicitud->solicitud_estado);
        $this->assertSame('No recibimos el depósito', $solicitud->solicitud_motivo);
        $this->assertSame(EstadoSuscripcion::Cancelada, $solicitud->estado);
        $this->assertFalse($solicitud->vigente);
        $this->assertNotNull($solicitud->solicitud_resuelta_at);
        $this->assertSame('anulada', Factura::query()->where('suscripcion_id', $solicitud->id)->sole()->estado);
        $this->assertTrue($anterior->refresh()->vigente, 'El plan del taller sigue igual.');
        $this->assertSame(0, $cupon->refresh()->usos, 'Rechazar no gasta el cupón.');

        $registro = RegistroAuditoria::query()->where('evento', 'plan.solicitud_rechazada')->sole();
        $this->assertSame($this->admin->id, $registro->usuario_id);
        $this->assertSame('Motivo: No recibimos el depósito', $registro->detalle);

        $aviso = Notificacion::query()->where('usuario_id', $this->duenoDe($taller)->id)->where('tipo', 'plan.solicitud_rechazada')->sole();
        $this->assertSame('Crokis no pudo confirmar tu solicitud para pasar a Crokis Pro · Taller. Motivo: No recibimos el depósito. Tu plan sigue igual.', $aviso->titulo);

        // Ya cerrada: no se activa ni se rechaza de nuevo.
        $this->assertStringStartsWith('Esa solicitud ya no está abierta', $this->mensajeDe(fn () => $this->confirmacion()->activar($solicitud, $this->admin), 'solicitud'));
        $this->assertStringStartsWith('Esa solicitud ya no está abierta', $this->mensajeDe(fn () => $this->confirmacion()->rechazar($solicitud, 'Otra vez', $this->admin), 'solicitud'));
    }

    public function test_el_rechazo_pide_un_motivo_corto(): void
    {
        [, $solicitud] = $this->conSolicitud();

        foreach (['', '   ', 'no', str_repeat('a', 201)] as $motivo) {
            $this->assertSame('Contale al taller por qué (entre 5 y 200 caracteres).', $this->mensajeDe(fn () => $this->confirmacion()->rechazar($solicitud, $motivo, $this->admin), 'motivo'));
        }

        $this->assertSame(EstadoDeSolicitud::Abierta, $solicitud->refresh()->solicitud_estado);
    }

    public function test_una_solicitud_cancelada_por_el_taller_ya_no_se_activa(): void
    {
        [$taller, $solicitud] = $this->conSolicitud();

        $this->trabajarEn($taller, $this->duenoDe($taller));
        app(SolicitudesDePlan::class)->cancelar($taller, $this->duenoDe($taller));
        $this->contexto()->usarPlataforma();

        $this->assertStringStartsWith('Esa solicitud ya no está abierta', $this->mensajeDe(fn () => $this->confirmacion()->activar($solicitud, $this->admin), 'solicitud'));
        $this->assertFalse($solicitud->refresh()->vigente);
    }

    public function test_activar_una_solicitud_deja_el_resto_de_talleres_como_estaba(): void
    {
        [, $solicitud] = $this->conSolicitud('Uno');
        $otro = $this->tallerConDueno('Otro', $this->pro);
        $vigenteDelOtro = $otro->suscripcionVigente()->firstOrFail();

        $this->confirmacion()->activar($solicitud, $this->admin);

        $this->assertTrue($vigenteDelOtro->refresh()->vigente);
        $this->assertSame(2, Suscripcion::query()->vigentes()->count());
    }
}
