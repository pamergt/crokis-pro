<?php

namespace Tests\Feature\Clientes;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Services\Clientes\CarteraDeClientes;
use App\Services\Clientes\ResumenDeCliente;
use Illuminate\Support\Facades\DB;

/**
 * Lo que se deriva de los pedidos de cada cliente: cuántos tiene, cuánto
 * ha gastado, su saldo y el último; y la búsqueda y el orden de la lista.
 * Las fechas se fijan en el miércoles 9 de septiembre de 2026.
 */
class CarteraDeClientesTest extends PruebaDeClientes
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');
    }

    public function test_cuenta_solo_los_pedidos_registrados_y_calcula_total_ticket_y_saldo(): void
    {
        $belen = $this->cliente('Colegio Belén');
        $pedido = $this->pedido($belen, 1_400_000);
        $otro = $this->pedido($belen, 3_100_000, EstadoPedido::Aprobado);
        $this->pedido($belen, 999_999, EstadoPedido::Borrador);
        $this->pedido($belen, 888_888, EstadoPedido::Rechazado);

        $this->cobro($pedido, 700_000);
        $this->cobro($otro, 500_000);
        $this->cobro($otro, 123_456, anulado: true);

        $resumen = $this->resumen($belen);

        $this->assertSame(2, $resumen->pedidos);
        $this->assertSame(4_500_000, $resumen->totalCentavos);
        $this->assertSame(2_250_000, $resumen->ticketCentavos());
        $this->assertSame(3_300_000, $resumen->saldoCentavos);
        $this->assertTrue($resumen->tieneSaldo());
    }

    public function test_un_pago_de_mas_en_un_pedido_no_tapa_lo_que_debe_otro(): void
    {
        $belen = $this->cliente('Colegio Belén');
        $this->cobro($this->pedido($belen, 1_000_000), 1_200_000);
        $this->pedido($belen, 500_000);

        // Igual que Finanzas: lo abonado de un pedido no pasa de su total.
        $this->assertSame(500_000, $this->resumen($belen)->saldoCentavos);
    }

    public function test_un_cobro_de_un_pedido_descartado_no_resta_del_saldo(): void
    {
        $belen = $this->cliente('Colegio Belén');
        $this->pedido($belen, 1_000_000);
        $this->cobro($this->pedido($belen, 500_000, EstadoPedido::Rechazado), 500_000);

        $this->assertSame(1_000_000, $this->resumen($belen)->saldoCentavos);
    }

    public function test_un_cliente_sin_pedidos_va_en_ceros_y_sin_ultimo_pedido(): void
    {
        $resumen = $this->resumen($this->cliente('Recién llegado'));

        $this->assertSame(0, $resumen->pedidos);
        $this->assertSame(0, $resumen->totalCentavos);
        $this->assertNull($resumen->ticketCentavos());
        $this->assertSame(0, $resumen->saldoCentavos);
        $this->assertNull($resumen->ultimoPedido);
    }

    public function test_el_ultimo_pedido_es_el_mas_reciente_y_se_dice_en_relacion_con_hoy(): void
    {
        $cliente = $this->cliente('Ana');
        $this->pedido($cliente, entrega: '2026-08-20', creado: '2026-08-01 10:00:00');
        $reciente = $this->pedido($cliente, entrega: '2026-09-09', creado: '2026-09-02 10:00:00');

        $this->assertSame('Hoy', $this->resumen($cliente)->ultimoPedido);

        foreach ([['2026-09-10', 'Mañana'], ['2026-09-08', 'Atrasado'], ['2026-09-11', 'Viernes 11'], ['2026-09-30', '30 sep']] as [$entrega, $texto]) {
            $reciente->forceFill(['fecha_entrega' => $entrega])->save();
            $this->assertSame($texto, $this->resumen($cliente)->ultimoPedido, $entrega);
        }

        // Entregado: se dice con su fecha, no «Atrasado».
        $reciente->forceFill(['fecha_entrega' => '2026-09-01', 'estado' => EstadoPedido::EntregadoEnTaller])->save();
        $this->assertSame('1 sep', $this->resumen($cliente)->ultimoPedido);
    }

    public function test_las_consultas_no_crecen_con_la_cantidad_de_clientes(): void
    {
        foreach (range(1, 12) as $n) {
            $cliente = $this->cliente("Cliente {$n}");
            $this->cobro($this->pedido($cliente), 1000);
        }

        $dueno = $this->duenoDe($this->taller);
        $this->trabajarEn($this->taller, $dueno);

        DB::enableQueryLog();
        $pagina = app(CarteraDeClientes::class)->listar($dueno);
        $consultas = array_filter(DB::getQueryLog(), static fn (array $c): bool => str_contains($c['query'], '"ventas"."clientes"'));

        $this->assertCount(12, $pagina->clientes);
        $this->assertCount(1, $consultas);
    }

    public function test_busca_por_nombre_contacto_telefono_y_correo_sin_distinguir_mayusculas(): void
    {
        $this->cliente('Colegio Belén', ['contacto' => 'Ana Gómez', 'telefono' => '5548 2210', 'correo' => 'compras@belen.edu.gt']);
        $this->cliente('Taller Sur', ['contacto' => 'Byron Estrada', 'telefono' => '5590 1123', 'correo' => 'byron@gmail.com']);

        foreach (['COLEGIO', 'ana gómez', '2210', '55482210', 'BYRON@GMAIL', 'belen.edu'] as $busqueda) {
            $this->assertCount(1, $this->nombres($busqueda), $busqueda);
        }

        $this->assertSame(['Colegio Belén'], $this->nombres('belén'));
        $this->assertSame([], $this->nombres('no existe'));
        $this->assertCount(2, $this->nombres('  '));
    }

    public function test_los_comodines_de_la_busqueda_se_toman_literalmente(): void
    {
        $this->cliente('Cien % Algodón');
        $this->cliente('Otro cliente');

        $this->assertSame(['Cien % Algodón'], $this->nombres('%'));
        $this->assertSame([], $this->nombres('_'));
    }

    public function test_ordena_por_pedido_mas_reciente_gastado_pedidos_y_nombre(): void
    {
        $antiguo = $this->cliente('Zeta');
        $this->pedido($antiguo, 100_000, creado: '2026-08-01 10:00:00');
        $this->pedido($antiguo, 100_000, creado: '2026-08-02 10:00:00');
        $this->pedido($antiguo, 100_000, creado: '2026-08-03 10:00:00');

        $gastador = $this->cliente('Álvaro');
        $this->pedido($gastador, 9_000_000, creado: '2026-09-01 10:00:00');

        $reciente = $this->cliente('beto');
        $this->pedido($reciente, 50_000, creado: '2026-09-08 10:00:00');

        $this->cliente('Sin pedidos');

        $this->assertSame(['beto', 'Álvaro', 'Zeta', 'Sin pedidos'], $this->nombres('', 'reciente'));
        $this->assertSame(['Álvaro', 'Zeta', 'beto', 'Sin pedidos'], $this->nombres('', 'gastado'));
        $this->assertSame(['Zeta', 'Álvaro', 'beto', 'Sin pedidos'], $this->nombres('', 'pedidos'));
        // Sin importar mayúsculas ni tildes: «Álvaro» va con la A.
        $this->assertSame(['Álvaro', 'beto', 'Sin pedidos', 'Zeta'], $this->nombres('', 'nombre'));
    }

    public function test_un_orden_desconocido_cae_al_predeterminado(): void
    {
        $this->assertSame(CarteraDeClientes::ORDEN_PREDETERMINADO, CarteraDeClientes::ordenValido('inventado', true));
        $this->assertSame(CarteraDeClientes::ORDEN_PREDETERMINADO, CarteraDeClientes::ordenValido('gastado', false));
        $this->assertSame('gastado', CarteraDeClientes::ordenValido('gastado', true));
    }

    public function test_pide_uno_de_mas_para_saber_si_hay_otra_pagina(): void
    {
        foreach (range(1, 5) as $n) {
            $this->cliente("Cliente {$n}");
        }

        $dueno = $this->duenoDe($this->taller);
        $this->trabajarEn($this->taller, $dueno);
        $cartera = app(CarteraDeClientes::class);

        $this->assertTrue($cartera->listar($dueno, limite: 3)->hayMas);
        $this->assertCount(3, $cartera->listar($dueno, limite: 3)->clientes);
        $this->assertFalse($cartera->listar($dueno, limite: 5)->hayMas);
    }

    public function test_solo_ve_los_clientes_de_su_taller(): void
    {
        $otro = $this->crearTaller();
        $this->cliente('De otro taller', taller: $otro);
        $propio = $this->cliente('Mío');
        $this->pedido($propio);

        $this->assertSame(['Mío'], $this->nombres());
        $this->assertSame(['clientes' => 1, 'facturadoCentavos' => 100_000], $this->totales());
    }

    public function test_los_clientes_eliminados_no_aparecen(): void
    {
        $this->cliente('Vigente');
        $this->cliente('Eliminado')->delete();

        $this->assertSame(['Vigente'], $this->nombres());
    }

    public function test_sin_ver_precios_no_calcula_montos_y_sin_ver_cobros_no_calcula_saldo(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['clientes.ver']);
        $cliente = $this->cliente('Colegio Belén');
        $this->cobro($this->pedido($cliente, 500_000), 100_000);

        $ventas = $this->miembro(ClaveRol::Ventas);
        $this->trabajarEn($this->taller, $ventas);
        $resumen = app(CarteraDeClientes::class)->resumenDe($ventas, $cliente);

        $this->assertSame(1, $resumen->pedidos);
        $this->assertNull($resumen->totalCentavos);
        $this->assertNull($resumen->ticketCentavos());
        $this->assertNull($resumen->saldoCentavos);
        $this->assertNull(app(CarteraDeClientes::class)->totales($ventas)['facturadoCentavos']);
    }

    public function test_con_cobros_propios_el_saldo_cuenta_solo_los_pedidos_que_la_persona_creo(): void
    {
        $ventas = $this->miembro(ClaveRol::Ventas);
        $otra = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $cliente = $this->cliente('Colegio Belén');

        $this->cobro($this->pedido($cliente, 400_000, creadoPor: $ventas), 100_000);
        $this->pedido($cliente, 700_000, creadoPor: $otra);

        $this->trabajarEn($this->taller, $ventas);
        $this->assertSame(300_000, app(CarteraDeClientes::class)->resumenDe($ventas, $cliente)->saldoCentavos);

        $dueno = $this->duenoDe($this->taller);
        $this->trabajarEn($this->taller, $dueno);
        $this->assertSame(1_000_000, app(CarteraDeClientes::class)->resumenDe($dueno, $cliente)->saldoCentavos);
    }

    private function resumen($cliente): ResumenDeCliente
    {
        $dueno = $this->duenoDe($this->taller);
        $this->trabajarEn($this->taller, $dueno);

        return app(CarteraDeClientes::class)->resumenDe($dueno, $cliente);
    }

    /**
     * @return list<string>
     */
    private function nombres(string $busqueda = '', string $orden = 'reciente'): array
    {
        $dueno = $this->duenoDe($this->taller);
        $this->trabajarEn($this->taller, $dueno);

        return array_map(
            static fn (ResumenDeCliente $resumen): string => $resumen->cliente->nombre,
            app(CarteraDeClientes::class)->listar($dueno, $busqueda, $orden)->clientes,
        );
    }

    /**
     * @return array{clientes: int, facturadoCentavos: int|null}
     */
    private function totales(): array
    {
        $dueno = $this->duenoDe($this->taller);
        $this->trabajarEn($this->taller, $dueno);

        return app(CarteraDeClientes::class)->totales($dueno);
    }
}
