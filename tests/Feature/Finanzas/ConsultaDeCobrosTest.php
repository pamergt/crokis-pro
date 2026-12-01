<?php

namespace Tests\Feature\Finanzas;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeCobro;
use App\Enums\EstadoPedido;
use App\Enums\MedioDePago;
use App\Services\Finanzas\ConsultaDeCobros;
use App\Services\Finanzas\RangoDeCobros;
use App\Services\Pedidos\PlazoDeEntrega;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Lo que muestra Finanzas, sacado de la base: qué pedidos cuentan, cuánto se
 * facturó, se cobró y se debe, y quién ve qué.
 */
class ConsultaDeCobrosTest extends TestCase
{
    use PruebaDeFinanzas;

    private ConsultaDeCobros $consulta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararFinanzas();
        $this->consulta = $this->app->make(ConsultaDeCobros::class);
    }

    private function plazo(): PlazoDeEntrega
    {
        return PlazoDeEntrega::para($this->taller);
    }

    public function test_el_resumen_suma_lo_facturado_lo_cobrado_y_lo_que_se_debe(): void
    {
        $a = $this->pedido(['total' => 140_000, 'entrega' => '2026-12-09']);
        $b = $this->pedido(['total' => 310_000, 'entrega' => '2026-12-05']);
        $c = $this->pedido(['total' => 39_000, 'entrega' => '2026-12-02']);
        $this->pago($a, 70_000);
        $this->pago($b, 155_000);
        $this->pago($c, 39_000);

        $this->trabajarEn($this->taller, $this->dueno);
        $resumen = $this->consulta->resumen($this->dueno, RangoDeCobros::Mes, $this->plazo());

        $this->assertSame(3, $resumen->pedidos);
        $this->assertSame(489_000, $resumen->facturadoCentavos);
        $this->assertSame(264_000, $resumen->cobradoCentavos);
        $this->assertSame(225_000, $resumen->porCobrarCentavos);
        $this->assertSame(2, $resumen->conSaldo);
        $this->assertSame(0, $resumen->atrasados);
        $this->assertSame(54, $resumen->porcentajeCobrado());
        $this->assertSame(46, $resumen->porcentajePorCobrar());
        $this->assertSame(['pendiente' => 0, 'anticipo' => 2, 'pagado' => 1], $resumen->porEstado);
        $this->assertSame(3, $resumen->conteo(null));
        $this->assertSame(2, $resumen->conteo(EstadoDeCobro::Anticipo));
    }

    public function test_los_atrasados_son_los_que_deben_y_pasaron_mas_de_tres_dias_de_la_entrega(): void
    {
        $this->pedido(['total' => 100_000, 'entrega' => '2026-11-27']);
        $this->pedido(['total' => 50_000, 'entrega' => '2026-11-28']);
        $saldado = $this->pedido(['total' => 80_000, 'entrega' => '2026-11-10']);
        $this->pago($saldado, 80_000);

        $this->trabajarEn($this->taller, $this->dueno);
        $resumen = $this->consulta->resumen($this->dueno, RangoDeCobros::Todo, $this->plazo());

        $this->assertSame(2, $resumen->conSaldo);
        $this->assertSame(1, $resumen->atrasados, 'La entrega del 28 solo lleva tres días: es de gracia.');
        $this->assertSame(100_000, $resumen->atrasadoCentavos);
    }

    public function test_los_borradores_y_rechazados_no_cuentan(): void
    {
        $this->pedido(['total' => 100_000]);
        $this->pedido(['total' => 900_000, 'estado' => EstadoPedido::Borrador]);
        $this->pedido(['total' => 700_000, 'estado' => EstadoPedido::Rechazado]);
        $this->pedido(['total' => 200_000, 'estado' => EstadoPedido::EntregadoEnTaller]);

        $this->trabajarEn($this->taller, $this->dueno);
        $resumen = $this->consulta->resumen($this->dueno, RangoDeCobros::Todo, $this->plazo());
        $filas = $this->consulta->filas($this->dueno, RangoDeCobros::Todo, null, '', $this->plazo(), 30)['filas'];

        $this->assertSame(2, $resumen->pedidos);
        $this->assertSame(300_000, $resumen->facturadoCentavos);
        $this->assertCount(2, $filas);
    }

    public function test_el_rango_se_aplica_a_la_fecha_de_entrega(): void
    {
        $this->pedido(['entrega' => '2026-12-20']);
        $this->pedido(['entrega' => '2026-11-30']);
        $this->pedido(['entrega' => '2026-11-10']);
        $this->pedido(['entrega' => '2026-10-31']);
        $this->pedido(['entrega' => '2026-11-26']);
        $this->trabajarEn($this->taller, $this->dueno);

        $cuantos = fn (RangoDeCobros $rango): int => $this->consulta->resumen($this->dueno, $rango, $this->plazo())->pedidos;

        $this->assertSame(1, $cuantos(RangoDeCobros::Mes));
        $this->assertSame(2, $cuantos(RangoDeCobros::UltimosSieteDias), 'Del 24 de noviembre a hoy.');
        $this->assertSame(3, $cuantos(RangoDeCobros::MesPasado));
        $this->assertSame(5, $cuantos(RangoDeCobros::Todo));
    }

    public function test_las_filas_traen_los_numeros_de_cada_pedido_sin_una_consulta_por_pedido(): void
    {
        $this->pedidoConDosAbonos(1);
        $this->trabajarEn($this->taller, $this->dueno);
        $this->consulta->filas($this->dueno, RangoDeCobros::Mes, null, '', $this->plazo(), 30); // los permisos se leen una sola vez
        $conUno = $this->contarConsultas(fn () => $this->consulta->filas($this->dueno, RangoDeCobros::Mes, null, '', $this->plazo(), 30));

        foreach (range(2, 8) as $i) {
            $this->pedidoConDosAbonos($i);
        }
        $tabla = [];
        $conOcho = $this->contarConsultas(function () use (&$tabla): void {
            $tabla = $this->consulta->filas($this->dueno, RangoDeCobros::Mes, null, '', $this->plazo(), 30);
        });

        $this->assertSame($conUno, $conOcho, 'Los pedidos, sus clientes y sus renglones: una consulta cada uno, no una por pedido.');
        $this->assertCount(8, $tabla['filas']);
        $this->assertFalse($tabla['hayMas']);

        $primera = $tabla['filas'][0];
        $this->assertSame('PD-1008', $primera->numero, 'Del más reciente al más viejo.');
        $this->assertSame('20 playeras', $primera->producto);
        $this->assertSame(50_000, $primera->saldo->abonadoCentavos);
        $this->assertSame('2 abonos', $primera->textoDeAbonos());
        $this->assertSame(EstadoDeCobro::Anticipo, $primera->estado);
    }

    private function pedidoConDosAbonos(int $dia): void
    {
        $pedido = $this->pedido(['total' => 100_000 * $dia, 'entrega' => '2026-12-0'.$dia, 'producto' => 'Playeras', 'cantidad' => 20]);
        $this->pago($pedido, 40_000);
        $this->pago($pedido, 10_000);
    }

    private function contarConsultas(callable $accion): int
    {
        DB::enableQueryLog();
        $accion();
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();

        return $consultas;
    }

    public function test_filtra_por_estado_y_busca_por_numero_cliente_o_producto(): void
    {
        $this->pedido(['cliente' => $this->cliente(null, 'Colegio Belén'), 'producto' => 'Camisas cuello redondo', 'total' => 100_000]);
        $zona = $this->pedido(['cliente' => $this->cliente(null, 'Cervecería Zona 4'), 'producto' => 'Gorras bordadas', 'total' => 100_000]);
        $this->pago($zona, 100_000);
        $this->trabajarEn($this->taller, $this->dueno);

        $buscar = fn (string $texto, ?EstadoDeCobro $estado = null): array => array_map(
            static fn ($fila) => $fila->numero,
            $this->consulta->filas($this->dueno, RangoDeCobros::Todo, $estado, $texto, $this->plazo(), 30)['filas'],
        );

        $this->assertSame(['PD-1002'], $buscar('', EstadoDeCobro::Pagado));
        $this->assertSame(['PD-1001'], $buscar('', EstadoDeCobro::Pendiente));
        $this->assertSame([], $buscar('', EstadoDeCobro::Anticipo));
        $this->assertSame(['PD-1001'], $buscar('belén'));
        $this->assertSame(['PD-1002'], $buscar('zona 4'));
        $this->assertSame(['PD-1002'], $buscar('gorras'));
        $this->assertSame(['PD-1001'], $buscar('pd-1001'));
        $this->assertSame(['PD-1001'], $buscar('1001'));
        $this->assertSame(['PD-1002', 'PD-1001'], $buscar('100'));
        $this->assertSame([], $buscar('100%'), 'Los comodines del texto buscado no se interpretan.');
        $this->assertSame([], $buscar('belén', EstadoDeCobro::Pagado), 'El estado y la búsqueda se combinan.');
    }

    public function test_pide_una_fila_de_mas_para_saber_si_hay_mas(): void
    {
        foreach (range(1, 4) as $i) {
            $this->pedido();
        }
        $this->trabajarEn($this->taller, $this->dueno);

        $dos = $this->consulta->filas($this->dueno, RangoDeCobros::Todo, null, '', $this->plazo(), 2);
        $cuatro = $this->consulta->filas($this->dueno, RangoDeCobros::Todo, null, '', $this->plazo(), 4);

        $this->assertCount(2, $dos['filas']);
        $this->assertTrue($dos['hayMas']);
        $this->assertCount(4, $cuatro['filas']);
        $this->assertFalse($cuatro['hayMas']);
    }

    public function test_ventas_ve_solo_los_pedidos_que_creo(): void
    {
        $otraVendedora = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $mio = $this->pedido(['total' => 100_000, 'creado_por' => $this->ventas]);
        $this->pedido(['total' => 500_000, 'creado_por' => $otraVendedora]);
        $this->pedido(['total' => 900_000, 'creado_por' => null]);
        $this->pago($mio, 50_000);

        $this->trabajarEn($this->taller, $this->ventas);

        $resumen = $this->consulta->resumen($this->ventas, RangoDeCobros::Todo, $this->plazo());
        $filas = $this->consulta->filas($this->ventas, RangoDeCobros::Todo, null, '', $this->plazo(), 30)['filas'];

        $this->assertSame(1, $resumen->pedidos);
        $this->assertSame(100_000, $resumen->facturadoCentavos);
        $this->assertSame([$mio->etiquetaNumero()], array_map(static fn ($fila) => $fila->numero, $filas));
        $this->assertTrue($this->consulta->hayCobros($this->ventas));
        $this->assertNull($this->consulta->cobro($this->ventas, $this->pedido(['creado_por' => $otraVendedora])->uuid, $this->plazo()), 'Ni siquiera por su uuid.');
    }

    public function test_el_dueno_y_el_gerente_ven_todos_los_pedidos_del_taller(): void
    {
        $this->pedido(['creado_por' => $this->ventas]);
        $this->pedido(['creado_por' => null]);
        $this->pedido(['creado_por' => $this->gerente]);

        foreach ([$this->dueno, $this->gerente] as $persona) {
            $this->trabajarEn($this->taller, $persona);
            $this->assertSame(3, $this->consulta->resumen($persona, RangoDeCobros::Todo, $this->plazo())->pedidos);
        }
    }

    public function test_el_operario_no_ve_ningun_cobro(): void
    {
        $this->pedido();
        $this->trabajarEn($this->taller, $this->operario);

        $this->assertSame(0, $this->consulta->resumen($this->operario, RangoDeCobros::Todo, $this->plazo())->pedidos);
        $this->assertSame([], $this->consulta->filas($this->operario, RangoDeCobros::Todo, null, '', $this->plazo(), 30)['filas']);
    }

    public function test_no_mezcla_los_cobros_de_otro_taller(): void
    {
        $otro = $this->crearTaller()->refresh();
        $ajeno = $this->pedido(['taller' => $otro, 'total' => 999_000]);
        $this->pago($ajeno, 999_000);
        $propio = $this->pedido(['total' => 100_000]);

        $this->trabajarEn($this->taller, $this->dueno);

        $resumen = $this->consulta->resumen($this->dueno, RangoDeCobros::Todo, $this->plazo());
        $this->assertSame(1, $resumen->pedidos);
        $this->assertSame(0, $resumen->cobradoCentavos);
        $this->assertFalse($this->consulta->hayCobros($this->dueno), 'El pago es del otro taller.');
        $this->assertNull($this->consulta->cobro($this->dueno, $ajeno->uuid, $this->plazo()));
        $this->assertSame([$propio->uuid], array_column($this->consulta->opcionesParaCobrar($this->dueno), 'uuid'));
    }

    public function test_el_detalle_de_un_pedido_trae_sus_pagos_en_orden_y_tambien_los_anulados(): void
    {
        $pedido = $this->pedido(['total' => 140_000, 'producto' => 'Camisas cuello redondo', 'cantidad' => 120, 'cliente' => $this->cliente(null, 'Colegio Belén')]);
        $this->pago($pedido, 70_000, ['fecha' => '2026-09-02', 'concepto' => 'Anticipo 50%', 'referencia' => '88412']);
        $this->pago($pedido, 30_000, ['fecha' => '2026-09-10', 'concepto' => 'Abono parcial', 'anulado' => true, 'forma' => MedioDePago::Efectivo]);

        $this->trabajarEn($this->taller, $this->dueno);
        $cobro = $this->consulta->cobro($this->dueno, $pedido->uuid, $this->plazo());

        $this->assertSame('Colegio Belén · 120 camisas cuello redondo', $cobro->resumen());
        $this->assertSame(70_000, $cobro->saldo->abonadoCentavos);
        $this->assertTrue($cobro->tieneAbonosVigentes());
        $this->assertCount(2, $cobro->abonos);
        $this->assertSame('2 sep · Transferencia · Ref. 88412', $cobro->abonos[0]->detalle);
        $this->assertFalse($cobro->abonos[0]->anulado);
        $this->assertTrue($cobro->abonos[1]->anulado);
        $this->assertSame('10 sep · Efectivo', $cobro->abonos[1]->detalle);
        $this->assertSame('Se registró dos veces por error.', $cobro->abonos[1]->motivoDeAnulacion);
        $this->assertNull($this->consulta->cobro($this->dueno, 'no-es-un-uuid', $this->plazo()));
    }

    public function test_las_opciones_del_panel_ponen_primero_a_los_que_deben_y_siempre_incluyen_el_elegido(): void
    {
        $saldado = $this->pedido(['total' => 100_000, 'entrega' => '2026-12-09']);
        $this->pago($saldado, 100_000);
        $debe = $this->pedido(['total' => 100_000, 'entrega' => '2026-12-01']);
        $this->pedido(['estado' => EstadoPedido::Borrador]);

        $this->trabajarEn($this->taller, $this->dueno);

        $this->assertSame([$debe->uuid, $saldado->uuid], array_column($this->consulta->opcionesParaCobrar($this->dueno), 'uuid'));
        $this->assertSame('PD-1001', $this->consulta->opcionesParaCobrar($this->dueno, $saldado->uuid)[1]['numero']);
    }
}
