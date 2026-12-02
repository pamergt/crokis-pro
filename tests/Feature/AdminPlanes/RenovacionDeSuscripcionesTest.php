<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\ClaveRol;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\Notificacion;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Notifications\Plataforma\AvisoDeCobro;
use App\Services\Plataforma\Planes\GestorDeSuscripciones;
use App\Services\Plataforma\Planes\RenovacionDeSuscripciones;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * `crokis:renovar-suscripciones`: la factura de cada renovación, el fin de la
 * prueba, los avisos previo y de mora, lo que nunca se toca y que correrlo dos
 * veces el mismo día no duplica nada. Fecha fija: jueves 3 de diciembre de 2026,
 * 10:00 AM en Guatemala.
 */
class RenovacionDeSuscripcionesTest extends PruebaDePlanes
{
    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->gratis();
        $this->pro = $this->pro();
        $this->plan('multi', ['nombre' => 'Crokis Pro · Multitaller', 'precio_mensual_centavos' => 59_900, 'precio_anual_centavos' => 599_000]);
    }

    /**
     * Un taller con una suscripción de pago que cobra el día dado.
     *
     * @param  array<string, mixed>  $suscripcion
     */
    private function conCobro(string $nombre, string $cobraEl, string $ciclo = 'mensual', array $suscripcion = [], ?Plan $plan = null): Taller
    {
        $taller = $this->tallerConDueno($nombre, $plan ?? $this->pro, $ciclo);
        $taller->suscripcionVigente()->update(['proximo_cobro_el' => $cobraEl, ...$suscripcion]);

        return $taller;
    }

    private function correr(string $argumentos = ''): void
    {
        $this->artisan('crokis:renovar-suscripciones '.$argumentos)->assertSuccessful();
    }

    private function vigente(Taller $taller): Suscripcion
    {
        return Suscripcion::query()->where('taller_id', $taller->getKey())->vigentes()->sole();
    }

    /**
     * @return Collection<int, Factura>
     */
    private function facturasDe(Taller $taller)
    {
        return Factura::query()->where('taller_id', $taller->getKey())->orderBy('id')->get();
    }

    private function avisosDe(Taller $taller, string $tipo): int
    {
        return Notificacion::query()->where('taller_id', $taller->getKey())->where('tipo', $tipo)->count();
    }

    // --- Renovación ------------------------------------------------------------------

    public function test_una_renovacion_mensual_que_llega_a_su_dia_genera_la_factura_pendiente_y_pasa_a_pago_pendiente(): void
    {
        Notification::fake();
        $taller = $this->conCobro('Bordados Xela', '2026-12-03');
        $dueno = $this->duenoDe($taller);
        $super = $this->crearInterno();

        $this->correr();

        $factura = $this->facturasDe($taller)->sole();
        $this->assertSame('pendiente', $factura->estado);
        $this->assertSame(34_900, $factura->subtotal_centavos);
        $this->assertSame(4_188, $factura->iva_centavos);
        $this->assertSame(39_088, $factura->total_centavos);
        $this->assertSame(0, $factura->descuento_centavos);
        $this->assertSame('2026-12-03', $factura->fecha->toDateString());
        $this->assertSame('2026-12-03', $factura->periodo_inicia_el->toDateString());
        $this->assertSame('2027-01-02', $factura->periodo_termina_el->toDateString());
        $this->assertStringContainsString('renovación del plan mensual', $factura->concepto);
        $this->assertMatchesRegularExpression('/^CRK-\d{6}$/', $factura->numeroImpreso());
        $this->assertTrue(Factura::query()->whereKey($factura->getKey())->where('uuid', $factura->uuid)->exists());

        $suscripcion = $this->vigente($taller);
        $this->assertSame(EstadoSuscripcion::Pendiente, $suscripcion->estado);
        // El próximo cobro no se mueve hasta que se confirme el pago.
        $this->assertSame('2026-12-03', $suscripcion->proximo_cobro_el->toDateString());

        // El Dueño recibe el aviso en la campana y por correo; el equipo, un resumen.
        $this->assertSame(1, $this->avisosDe($taller, 'plan.factura_generada'));
        Notification::assertSentTo($dueno, AvisoDeCobro::class, fn (AvisoDeCobro $correo): bool => $correo->claveDeCorreo() === 'plan_factura_generada');
        $resumen = Notificacion::query()->where('usuario_id', $super->getKey())->where('tipo', 'plan.facturas_generadas')->sole();
        $this->assertStringContainsString('Se generó 1 factura nueva de suscripción: Bordados Xela', $resumen->titulo);

        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.factura_generada')->where('taller_id', $taller->getKey())->count());
    }

    public function test_el_aviso_de_la_factura_dice_el_numero_el_total_y_cuando_vence(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-03');

        $this->correr();

        $factura = $this->facturasDe($taller)->sole();
        $aviso = Notificacion::query()->where('taller_id', $taller->getKey())->where('tipo', 'plan.factura_generada')->sole();

        $this->assertSame("Ya está el comprobante de cobro {$factura->numeroImpreso()} de Crokis Pro · Taller por Q 390.88. Vence el 3 de diciembre de 2026.", $aviso->titulo);
    }

    public function test_correr_el_comando_dos_veces_el_mismo_dia_no_duplica_facturas_ni_avisos(): void
    {
        Notification::fake();
        $taller = $this->conCobro('Bordados Xela', '2026-12-03');
        $this->conCobro('Serigrafía La Ceiba', '2026-12-06');
        $this->crearInterno();

        $this->correr();
        $this->correr();
        $this->correr('--fecha=2026-12-03');

        $this->assertCount(1, $this->facturasDe($taller));
        $this->assertSame(1, Factura::query()->count());
        $this->assertSame(1, $this->avisosDe($taller, 'plan.factura_generada'));
        $this->assertSame(1, Notificacion::query()->where('tipo', 'plan.facturas_generadas')->count());
        Notification::assertSentToTimes($this->duenoDe($taller), AvisoDeCobro::class, 1);
        $this->assertSame(1, $this->avisosDe(Taller::query()->where('nombre', 'Serigrafía La Ceiba')->sole(), 'plan.renovacion_proxima'));
    }

    public function test_una_renovacion_anual_factura_el_ano_completo(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-03', 'anual');

        $this->correr();

        $factura = $this->facturasDe($taller)->sole();
        $this->assertSame(349_000, $factura->subtotal_centavos);
        $this->assertSame(41_880, $factura->iva_centavos);
        $this->assertSame(390_880, $factura->total_centavos);
        $this->assertSame('2026-12-03', $factura->periodo_inicia_el->toDateString());
        $this->assertSame('2027-12-02', $factura->periodo_termina_el->toDateString());
        $this->assertStringContainsString('renovación del plan anual', $factura->concepto);
        $this->assertSame(EstadoSuscripcion::Pendiente, $this->vigente($taller)->estado);
    }

    public function test_un_cobro_atrasado_se_factura_con_su_periodo_original(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-11-28');

        $this->correr();

        $factura = $this->facturasDe($taller)->sole();
        $this->assertSame('2026-12-03', $factura->fecha->toDateString());
        $this->assertSame('2026-11-28', $factura->periodo_inicia_el->toDateString());
        $this->assertSame('2026-12-27', $factura->periodo_termina_el->toDateString());
    }

    public function test_la_tarifa_nueva_del_plan_llega_en_la_renovacion(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-03');
        $this->pro->forceFill(['precio_mensual_centavos' => 40_000])->save();

        $this->correr();

        $this->assertSame(40_000, $this->facturasDe($taller)->sole()->subtotal_centavos);
        $this->assertSame(40_000, $this->vigente($taller)->monto_centavos);
    }

    public function test_el_cupon_de_porcentaje_descuenta_en_la_renovacion_y_la_factura_lo_dice(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-03');
        $cupon = $this->cupon('MITAD', ['tipo' => 'porcentaje', 'valor' => 50]);
        $taller->suscripcionVigente()->update(['cupon_id' => $cupon->getKey()]);

        $this->correr();

        $factura = $this->facturasDe($taller)->sole();
        $this->assertSame(17_450, $factura->subtotal_centavos);
        $this->assertSame(17_450, $factura->descuento_centavos);
        $this->assertSame('MITAD', $factura->cupon_codigo);
        $this->assertSame(2_094, $factura->iva_centavos);
        $this->assertSame(19_544, $factura->total_centavos);
        // El uso del cupón se contó al activar el plan: renovar no lo cuenta otra vez.
        $this->assertSame(0, $cupon->refresh()->usos);
    }

    public function test_el_cupon_de_monto_fijo_resta_de_cada_cobro_sin_bajar_de_cero(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-03');
        $enorme = $this->conCobro('Serigrafía La Ceiba', '2026-12-03');
        $taller->suscripcionVigente()->update(['cupon_id' => $this->cupon('MENOS50', ['tipo' => 'monto_fijo', 'valor' => 5_000])->getKey()]);
        $enorme->suscripcionVigente()->update(['cupon_id' => $this->cupon('GRANDE', ['tipo' => 'monto_fijo', 'valor' => 900_000])->getKey()]);

        $this->correr();

        $this->assertSame(29_900, $this->facturasDe($taller)->sole()->subtotal_centavos);
        $this->assertSame(5_000, $this->facturasDe($taller)->sole()->descuento_centavos);
        // Descuento total: no hay nada que cobrar.
        $this->assertSame(0, $this->facturasDe($enorme)->sole()->total_centavos);
    }

    public function test_un_cupon_vencido_ya_no_descuenta(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-03');
        $cupon = $this->cupon('VIEJO', ['tipo' => 'porcentaje', 'valor' => 50, 'valido_desde' => '2026-01-01', 'valido_hasta' => '2026-06-30']);
        $taller->suscripcionVigente()->update(['cupon_id' => $cupon->getKey()]);

        $this->correr();

        $factura = $this->facturasDe($taller)->sole();
        $this->assertSame(34_900, $factura->subtotal_centavos);
        $this->assertSame(0, $factura->descuento_centavos);
        $this->assertNull($factura->cupon_codigo);
    }

    public function test_los_meses_gratis_dejan_la_renovacion_sin_costo_y_la_suscripcion_al_dia(): void
    {
        Notification::fake();
        $taller = $this->conCobro('Bordados Xela', '2026-12-03', suscripcion: ['inicia_el' => '2026-11-03']);
        $taller->suscripcionVigente()->update(['cupon_id' => $this->cupon('GRATIS3', ['tipo' => 'meses_gratis', 'valor' => 3])->getKey()]);

        $this->correr();

        $factura = $this->facturasDe($taller)->sole();
        $this->assertSame(0, $factura->total_centavos);
        $this->assertSame('pagada', $factura->estado);
        $this->assertNotNull($factura->pagada_at);

        $suscripcion = $this->vigente($taller);
        $this->assertSame(EstadoSuscripcion::AlDia, $suscripcion->estado);
        $this->assertSame('2027-01-03', $suscripcion->proximo_cobro_el->toDateString());
        $this->assertSame(0, $this->avisosDe($taller, 'plan.factura_generada'));
        Notification::assertNothingSent();
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.renovacion_sin_cobro')->count());
    }

    public function test_los_numeros_de_factura_son_correlativos_en_toda_la_plataforma(): void
    {
        $uno = $this->conCobro('Bordados Xela', '2026-12-03');
        $dos = $this->conCobro('Serigrafía La Ceiba', '2026-12-03');

        $this->correr();

        $numeros = [$this->facturasDe($uno)->sole()->numero, $this->facturasDe($dos)->sole()->numero];
        sort($numeros);
        $this->assertSame($numeros[0] + 1, $numeros[1]);
    }

    public function test_un_periodo_no_se_factura_dos_veces_ni_con_una_insercion_directa(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-03');
        $this->correr();
        $primera = $this->facturasDe($taller)->sole();

        $repetida = fn (string $estado): Factura => Factura::query()->create([
            'taller_id' => $taller->getKey(), 'suscripcion_id' => $primera->suscripcion_id, 'fecha' => '2026-12-03',
            'concepto' => 'Otra', 'subtotal_centavos' => 100, 'iva_centavos' => 12, 'total_centavos' => 112,
            'estado' => $estado, 'periodo_inicia_el' => '2026-12-03', 'periodo_termina_el' => '2027-01-02',
        ]);

        // En un punto de guardado: la base deja abortada la transacción de la prueba tras el error.
        $this->assertThrows(fn () => DB::transaction(fn () => $repetida('pendiente')), UniqueConstraintViolationException::class);

        // Anulada la primera, el periodo se puede volver a facturar.
        $primera->forceFill(['estado' => 'anulada'])->save();
        $this->assertSame('pendiente', $repetida('pendiente')->estado);
    }

    // --- Fin de la prueba --------------------------------------------------------------

    public function test_al_terminar_la_prueba_pasa_a_mensual_con_el_primer_cobro_pendiente(): void
    {
        Notification::fake();
        $taller = $this->tallerConDueno('Bordados Xela', $this->pro);
        $taller->suscripcionVigente()->update([
            'ciclo' => 'prueba', 'estado' => 'prueba', 'monto_centavos' => 34_900,
            'inicia_el' => '2026-11-03', 'prueba_termina_el' => '2026-12-03', 'proximo_cobro_el' => '2026-12-03',
        ]);

        $this->correr();

        $suscripcion = $this->vigente($taller);
        $this->assertSame('mensual', $suscripcion->ciclo);
        $this->assertSame(EstadoSuscripcion::Pendiente, $suscripcion->estado);
        $this->assertSame(34_900, $suscripcion->monto_centavos);
        $this->assertSame('2026-12-03', $suscripcion->proximo_cobro_el->toDateString());

        $factura = $this->facturasDe($taller)->sole();
        $this->assertSame('pendiente', $factura->estado);
        $this->assertSame(39_088, $factura->total_centavos);
        $this->assertStringContainsString('primer cobro del plan mensual', $factura->concepto);
        $this->assertSame('2026-12-03', $factura->periodo_inicia_el->toDateString());
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.prueba_terminada')->count());
        Notification::assertSentTo($this->duenoDe($taller), AvisoDeCobro::class);

        // Idempotente: ya es una suscripción mensual con el pago pendiente.
        $this->correr();
        $this->assertCount(1, $this->facturasDe($taller));
    }

    public function test_una_prueba_que_todavia_no_termina_no_se_toca(): void
    {
        $taller = $this->tallerConDueno('Bordados Xela', $this->pro);
        $taller->suscripcionVigente()->update([
            'ciclo' => 'prueba', 'estado' => 'prueba', 'inicia_el' => '2026-11-04', 'prueba_termina_el' => '2026-12-04', 'proximo_cobro_el' => '2026-12-04',
        ]);

        $this->correr();

        $this->assertCount(0, $this->facturasDe($taller));
        $this->assertSame(EstadoSuscripcion::Prueba, $this->vigente($taller)->estado);
        $this->assertSame('prueba', $this->vigente($taller)->ciclo);
    }

    // --- Lo que nunca se toca ----------------------------------------------------------

    public function test_nunca_toca_el_plan_gratis_el_ciclo_sin_cobro_las_canceladas_ni_los_talleres_suspendidos(): void
    {
        $gratis = $this->tallerConDueno('Plan gratis', $this->gratis());
        $gratis->suscripcionVigente()->update(['proximo_cobro_el' => '2026-12-01']);

        $cortesia = $this->tallerConDueno('Cortesía', $this->pro, 'sin_cobro');
        $cortesia->suscripcionVigente()->update(['monto_centavos' => 0, 'proximo_cobro_el' => '2026-12-01']);

        $cancelada = $this->conCobro('Cancelada', '2026-12-01', suscripcion: ['estado' => 'cancelada']);

        $suspendido = $this->conCobro('Suspendido', '2026-12-03');
        $suspendido->forceFill(['estado' => EstadoTaller::Suspendido])->save();

        $pendiente = $this->conCobro('Taller pendiente de activar', '2026-12-03');
        $pendiente->forceFill(['estado' => EstadoTaller::Pendiente])->save();

        $solicitud = $this->tallerConDueno('Con solicitud', $this->gratis());
        $this->suscribir($solicitud, $this->pro, EstadoSuscripcion::Pendiente, ['vigente' => false, 'proximo_cobro_el' => '2026-12-01']);

        $this->correr();

        $this->assertSame(0, Factura::query()->count());
        $this->assertSame(0, Notificacion::query()->whereIn('tipo', ['plan.factura_generada', 'plan.renovacion_proxima', 'plan.pago_vencido'])->count());
        $this->assertSame(EstadoSuscripcion::AlDia, $this->vigente($gratis)->estado);
        $this->assertSame(EstadoSuscripcion::AlDia, $this->vigente($cortesia)->estado);
        $this->assertSame(EstadoSuscripcion::Cancelada, $this->vigente($cancelada)->estado);
        $this->assertSame(EstadoSuscripcion::AlDia, $this->vigente($suspendido)->estado);
    }

    public function test_un_cobro_lejano_no_hace_nada_todavia(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-07');

        $this->correr();

        $this->assertCount(0, $this->facturasDe($taller));
        $this->assertSame(0, $this->avisosDe($taller, 'plan.renovacion_proxima'));
    }

    public function test_un_plan_sin_precio_en_el_ciclo_no_se_factura_y_se_reporta(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-03', 'anual');
        $this->pro->forceFill(['precio_anual_centavos' => 0])->save();

        $this->artisan('crokis:renovar-suscripciones')
            ->expectsOutputToContain('sin precio en su ciclo')
            ->assertSuccessful();

        $this->assertCount(0, $this->facturasDe($taller));
        $this->assertSame(EstadoSuscripcion::AlDia, $this->vigente($taller)->estado);
    }

    // --- Aviso previo ------------------------------------------------------------------

    public function test_tres_dias_antes_avisa_una_sola_vez_que_el_plan_se_renueva(): void
    {
        Notification::fake();
        $taller = $this->conCobro('Bordados Xela', '2026-12-06');
        $dueno = $this->duenoDe($taller);

        $this->correr();

        $aviso = Notificacion::query()->where('usuario_id', $dueno->getKey())->where('tipo', 'plan.renovacion_proxima')->sole();
        $this->assertSame('Tu plan se renueva el 6 de diciembre de 2026 por Q 390.88.', $aviso->titulo);
        Notification::assertSentToTimes($dueno, AvisoDeCobro::class, 1);

        // Ni el mismo día ni los días siguientes lo repiten.
        $this->correr();
        $this->correr('--fecha=2026-12-04');
        $this->correr('--fecha=2026-12-05');

        $this->assertSame(1, $this->avisosDe($taller, 'plan.renovacion_proxima'));
        Notification::assertSentToTimes($dueno, AvisoDeCobro::class, 1);
        $this->assertCount(0, $this->facturasDe($taller));
    }

    public function test_el_aviso_previo_incluye_el_descuento_del_cupon(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-06');
        $taller->suscripcionVigente()->update(['cupon_id' => $this->cupon('MITAD', ['tipo' => 'porcentaje', 'valor' => 50])->getKey()]);

        $this->correr();

        $this->assertSame('Tu plan se renueva el 6 de diciembre de 2026 por Q 195.44.', Notificacion::query()->where('tipo', 'plan.renovacion_proxima')->sole()->titulo);
    }

    // --- Mora --------------------------------------------------------------------------

    public function test_cuando_el_pago_entra_en_mora_avisa_una_sola_vez_al_dueno(): void
    {
        Notification::fake();
        $taller = $this->conCobro('Bordados Xela', '2026-12-02', suscripcion: ['estado' => 'pendiente']);
        $dueno = $this->duenoDe($taller);

        $this->correr();
        $this->correr();
        $this->correr('--fecha=2026-12-04');

        $aviso = Notificacion::query()->where('usuario_id', $dueno->getKey())->where('tipo', 'plan.pago_vencido')->sole();
        $this->assertSame('El pago de Crokis Pro · Taller venció el 2 de diciembre de 2026. Regularizalo hasta el 9 de diciembre de 2026 para no perder la edición de tu taller.', $aviso->titulo);
        Notification::assertSentToTimes($dueno, AvisoDeCobro::class, 1);
        $this->assertCount(0, $this->facturasDe($taller));
    }

    public function test_el_dia_del_cobro_con_el_pago_pendiente_todavia_no_es_mora(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-03', suscripcion: ['estado' => 'pendiente']);

        $this->correr();

        $this->assertSame(0, $this->avisosDe($taller, 'plan.pago_vencido'));
    }

    // --- Pagar -------------------------------------------------------------------------

    public function test_al_marcar_la_factura_como_pagada_se_salda_el_periodo_y_se_avisa_al_dueno(): void
    {
        Notification::fake();
        $taller = $this->conCobro('Bordados Xela', '2026-12-03');
        $this->correr();
        $actor = $this->crearInterno();

        app(GestorDeSuscripciones::class)->marcarPagada($this->vigente($taller), $actor);

        $suscripcion = $this->vigente($taller);
        $this->assertSame(EstadoSuscripcion::AlDia, $suscripcion->estado);
        $this->assertSame('2027-01-03', $suscripcion->proximo_cobro_el->toDateString());
        $factura = $this->facturasDe($taller)->sole();
        $this->assertSame('pagada', $factura->estado);
        $this->assertNotNull($factura->pagada_at);
        $this->assertSame(1, $this->avisosDe($taller, 'plan.pago_confirmado'));
        Notification::assertSentTo($this->duenoDe($taller), AvisoDeCobro::class, fn (AvisoDeCobro $correo): bool => $correo->claveDeCorreo() === 'plan_pago_confirmado');

        // Y el mes siguiente vuelve a empezar el ciclo, sin tocar la factura saldada.
        $this->correr('--fecha=2027-01-03');
        $this->assertCount(2, $this->facturasDe($taller));
        $this->assertSame(['pagada', 'pendiente'], $this->facturasDe($taller)->pluck('estado')->all());
    }

    // --- Comando -----------------------------------------------------------------------

    public function test_el_comando_valida_sus_opciones_y_acepta_un_solo_taller(): void
    {
        $uno = $this->conCobro('Bordados Xela', '2026-12-03');
        $dos = $this->conCobro('Serigrafía La Ceiba', '2026-12-03');

        $this->artisan('crokis:renovar-suscripciones --fecha=03/12/2026')->assertExitCode(2);
        $this->artisan('crokis:renovar-suscripciones --taller=no-es-uuid')->assertExitCode(2);
        $this->artisan('crokis:renovar-suscripciones --taller='.fake()->uuid())->assertFailed();
        $this->assertSame(0, Factura::query()->count());

        $this->correr('--taller='.$uno->uuid);

        $this->assertCount(1, $this->facturasDe($uno));
        $this->assertCount(0, $this->facturasDe($dos));
    }

    public function test_el_comando_se_programa_a_las_6_30_de_guatemala_sin_traslaparse(): void
    {
        $evento = collect(app(Schedule::class)->events())
            ->first(fn ($evento): bool => str_contains($evento->command, 'crokis:renovar-suscripciones'));

        $this->assertNotNull($evento);
        $this->assertSame('30 6 * * *', $evento->expression);
        $this->assertSame('America/Guatemala', (string) $evento->timezone);
        $this->assertTrue($evento->withoutOverlapping);
        $this->assertTrue($evento->onOneServer);
    }

    // --- Zona horaria ------------------------------------------------------------------

    public function test_hoy_es_el_dia_de_cada_taller_y_no_el_del_servidor(): void
    {
        // 03:00 UTC del 3 de dic: en Guatemala todavía es el 2 (9:00 PM); en Tokio ya son las 12:00 del 3.
        Carbon::setTestNow(Carbon::parse('2026-12-03 03:00:00', 'UTC'));
        $guatemala = $this->conCobro('Taller en Guatemala', '2026-12-03');
        $tokio = $this->conCobro('Taller en Tokio', '2026-12-03');
        $tokio->forceFill(['zona_horaria' => 'Asia/Tokyo'])->save();

        $resumen = app(RenovacionDeSuscripciones::class)->renovar();

        $this->assertSame(1, $resumen->facturas);
        $this->assertCount(0, $this->facturasDe($guatemala));
        $this->assertCount(1, $this->facturasDe($tokio));
        // Al taller de Guatemala todavía le falta 1 día: le toca el aviso previo.
        $this->assertSame(1, $this->avisosDe($guatemala, 'plan.renovacion_proxima'));
    }

    public function test_la_fecha_pedida_se_lee_en_la_zona_del_taller(): void
    {
        $taller = $this->conCobro('Bordados Xela', '2026-12-10');

        $resumen = app(RenovacionDeSuscripciones::class)->renovar(CarbonImmutable::parse('2026-12-10'));

        $this->assertSame(1, $resumen->facturas);
        $this->assertCount(1, $this->facturasDe($taller));
    }

    // --- Resumen -----------------------------------------------------------------------

    public function test_el_equipo_recibe_un_solo_resumen_con_las_facturas_de_la_corrida(): void
    {
        $super = $this->crearInterno();
        $soporte = $this->crearInterno(ClaveRol::Soporte);
        foreach (['Uno', 'Dos', 'Tres', 'Cuatro'] as $nombre) {
            $this->conCobro($nombre, '2026-12-03');
        }

        $resumen = app(RenovacionDeSuscripciones::class)->renovar();

        $this->assertSame(4, $resumen->facturas);
        $aviso = Notificacion::query()->where('usuario_id', $super->getKey())->where('tipo', 'plan.facturas_generadas')->sole();
        $this->assertStringContainsString('Se generaron 4 facturas nuevas de suscripción:', $aviso->titulo);
        $this->assertStringContainsString('y 1 más', $aviso->titulo);
        // Soporte no gestiona planes: no recibe el resumen.
        $this->assertSame(0, Notificacion::query()->where('usuario_id', $soporte->getKey())->count());
    }

    public function test_sin_facturas_nuevas_el_equipo_no_recibe_nada(): void
    {
        $super = $this->crearInterno();
        $this->conCobro('Lejano', '2026-12-20');

        $this->correr();

        $this->assertSame(0, Notificacion::query()->where('usuario_id', $super->getKey())->count());
    }
}
