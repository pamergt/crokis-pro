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
use App\Services\Acceso\GestorSesiones;
use App\Services\Plataforma\Planes\SolicitudesDePlan;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * El lado del taller del flujo «subir de plan»: la solicitud con su factura, el
 * cupón, las reglas que la frenan y los avisos. Todo se prueba con el ámbito del
 * taller, como llega en una petición real.
 */
class SolicitudesDePlanTest extends PruebaDePlanes
{
    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->gratis();
        $this->pro = $this->pro();
    }

    private function solicitudes(): SolicitudesDePlan
    {
        return app(SolicitudesDePlan::class);
    }

    /**
     * Un taller en Gratis, con su dueño trabajando en él.
     *
     * @return array{0: Taller, 1: Usuario}
     */
    private function tallerEnGratis(string $nombre = 'Bordados Xela'): array
    {
        $taller = $this->tallerConDueno($nombre);
        $dueno = $this->duenoDe($taller);

        return [$taller, $dueno];
    }

    private function solicitar(Taller $taller, Usuario $dueno, ?Plan $plan = null, string $ciclo = 'mensual', ?string $cupon = null): Suscripcion
    {
        $this->trabajarEn($taller, $dueno);

        return $this->solicitudes()->solicitar($taller, $dueno, ($plan ?? $this->pro)->uuid, $ciclo, $cupon);
    }

    public function test_la_solicitud_es_una_suscripcion_pendiente_que_no_es_la_vigente_con_su_factura(): void
    {
        $taller = $this->tallerConDueno('Bordados Xela', $this->pro);
        $dueno = $this->duenoDe($taller);

        $solicitud = $this->solicitar($taller, $dueno, ciclo: 'anual');

        $solicitud->refresh();
        $this->assertFalse($solicitud->vigente);
        $this->assertSame(EstadoSuscripcion::Pendiente, $solicitud->estado);
        $this->assertSame(EstadoDeSolicitud::Abierta, $solicitud->solicitud_estado);
        $this->assertSame($this->pro->id, $solicitud->plan_id);
        $this->assertSame('anual', $solicitud->ciclo);
        $this->assertSame(349_000, $solicitud->monto_centavos);
        $this->assertSame($dueno->id, $solicitud->solicitada_por_id);
        $this->assertEquals(now(), $solicitud->solicitada_at);
        $this->assertNull($solicitud->proximo_cobro_el);

        // Q 3,490.00 + 12 % de IVA (Q 418.80) = Q 3,908.80, pendiente y ligada a la solicitud.
        $factura = Factura::query()->where('suscripcion_id', $solicitud->id)->sole();
        $this->assertSame('pendiente', $factura->estado);
        $this->assertSame(349_000, $factura->subtotal_centavos);
        $this->assertSame(41_880, $factura->iva_centavos);
        $this->assertSame(390_880, $factura->total_centavos);
        $this->assertSame('Crokis Pro · Taller — plan anual', $factura->concepto);
        $this->assertSame($taller->id, $factura->taller_id);
    }

    public function test_el_plan_vigente_no_cambia_hasta_que_crokis_confirme(): void
    {
        $taller = $this->tallerConDueno('Bordados Xela', $this->pro);
        $vigente = $taller->suscripcionVigente()->firstOrFail();

        $this->solicitar($taller, $this->duenoDe($taller), ciclo: 'anual');

        $despues = $taller->suscripcionVigente()->firstOrFail();
        $this->assertSame($vigente->id, $despues->id);
        $this->assertSame('mensual', $despues->ciclo);
        $this->assertTrue($despues->vigente);
        $this->assertSame(1, Suscripcion::query()->where('taller_id', $taller->id)->vigentes()->count());
    }

    public function test_el_monto_lo_calcula_el_servidor_con_el_cupon_y_no_gasta_el_uso(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $cupon = $this->cupon('BIENVENIDA', ['valor' => 20, 'limite_usos' => 5]);

        $solicitud = $this->solicitar($taller, $dueno, cupon: ' bienvenida ');

        // 20 % menos sobre Q 349.00 es Q 279.20; el IVA del 12 % es Q 33.50 (redondeado) y el total Q 312.70.
        $this->assertSame($cupon->id, $solicitud->cupon_id);
        $factura = Factura::query()->where('suscripcion_id', $solicitud->id)->sole();
        $this->assertSame(27_920, $factura->subtotal_centavos);
        $this->assertSame(3_350, $factura->iva_centavos);
        $this->assertSame(31_270, $factura->total_centavos);

        // El uso se consume al confirmar el pago, no al pedir.
        $this->assertSame(0, $cupon->refresh()->usos);
    }

    public function test_un_cupon_de_meses_gratis_deja_el_primer_cobro_en_cero(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $this->cupon('REGALO', ['tipo' => 'meses_gratis', 'valor' => 1]);

        $solicitud = $this->solicitar($taller, $dueno, cupon: 'REGALO');

        $factura = Factura::query()->where('suscripcion_id', $solicitud->id)->sole();
        $this->assertSame([0, 0, 0], [$factura->subtotal_centavos, $factura->iva_centavos, $factura->total_centavos]);
        $this->assertSame(34_900, $solicitud->monto_centavos, 'El monto de la suscripción es el precio del plan; el descuento vive en la factura.');
    }

    public function test_solo_puede_haber_una_solicitud_abierta_por_taller(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $primera = $this->solicitar($taller, $dueno);

        $mensaje = $this->mensajeDe(fn () => $this->solicitudes()->solicitar($taller, $dueno, $this->pro->uuid, 'anual', null), 'solicitud');

        $this->assertSame('Ya tenés una solicitud en revisión. Cancelala o esperá a que Crokis la confirme.', $mensaje);
        $this->assertSame(1, Suscripcion::query()->solicitudesAbiertas()->count());
        $this->assertSame(1, Factura::query()->count());
        $this->assertSame($primera->id, $this->solicitudes()->abierta($taller)->id);
    }

    public function test_la_base_tampoco_admite_dos_solicitudes_abiertas_ni_una_abierta_que_sea_la_vigente(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $this->solicitar($taller, $dueno);
        $this->contexto()->usarPlataforma();

        $this->expectException(UniqueConstraintViolationException::class);

        $otra = new Suscripcion(['taller_id' => $taller->id, 'plan_id' => $this->pro->id, 'ciclo' => 'anual', 'estado' => 'pendiente', 'vigente' => false, 'inicia_el' => today()]);
        $otra->forceFill(['solicitada_at' => now(), 'solicitud_estado' => 'abierta'])->save();
    }

    public function test_una_solicitud_abierta_nunca_es_la_vigente(): void
    {
        [$taller] = $this->tallerEnGratis();

        $this->expectException(QueryException::class);

        DB::table('plataforma.suscripciones')->where('taller_id', $taller->id)->update(['solicitada_at' => now(), 'solicitud_estado' => 'abierta']);
    }

    public function test_solo_se_piden_planes_de_pago_visibles_y_con_un_ciclo_mensual_o_anual(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $this->trabajarEn($taller, $dueno);
        $oculto = $this->multi();
        $eliminado = $this->plan('viejo', ['nombre' => 'Viejo', 'precio_mensual_centavos' => 10_000, 'precio_anual_centavos' => 100_000]);
        $eliminado->delete();
        $sinAnual = $this->plan('sinanual', ['nombre' => 'Sin anual', 'precio_mensual_centavos' => 10_000, 'precio_anual_centavos' => 0]);

        $pedir = fn (string $plan, string $ciclo = 'mensual') => fn () => $this->solicitudes()->solicitar($taller, $dueno, $plan, $ciclo, null);

        $this->assertSame('Ese plan no está disponible. Elegí uno de la lista.', $this->mensajeDe($pedir($this->gratis()->uuid), 'plan'));
        $this->assertSame('Ese plan no está disponible. Elegí uno de la lista.', $this->mensajeDe($pedir($oculto->uuid), 'plan'));
        $this->assertSame('Ese plan no está disponible. Elegí uno de la lista.', $this->mensajeDe($pedir($eliminado->uuid), 'plan'));
        $this->assertSame('Ese plan no está disponible. Elegí uno de la lista.', $this->mensajeDe($pedir('no-es-un-uuid'), 'plan'));
        $this->assertStringContainsString('no tiene precio anual', $this->mensajeDe($pedir($sinAnual->uuid, 'anual'), 'ciclo'));

        foreach (['prueba', 'sin_cobro', 'semanal', ''] as $ciclo) {
            $this->assertSame('Elegí si lo querés mensual o anual.', $this->mensajeDe($pedir($this->pro->uuid, $ciclo), 'ciclo'));
        }

        $this->assertSame(0, Suscripcion::query()->solicitudesAbiertas()->count());
    }

    public function test_con_la_oferta_solo_gratis_no_se_pide_nada(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $this->soloGratis();

        $this->trabajarEn($taller, $dueno);

        $this->assertSame('Por ahora no hay planes de pago disponibles.', $this->mensajeDe(fn () => $this->solicitudes()->solicitar($taller, $dueno, $this->pro->uuid, 'mensual', null), 'plan'));
        $this->assertCount(0, $this->solicitudes()->planesSolicitables());
    }

    public function test_el_plan_vigente_con_su_ciclo_no_se_puede_pedir_de_nuevo_pero_otro_ciclo_si(): void
    {
        $taller = $this->tallerConDueno('Bordados Xela', $this->pro, 'mensual');
        $dueno = $this->duenoDe($taller);
        $this->trabajarEn($taller, $dueno);

        $this->assertSame('Ya tenés ese plan con ese ciclo de cobro.', $this->mensajeDe(fn () => $this->solicitudes()->solicitar($taller, $dueno, $this->pro->uuid, 'mensual', null), 'plan'));

        $anual = $this->solicitudes()->solicitar($taller, $dueno, $this->pro->uuid, 'anual', null);
        $this->assertSame('anual', $anual->ciclo);
    }

    public function test_un_taller_con_la_suscripcion_cancelada_puede_pedir_el_mismo_plan(): void
    {
        $taller = $this->tallerConDueno('Bordados Xela', $this->pro, 'mensual');
        $taller->suscripcionVigente()->update(['estado' => 'cancelada', 'cancelada_at' => now()]);

        $solicitud = $this->solicitar($taller, $this->duenoDe($taller));

        $this->assertSame(EstadoDeSolicitud::Abierta, $solicitud->refresh()->solicitud_estado);
    }

    public function test_cada_cupon_que_no_sirve_dice_por_que(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $multi = $this->multi();
        $this->cupon('PAUSADO', ['activo' => false]);
        $this->cupon('VENCIDO', ['valido_desde' => '2026-10-01', 'valido_hasta' => '2026-11-30']);
        $this->cupon('FUTURO', ['valido_desde' => '2027-01-05', 'valido_hasta' => '2027-03-01']);
        $this->cupon('AGOTADO', ['limite_usos' => 3, 'usos' => 3]);
        $this->cupon('DELMULTI', plan: $multi);

        $pedir = fn (string $codigo) => fn () => $this->solicitudes()->solicitar($taller, $dueno, $this->pro->uuid, 'mensual', $codigo);
        $this->trabajarEn($taller, $dueno);

        $this->assertSame('Ese cupón no existe. Revisá que esté bien escrito.', $this->mensajeDe($pedir('NOEXISTE'), 'cupon'));
        $this->assertSame('Ese cupón no existe. Revisá que esté bien escrito.', $this->mensajeDe($pedir("'; DROP TABLE--"), 'cupon'));
        $this->assertSame('Ese cupón no está activo.', $this->mensajeDe($pedir('PAUSADO'), 'cupon'));
        $this->assertSame('Ese cupón venció el 30 de noviembre de 2026.', $this->mensajeDe($pedir('vencido'), 'cupon'));
        $this->assertSame('Ese cupón todavía no está vigente: empieza el 5 de enero de 2027.', $this->mensajeDe($pedir('FUTURO'), 'cupon'));
        $this->assertSame('Ese cupón ya no tiene usos disponibles.', $this->mensajeDe($pedir('AGOTADO'), 'cupon'));
        $this->assertSame('Ese cupón no aplica al plan Crokis Pro · Taller.', $this->mensajeDe($pedir('DELMULTI'), 'cupon'));

        $this->assertSame(0, Suscripcion::query()->solicitudesAbiertas()->count(), 'Con un cupón inválido no se crea nada.');
    }

    public function test_una_solicitud_abierta_de_otro_taller_reserva_el_ultimo_uso_del_cupon(): void
    {
        [$primero, $duenoPrimero] = $this->tallerEnGratis('Primero');
        [$segundo, $duenoSegundo] = $this->tallerEnGratis('Segundo');
        $cupon = $this->cupon('UNSOLO', ['limite_usos' => 1]);

        $this->solicitar($primero, $duenoPrimero, cupon: 'UNSOLO');

        $mensaje = $this->mensajeDe(function () use ($segundo, $duenoSegundo): void {
            $this->trabajarEn($segundo, $duenoSegundo);
            $this->solicitudes()->solicitar($segundo, $duenoSegundo, $this->pro->uuid, 'mensual', 'UNSOLO');
        }, 'cupon');

        $this->assertSame('Ese cupón ya no tiene usos disponibles.', $mensaje);
        $this->assertSame(0, $cupon->refresh()->usos);
    }

    public function test_pasados_diez_intentos_fallidos_se_frena_al_taller_un_rato(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $this->trabajarEn($taller, $dueno);

        for ($i = 0; $i < 10; $i++) {
            $this->mensajeDe(fn () => $this->solicitudes()->validarCupon($taller, $this->pro, "NOEXISTE{$i}"), 'cupon');
        }

        $this->assertStringStartsWith('Probaste muchos códigos seguidos.', $this->mensajeDe(fn () => $this->solicitudes()->validarCupon($taller, $this->pro, 'NOEXISTE'), 'cupon'));
    }

    public function test_deja_su_registro_en_la_bitacora(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $this->cupon('BIENVENIDA');

        $solicitud = $this->solicitar($taller, $dueno, cupon: 'BIENVENIDA');

        $this->contexto()->usarPlataforma();
        $registro = RegistroAuditoria::query()->where('evento', 'plan.solicitud_creada')->sole();
        $this->assertSame('Pidió pasar Bordados Xela a Crokis Pro · Taller', $registro->descripcion);
        $this->assertSame($dueno->id, $registro->usuario_id);
        $this->assertSame($taller->id, $registro->taller_id);
        $this->assertSame($solicitud->id, $registro->sujeto_id);
        $this->assertSame('BIENVENIDA', $registro->datos['cupon']);
        $this->assertSame(17_450 + 2_094, $registro->datos['total_centavos']);
    }

    public function test_avisa_al_equipo_que_gestiona_planes_y_al_dueno_del_taller_y_a_nadie_mas(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);
        $superAdmin = $this->crearInterno();
        $soporte = $this->crearInterno(ClaveRol::Soporte);
        $inactivo = $this->crearInterno();
        $inactivo->forceFill(['estado' => 'desactivado'])->save();
        $ajeno = $this->tallerConDueno('Otro taller');

        $this->solicitar($taller, $dueno, ciclo: 'anual');

        $this->contexto()->usarPlataforma();
        $equipo = Notificacion::query()->where('usuario_id', $superAdmin->id)->where('tipo', 'plan.solicitud_nueva')->sole();
        $this->assertSame('Bordados Xela pidió pasar a Crokis Pro · Taller, anual: pago pendiente.', $equipo->titulo);
        $this->assertNull($equipo->taller_id);
        $this->assertStringEndsWith('/admin/planes/suscripciones', $equipo->url);

        $propio = Notificacion::query()->where('usuario_id', $dueno->id)->where('tipo', 'plan.solicitud_recibida')->sole();
        $this->assertStringContainsString('Recibimos tu solicitud para pasar a Crokis Pro · Taller, anual', $propio->titulo);
        $this->assertSame($taller->id, $propio->taller_id);

        foreach ([$soporte, $inactivo, $gerente, $this->duenoDe($ajeno)] as $persona) {
            $this->assertSame(0, Notificacion::query()->where('usuario_id', $persona->id)->count(), "{$persona->nombre} no debía recibir aviso.");
        }
    }

    public function test_dentro_de_una_sesion_de_entrar_como_el_taller_no_se_puede_pedir(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $this->trabajarEn($taller, $dueno);

        // La petición lleva una sesión de impersonación: quien del equipo está detrás es Soporte.
        $soporte = $this->crearInterno(ClaveRol::Soporte);
        app(GestorSesiones::class)->emitirImpersonacion($dueno, $soporte, $taller->id, 'Ayudar con el plan', request(), 60);

        $mensaje = $this->mensajeDe(fn () => app(SolicitudesDePlan::class)->solicitar($taller, $dueno, $this->pro->uuid, 'mensual', null), 'impersonacion');

        $this->assertSame('No se puede hacer mientras estás dentro del taller como soporte de Crokis.', $mensaje);
        $this->assertSame(0, Suscripcion::query()->solicitudesAbiertas()->count());
        $this->assertSame(0, Factura::query()->count());
    }

    public function test_el_taller_retira_su_solicitud_y_puede_pedir_otra(): void
    {
        [$taller, $dueno] = $this->tallerEnGratis();
        $superAdmin = $this->crearInterno();
        $solicitud = $this->solicitar($taller, $dueno);

        $this->solicitudes()->cancelar($taller, $dueno);

        $solicitud->refresh();
        $this->assertSame(EstadoDeSolicitud::Cancelada, $solicitud->solicitud_estado);
        $this->assertSame(EstadoSuscripcion::Cancelada, $solicitud->estado);
        $this->assertFalse($solicitud->vigente);
        $this->assertNotNull($solicitud->solicitud_resuelta_at);
        $this->assertSame('anulada', Factura::query()->where('suscripcion_id', $solicitud->id)->sole()->estado);
        $this->assertNull($this->solicitudes()->abierta($taller));

        $this->contexto()->usarPlataforma();
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.solicitud_cancelada')->count());
        $this->assertSame('Bordados Xela retiró su solicitud de pasar a Crokis Pro · Taller.', Notificacion::query()->where('usuario_id', $superAdmin->id)->where('tipo', 'plan.solicitud_cancelada')->sole()->titulo);

        $this->trabajarEn($taller, $dueno);
        $nueva = $this->solicitudes()->solicitar($taller, $dueno, $this->pro->uuid, 'anual', null);
        $this->assertNotSame($solicitud->id, $nueva->id);
    }

    public function test_no_se_retira_una_solicitud_que_no_existe_ni_la_de_otro_taller(): void
    {
        [$propio, $dueno] = $this->tallerEnGratis('Propio');
        [$ajeno, $duenoAjeno] = $this->tallerEnGratis('Ajeno');
        $this->solicitar($ajeno, $duenoAjeno);

        $this->trabajarEn($propio, $dueno);

        $this->assertNull($this->solicitudes()->abierta($propio));
        $this->assertSame('No tenés ninguna solicitud en revisión.', $this->mensajeDe(fn () => $this->solicitudes()->cancelar($propio, $dueno), 'solicitud'));

        $this->contexto()->usarPlataforma();
        $this->assertSame(1, Suscripcion::query()->solicitudesAbiertas()->count(), 'La solicitud del otro taller sigue abierta.');
    }

    public function test_un_taller_no_ve_la_solicitud_de_otro(): void
    {
        [$propio, $dueno] = $this->tallerEnGratis('Propio');
        [$ajeno, $duenoAjeno] = $this->tallerEnGratis('Ajeno');
        $this->solicitar($ajeno, $duenoAjeno);

        $this->trabajarEn($propio, $dueno);

        $this->assertSame(0, Suscripcion::query()->solicitudesAbiertas()->count());
        $this->assertSame(0, Factura::query()->count());
    }
}
