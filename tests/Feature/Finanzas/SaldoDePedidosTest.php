<?php

namespace Tests\Feature\Finanzas;

use App\Enums\EstadoDeCobro;
use App\Models\Ventas\Pedido;
use App\Services\Finanzas\SaldoDePedido;
use App\Services\Finanzas\SaldoDePedidos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Lo abonado, el saldo y el estado de cobro: abonado = el menor entre el
 * total y la suma de los pagos no anulados; saldo = total − abonado.
 */
class SaldoDePedidosTest extends TestCase
{
    use PruebaDeFinanzas;

    private SaldoDePedidos $saldos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararFinanzas();
        $this->saldos = $this->app->make(SaldoDePedidos::class);
    }

    public function test_sin_pagos_el_pedido_esta_pendiente(): void
    {
        $saldo = $this->saldos->deUnPedido($this->pedido(['total' => 140_000]));

        $this->assertSame(0, $saldo->abonadoCentavos);
        $this->assertSame(140_000, $saldo->saldoCentavos());
        $this->assertSame(EstadoDeCobro::Pendiente, $saldo->estado());
        $this->assertSame(0, $saldo->porcentaje());
    }

    public function test_con_un_anticipo_queda_en_anticipo_pagado(): void
    {
        $pedido = $this->pedido(['total' => 140_000]);
        $this->pago($pedido, 70_000);

        $saldo = $this->saldos->deUnPedido($pedido);

        $this->assertSame(70_000, $saldo->abonadoCentavos);
        $this->assertSame(70_000, $saldo->saldoCentavos());
        $this->assertSame(EstadoDeCobro::Anticipo, $saldo->estado());
        $this->assertSame(50, $saldo->porcentaje());
        $this->assertSame(1, $saldo->abonos);
    }

    public function test_el_pedido_se_salda_cuando_no_queda_saldo(): void
    {
        $pedido = $this->pedido(['total' => 140_000]);
        $this->pago($pedido, 70_000);
        $this->pago($pedido, 70_000);

        $saldo = $this->saldos->deUnPedido($pedido);

        $this->assertSame(EstadoDeCobro::Pagado, $saldo->estado());
        $this->assertSame(0, $saldo->saldoCentavos());
        $this->assertFalse($saldo->tieneSaldo());
        $this->assertSame(2, $saldo->abonos);
    }

    public function test_lo_abonado_nunca_pasa_del_total(): void
    {
        $pedido = $this->pedido(['total' => 100_000]);
        $this->pago($pedido, 150_000);

        $saldo = $this->saldos->deUnPedido($pedido);

        $this->assertSame(100_000, $saldo->abonadoCentavos);
        $this->assertSame(0, $saldo->saldoCentavos());
        $this->assertSame(EstadoDeCobro::Pagado, $saldo->estado());
    }

    public function test_un_pago_anulado_no_cuenta(): void
    {
        $pedido = $this->pedido(['total' => 100_000]);
        $this->pago($pedido, 40_000);
        $this->pago($pedido, 60_000, ['anulado' => true]);

        $saldo = $this->saldos->deUnPedido($pedido);

        $this->assertSame(40_000, $saldo->abonadoCentavos);
        $this->assertSame(1, $saldo->abonos);
        $this->assertSame(EstadoDeCobro::Anticipo, $saldo->estado());
    }

    public function test_un_pedido_de_cero_quetzales_cuenta_como_pagado(): void
    {
        $saldo = SaldoDePedido::de(0, 0);

        $this->assertSame(EstadoDeCobro::Pagado, $saldo->estado());
        $this->assertSame(100, $saldo->porcentaje());
    }

    public function test_esta_atrasado_si_debe_y_pasaron_mas_de_tres_dias_de_la_entrega(): void
    {
        $hoy = CarbonImmutable::parse('2026-12-10');
        $debe = SaldoDePedido::de(100_000, 40_000);

        $this->assertTrue($debe->estaAtrasado(CarbonImmutable::parse('2026-12-06'), $hoy), 'Cuatro días después de la entrega ya es atraso.');
        $this->assertFalse($debe->estaAtrasado(CarbonImmutable::parse('2026-12-07'), $hoy), 'Tres días todavía son de gracia.');
        $this->assertFalse($debe->estaAtrasado(CarbonImmutable::parse('2026-12-15'), $hoy), 'Una entrega futura no atrasa.');
        $this->assertFalse(SaldoDePedido::de(100_000, 100_000)->estaAtrasado(CarbonImmutable::parse('2026-11-01'), $hoy), 'Saldado no se atrasa.');
    }

    public function test_de_varios_calcula_todos_con_una_sola_consulta_agregada(): void
    {
        $a = $this->pedido(['total' => 100_000]);
        $b = $this->pedido(['total' => 200_000]);
        $c = $this->pedido(['total' => 300_000]);
        $this->pago($a, 100_000);
        $this->pago($b, 50_000);
        $this->pago($b, 25_000);

        $this->trabajarEn($this->taller, $this->dueno);
        $pedidos = Pedido::query()->orderBy('numero')->get();

        $consultas = 0;
        DB::listen(function () use (&$consultas): void {
            $consultas++;
        });
        $saldos = $this->saldos->deVarios($pedidos);

        $this->assertSame(1, $consultas);
        $this->assertSame(EstadoDeCobro::Pagado, $saldos[$a->id]->estado());
        $this->assertSame(75_000, $saldos[$b->id]->abonadoCentavos);
        $this->assertSame(2, $saldos[$b->id]->abonos);
        $this->assertSame(EstadoDeCobro::Pendiente, $saldos[$c->id]->estado());
        $this->assertSame([], $this->saldos->deVarios([]));
    }

    public function test_con_saldo_agrega_las_cifras_a_una_consulta_de_pedidos(): void
    {
        $pedido = $this->pedido(['total' => 100_000]);
        $this->pago($pedido, 30_000);
        $this->pago($pedido, 99_000);

        $this->trabajarEn($this->taller, $this->dueno);
        $fila = $this->saldos->conSaldo(Pedido::query()->whereKey($pedido->getKey()))->firstOrFail();

        $this->assertSame(100_000, (int) $fila->abonado_centavos);
        $this->assertSame(0, (int) $fila->saldo_centavos);
        $this->assertSame(2, (int) $fila->abonos);
        $this->assertSame(EstadoDeCobro::Pagado, $this->saldos->desdeFila($fila)->estado());
    }

    public function test_en_estado_filtra_en_la_base(): void
    {
        $pendiente = $this->pedido(['total' => 100_000]);
        $anticipo = $this->pedido(['total' => 100_000]);
        $pagado = $this->pedido(['total' => 100_000]);
        $this->pago($anticipo, 50_000);
        $this->pago($pagado, 100_000);

        $this->trabajarEn($this->taller, $this->dueno);

        foreach ([[EstadoDeCobro::Pendiente, $pendiente], [EstadoDeCobro::Anticipo, $anticipo], [EstadoDeCobro::Pagado, $pagado]] as [$estado, $esperado]) {
            $ids = $this->saldos->enEstado($this->saldos->unirCobros(Pedido::query()), $estado)->pluck('ventas.pedidos.id')->all();
            $this->assertSame([$esperado->id], $ids, $estado->value);
        }
    }
}
