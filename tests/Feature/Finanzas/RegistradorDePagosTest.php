<?php

namespace Tests\Feature\Finanzas;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Enums\MedioDePago;
use App\Enums\TipoDeCobro;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Finanzas\Pago;
use App\Services\Auditoria\Bitacora;
use App\Services\Finanzas\RegistradorDePagos;
use App\Services\Finanzas\SaldoDePedido;
use App\Services\Finanzas\SaldoDePedidos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Registrar y anular pagos: el concepto que se decide solo, que un pago no se
 * edita ni se borra, la bitácora y quién alcanza qué pedido.
 */
class RegistradorDePagosTest extends TestCase
{
    use PruebaDeFinanzas;

    private RegistradorDePagos $registrador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararFinanzas();
        $this->registrador = $this->app->make(RegistradorDePagos::class);
    }

    private function cobrar(string $pedidoUuid, int $monto, TipoDeCobro $tipo = TipoDeCobro::Saldo, ?string $referencia = null): Pago
    {
        return $this->registrador->registrar($this->gerente, $pedidoUuid, $tipo, $monto, CarbonImmutable::parse('2026-12-01'), MedioDePago::Transferencia, $referencia);
    }

    // --- Concepto -----------------------------------------------------------------

    public function test_el_concepto_sale_del_tipo_el_monto_y_los_abonos_que_ya_habia(): void
    {
        $sinAbonos = SaldoDePedido::de(140_000, 0, 0);
        $conAbono = SaldoDePedido::de(140_000, 70_000, 1);

        $this->assertSame('Anticipo 50%', RegistradorDePagos::concepto(TipoDeCobro::Anticipo, 70_000, $sinAbonos));
        $this->assertSame('Anticipo 50%', RegistradorDePagos::concepto(TipoDeCobro::Anticipo, 140_000, $sinAbonos), 'El tipo anticipo manda aunque cubra todo.');
        $this->assertSame('Pago completo', RegistradorDePagos::concepto(TipoDeCobro::Saldo, 140_000, $sinAbonos));
        $this->assertSame('Saldo contra entrega', RegistradorDePagos::concepto(TipoDeCobro::Saldo, 70_000, $conAbono));
        $this->assertSame('Saldo contra entrega', RegistradorDePagos::concepto(TipoDeCobro::Parcial, 90_000, $conAbono), 'Cubrir el saldo (o más) lo salda aunque se haya elegido abono.');
        $this->assertSame('Abono parcial', RegistradorDePagos::concepto(TipoDeCobro::Parcial, 30_000, $conAbono));
        $this->assertSame('Abono parcial', RegistradorDePagos::concepto(TipoDeCobro::Saldo, 30_000, $sinAbonos), 'Pagar menos que el saldo es un abono.');
    }

    // --- Registrar ----------------------------------------------------------------

    public function test_registra_el_pago_con_todos_sus_datos_y_deja_bitacora(): void
    {
        $pedido = $this->pedido(['total' => 140_000]);
        $this->trabajarEn($this->taller, $this->gerente);

        $pago = $this->registrador->registrar($this->gerente, $pedido->uuid, TipoDeCobro::Anticipo, 70_000, CarbonImmutable::parse('2026-11-28'), MedioDePago::Cheque, '  0091  ');

        $this->assertNotNull($pago->uuid);
        $this->assertSame($pedido->getKey(), $pago->pedido_id);
        $this->assertSame($this->taller->getKey(), $pago->taller_id);
        $this->assertSame(TipoDeCobro::Anticipo, $pago->tipo);
        $this->assertSame(70_000, $pago->monto_centavos);
        $this->assertSame('2026-11-28', $pago->fecha->toDateString());
        $this->assertSame(MedioDePago::Cheque, $pago->forma);
        $this->assertSame('0091', $pago->referencia);
        $this->assertSame('Anticipo 50%', $pago->concepto);
        $this->assertSame($this->gerente->getKey(), $pago->registrado_por_id);
        $this->assertNull($pago->anulado_at);

        $registro = RegistroAuditoria::query()->where('evento', RegistradorDePagos::EVENTO_REGISTRADO)->sole();
        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($this->taller->getKey(), $registro->taller_id);
        $this->assertSame($this->gerente->getKey(), $registro->usuario_id);
        $this->assertSame('Registró un pago de Q 700.00 en PD-1001', $registro->descripcion);
        $this->assertSame('Anticipo 50% · Cheque · 0091', $registro->detalle);
        $this->assertSame($pago->getKey(), $registro->sujeto_id);
        $this->assertSame(70_000, $registro->datos['monto_centavos']);
    }

    public function test_la_referencia_es_opcional(): void
    {
        $pedido = $this->pedido();
        $this->trabajarEn($this->taller, $this->gerente);

        $this->assertNull($this->cobrar($pedido->uuid, 10_000, referencia: '   ')->referencia);
        $this->assertNull($this->cobrar($pedido->uuid, 10_000)->referencia);
    }

    public function test_dos_cobros_seguidos_se_ordenan_y_el_segundo_es_el_saldo_contra_entrega(): void
    {
        $pedido = $this->pedido(['total' => 100_000]);
        $this->trabajarEn($this->taller, $this->gerente);

        $primero = $this->cobrar($pedido->uuid, 50_000, TipoDeCobro::Anticipo);
        $segundo = $this->cobrar($pedido->uuid, 50_000);

        $this->assertSame('Anticipo 50%', $primero->concepto);
        $this->assertSame('Saldo contra entrega', $segundo->concepto);
        $this->assertSame(0, $this->app->make(SaldoDePedidos::class)->deUnPedido($pedido)->saldoCentavos());
    }

    public function test_cobrar_de_mas_se_permite_pero_lo_abonado_no_pasa_del_total(): void
    {
        $pedido = $this->pedido(['total' => 100_000]);
        $this->trabajarEn($this->taller, $this->gerente);

        $pago = $this->cobrar($pedido->uuid, 130_000);

        $this->assertSame(130_000, $pago->monto_centavos, 'Queda registrado como se cobró: es un pago adelantado.');
        $this->assertSame('Pago completo', $pago->concepto);
        $saldo = $this->app->make(SaldoDePedidos::class)->deUnPedido($pedido);
        $this->assertSame(100_000, $saldo->abonadoCentavos);
        $this->assertSame(0, $saldo->saldoCentavos());
    }

    public function test_el_monto_tiene_que_ser_mayor_que_cero(): void
    {
        $pedido = $this->pedido();
        $this->trabajarEn($this->taller, $this->gerente);

        foreach ([0, -500] as $monto) {
            try {
                $this->cobrar($pedido->uuid, $monto);
                $this->fail('Debió rechazar el monto '.$monto);
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('montoCentavos', $error->errors());
            }
        }

        $this->assertSame(0, Pago::query()->count());
    }

    public function test_no_se_cobra_un_borrador_ni_un_pedido_rechazado_ni_uno_que_no_existe(): void
    {
        $borrador = $this->pedido(['estado' => EstadoPedido::Borrador]);
        $rechazado = $this->pedido(['estado' => EstadoPedido::Rechazado]);
        $this->trabajarEn($this->taller, $this->gerente);

        foreach ([$borrador->uuid, $rechazado->uuid, '3f5ae0ee-9d0e-4cb5-9e56-6e7f7d2f1c11', 'no-es-un-uuid'] as $uuid) {
            try {
                $this->cobrar($uuid, 10_000);
                $this->fail('Debió rechazar el pedido '.$uuid);
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('pedido', $error->errors());
            }
        }

        $this->assertSame(0, Pago::query()->count());
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', RegistradorDePagos::EVENTO_REGISTRADO)->count());
    }

    public function test_no_se_cobra_un_pedido_de_otro_taller(): void
    {
        $otro = $this->crearTaller()->refresh();
        $ajeno = $this->pedido(['taller' => $otro]);
        $this->trabajarEn($this->taller, $this->gerente);

        $this->expectException(ValidationException::class);
        $this->cobrar($ajeno->uuid, 10_000);
    }

    public function test_quien_solo_ve_sus_pedidos_no_alcanza_los_ajenos(): void
    {
        $otraVendedora = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $ajeno = $this->pedido(['creado_por' => $otraVendedora]);
        $propio = $this->pedido(['creado_por' => $this->ventas]);
        $this->trabajarEn($this->taller, $this->ventas);

        $this->assertSame(10_000, $this->registrador->registrar($this->ventas, $propio->uuid, TipoDeCobro::Parcial, 10_000, CarbonImmutable::now(), MedioDePago::Efectivo)->monto_centavos);

        $this->expectException(ValidationException::class);
        $this->registrador->registrar($this->ventas, $ajeno->uuid, TipoDeCobro::Parcial, 10_000, CarbonImmutable::now(), MedioDePago::Efectivo);
    }

    public function test_registrar_bloquea_el_pedido_para_que_dos_cobros_a_la_vez_se_ordenen(): void
    {
        $pedido = $this->pedido();
        $this->trabajarEn($this->taller, $this->gerente);

        DB::enableQueryLog();
        $this->cobrar($pedido->uuid, 10_000);
        $consultas = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $posicion = static fn (callable $esa): int|false => array_search(true, array_map($esa, $consultas), true);
        $bloqueo = $posicion(static fn (string $sql): bool => str_contains($sql, 'for update'));
        $escritura = $posicion(static fn (string $sql): bool => str_starts_with($sql, 'insert into "finanzas"."pagos"'));

        $this->assertNotFalse($bloqueo, 'El pedido se lee con la fila bloqueada.');
        $this->assertStringContainsString('"ventas"."pedidos"', $consultas[$bloqueo]);
        $this->assertLessThan($escritura, $bloqueo, 'El pedido se bloquea antes de escribir el pago.');
    }

    // --- Anular -------------------------------------------------------------------

    public function test_anular_excluye_el_pago_de_los_calculos_sin_borrarlo_y_deja_bitacora(): void
    {
        $pedido = $this->pedido(['total' => 100_000]);
        $this->trabajarEn($this->taller, $this->gerente);
        $pago = $this->cobrar($pedido->uuid, 100_000);
        $saldos = $this->app->make(SaldoDePedidos::class);
        $this->assertSame(0, $saldos->deUnPedido($pedido)->saldoCentavos());

        $this->travelTo('2026-12-02 09:30:00');
        $this->trabajarEn($this->taller, $this->dueno);
        $anulado = $this->registrador->anular($this->dueno, $pago->uuid, '  Se registró dos veces por error.  ');

        $this->assertTrue($anulado->estaAnulado());
        $this->assertSame('2026-12-02 09:30:00', $anulado->anulado_at->format('Y-m-d H:i:s'));
        $this->assertSame('Se registró dos veces por error.', $anulado->motivo_anulacion);
        $this->assertSame(1, Pago::query()->count(), 'El pago sigue ahí: deja el rastro.');
        $this->assertSame(100_000, $saldos->deUnPedido($pedido)->saldoCentavos());

        $registro = RegistroAuditoria::query()->where('evento', RegistradorDePagos::EVENTO_ANULADO)->sole();
        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($this->dueno->getKey(), $registro->usuario_id);
        $this->assertSame('Anuló un pago de Q 1,000.00 en PD-1001', $registro->descripcion);
        $this->assertSame('Se registró dos veces por error.', $registro->detalle);
        $this->assertSame($pago->getKey(), $registro->sujeto_id);
    }

    public function test_anular_pide_el_motivo(): void
    {
        $pedido = $this->pedido();
        $this->trabajarEn($this->taller, $this->gerente);
        $pago = $this->cobrar($pedido->uuid, 10_000);

        try {
            $this->registrador->anular($this->gerente, $pago->uuid, '   ');
            $this->fail('Debió pedir el motivo.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('motivo', $error->errors());
        }

        $this->assertFalse($pago->fresh()->estaAnulado());
    }

    public function test_un_pago_anulado_no_se_anula_dos_veces(): void
    {
        $pedido = $this->pedido();
        $this->trabajarEn($this->taller, $this->gerente);
        $pago = $this->cobrar($pedido->uuid, 10_000);
        $this->registrador->anular($this->gerente, $pago->uuid, 'Error de digitación');

        try {
            $this->registrador->anular($this->gerente, $pago->uuid, 'Otra vez');
            $this->fail('Debió rechazar la segunda anulación.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('motivo', $error->errors());
        }

        $this->assertSame('Error de digitación', $pago->fresh()->motivo_anulacion);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', RegistradorDePagos::EVENTO_ANULADO)->count());
    }

    public function test_no_se_anula_un_pago_de_otro_taller_ni_de_un_pedido_ajeno_ni_uno_inexistente(): void
    {
        $otro = $this->crearTaller()->refresh();
        $ajeno = $this->pago($this->pedido(['taller' => $otro]), 10_000);
        $otraVendedora = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $deOtraVendedora = $this->pago($this->pedido(['creado_por' => $otraVendedora]), 10_000);

        $this->trabajarEn($this->taller, $this->ventas);

        foreach ([$ajeno->uuid, $deOtraVendedora->uuid, '3f5ae0ee-9d0e-4cb5-9e56-6e7f7d2f1c11', 'no-es-un-uuid'] as $uuid) {
            try {
                $this->registrador->anular($this->ventas, $uuid, 'Quiero anularlo');
                $this->fail('Debió rechazar el pago '.$uuid);
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('motivo', $error->errors());
            }
        }

        $this->assertSame(0, Pago::query()->withoutGlobalScopes()->whereNotNull('anulado_at')->count());
    }
}
