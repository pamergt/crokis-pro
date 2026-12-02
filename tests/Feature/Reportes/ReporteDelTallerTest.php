<?php

namespace Tests\Feature\Reportes;

use App\Enums\EstadoPedido;
use App\Enums\RangoDeReporte;
use App\Services\Reportes\Agrupacion;
use App\Services\Reportes\Indicador;
use App\Services\Reportes\UsoDeMaquina;
use Carbon\CarbonImmutable;

/**
 * Las cuentas de Reportes contra PostgreSQL: cifras con su variación, la
 * serie de la gráfica, técnicas, máquinas, top de servicios y origen.
 * Reloj fijo: viernes 4 de septiembre de 2026 (ver PruebaDeReportes).
 */
class ReporteDelTallerTest extends PruebaDeReportes
{
    /**
     * @return array<string, array{int, int}> etiqueta → [ventas, pedidos]
     */
    private function cifras(RangoDeReporte $rango): array
    {
        $indicadores = [];

        foreach ($this->reporte($rango)->ventas->indicadores() as $indicador) {
            $indicadores[$indicador->etiqueta] = [$indicador->valor, $indicador->variacion];
        }

        return $indicadores;
    }

    public function test_las_cifras_cuentan_solo_los_pedidos_entregados_del_rango_y_comparan_con_el_anterior(): void
    {
        $cliente = $this->cliente('Colegio Belén');

        // Los siete días: viernes 29 de agosto a jueves 4 de septiembre. Dos a tiempo y uno tarde.
        $this->venta($cliente, '2026-08-31 10:00:00', 1_000_000);
        $this->venta($cliente, '2026-09-02 15:00:00', 2_000_000, promesa: '2026-09-01');
        $this->venta($cliente, '2026-09-03 09:00:00', 3_000_000, promesa: '2026-09-05');
        // Los siete anteriores (22 al 28 de agosto): uno a tiempo y uno tarde.
        $this->venta($cliente, '2026-08-25 11:00:00', 2_000_000);
        $this->venta($cliente, '2026-08-27 16:00:00', 2_000_000, promesa: '2026-08-26');
        // No cuentan: sin entregar, eliminado y fuera de ambos periodos.
        $this->entregado($cliente, '2026-09-02 10:00:00', [[null, 1, 9_000_000]], estado: EstadoPedido::Listo);
        $this->venta($cliente, '2026-09-02 10:30:00', 9_000_000)->delete();
        $this->venta($cliente, '2026-08-10 10:00:00', 9_000_000);

        $cifras = $this->cifras(RangoDeReporte::Dias7);

        $this->assertSame([6_000_000, 50], $cifras['Ventas']);
        $this->assertSame([3, 50], $cifras['Pedidos completados']);
        $this->assertSame([2_000_000, 0], $cifras['Ticket promedio']);
        // 2 de 3 a tiempo (67 %) contra 1 de 2 (50 %).
        $this->assertSame([67, 34], $cifras['Entregas a tiempo']);
    }

    public function test_las_ventas_son_netas_de_iva_cuando_el_taller_lo_cobra_por_separado(): void
    {
        $cliente = $this->cliente('Colegio Belén');

        // Un pedido con IVA por separado: el total es lo que debe el cliente, la venta es lo que queda sin el impuesto.
        $conIva = $this->venta($cliente, '2026-09-02 15:00:00', 1_120_000);
        $conIva->forceFill(['iva_centavos' => 120_000])->save();
        $this->venta($cliente, '2026-09-03 09:00:00', 500_000);

        $cifras = $this->cifras(RangoDeReporte::Dias7);

        $this->assertSame(1_500_000, $cifras['Ventas'][0]);
    }

    public function test_una_entrega_cuenta_el_dia_en_que_ocurrio_en_hora_de_guatemala(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        // 11:30 p. m. del jueves 3 en Guatemala: ya es viernes 4 en UTC.
        $this->venta($cliente, '2026-09-03 23:30:00', 500_000);

        $serie = $this->reporte(RangoDeReporte::Dias7)->ventas->serie;

        $this->assertSame(['Sáb', 'Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie'], $serie->etiquetas);
        $this->assertSame([0, 0, 0, 0, 0, 500_000, 0], $serie->actual);
    }

    public function test_sin_periodo_anterior_la_variacion_no_existe(): void
    {
        $this->venta($this->cliente('Colegio Belén'), '2026-09-02 10:00:00', 1_000_000);

        $cifras = $this->cifras(RangoDeReporte::Dias7);

        $this->assertSame([1_000_000, null], $cifras['Ventas']);
        $this->assertSame([1, null], $cifras['Pedidos completados']);
        $this->assertSame([100, null], $cifras['Entregas a tiempo']);
    }

    public function test_sin_pedidos_en_el_periodo_pero_con_anteriores_las_cifras_quedan_en_cero_o_sin_valor(): void
    {
        $this->venta($this->cliente('Colegio Belén'), '2026-08-25 10:00:00', 1_000_000);

        $reporte = $this->reporte(RangoDeReporte::Dias7);
        $cifras = $this->cifras(RangoDeReporte::Dias7);

        $this->assertFalse($reporte->sinDatos());
        $this->assertSame([0, -100], $cifras['Ventas']);
        $this->assertSame([null, null], $cifras['Ticket promedio']);
        $this->assertSame([null, null], $cifras['Entregas a tiempo']);
        $this->assertSame('—', $reporte->ventas->indicadores()[2]->texto());
        $this->assertSame('Q 0 vendidos · 0 pedidos completados en 7 días', $reporte->subtitulo());
    }

    public function test_sin_pedidos_completados_en_el_rango_ni_en_el_anterior_el_reporte_esta_vacio(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        // Un pedido entregado hace seis meses y otro sin entregar no hacen datos.
        $this->venta($cliente, '2026-03-01 10:00:00', 1_000_000);
        $this->entregado($cliente, '2026-09-02 10:00:00', [[null, 1, 1_000_000]], estado: EstadoPedido::EnProduccion);

        $reporte = $this->reporte(RangoDeReporte::Dias30);

        $this->assertTrue($reporte->sinDatos());
        $this->assertSame('Cómo va tu producción', $reporte->subtitulo());
        $this->assertSame([], $reporte->tecnicas);
    }

    public function test_la_serie_por_dia_alinea_cada_punto_con_su_equivalente_del_periodo_anterior(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->venta($cliente, '2026-09-01 10:00:00', 1_000_000);
        $this->venta($cliente, '2026-09-03 10:00:00', 3_000_000);
        $this->venta($cliente, '2026-09-03 16:00:00', 1_000_000);
        // El periodo anterior de «Este mes» (1 al 4) es del 28 al 31 de agosto.
        $this->venta($cliente, '2026-08-28 10:00:00', 700_000);
        $this->venta($cliente, '2026-08-31 10:00:00', 200_000);

        $serie = $this->reporte(RangoDeReporte::EsteMes)->ventas->serie;

        $this->assertSame(Agrupacion::DiaDelMes, $serie->agrupacion);
        $this->assertSame(['1 sep', '2 sep', '3 sep', '4 sep'], $serie->etiquetas);
        $this->assertSame([1_000_000, 0, 4_000_000, 0], $serie->actual);
        $this->assertSame([700_000, 0, 0, 200_000], $serie->anterior);
        $this->assertSame(4_000_000, $serie->mejorDiaCentavos);
        $this->assertSame(1_250_000, $serie->promedioDiarioCentavos);
        $this->assertSame(900_000, $serie->totalAnteriorCentavos);
    }

    public function test_los_treinta_dias_se_agrupan_por_semana_de_calendario_y_el_trimestre_por_mes(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->venta($cliente, '2026-08-07 10:00:00', 100_000);   // semana 32 (jueves 6 al domingo 9)
        $this->venta($cliente, '2026-08-12 10:00:00', 200_000);   // semana 33
        $this->venta($cliente, '2026-08-31 10:00:00', 400_000);   // semana 36 (lunes 31 al viernes 4)
        $this->venta($cliente, '2026-07-08 10:00:00', 50_000);    // un periodo antes de la semana 32
        $this->venta($cliente, '2026-05-10 10:00:00', 30_000);    // un periodo antes de julio

        $semanas = $this->reporte(RangoDeReporte::Dias30)->ventas->serie;

        $this->assertSame(Agrupacion::Semana, $semanas->agrupacion);
        $this->assertSame(['Sem 32', 'Sem 33', 'Sem 34', 'Sem 35', 'Sem 36'], $semanas->etiquetas);
        $this->assertSame([100_000, 200_000, 0, 0, 400_000], $semanas->actual);
        $this->assertSame([50_000, 0, 0, 0, 0], $semanas->anterior);

        $meses = $this->reporte(RangoDeReporte::Trimestre)->ventas->serie;

        $this->assertSame(Agrupacion::Mes, $meses->agrupacion);
        $this->assertSame(['Jul', 'Ago', 'Sep'], $meses->etiquetas);
        $this->assertSame([50_000, 700_000, 0], $meses->actual);
        // El trimestre dura 66 días: julio se compara con el 26 de abril al 26 de mayo.
        $this->assertSame([30_000, 0, 0], $meses->anterior);
    }

    public function test_cada_pedido_cuenta_en_la_tecnica_de_su_renglon_mas_grande_y_salen_las_que_no_vendieron(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $playera = $this->servicio('Playera 1 color', 'serigrafia');
        $gorra = $this->servicio('Gorra bordada', 'bordado');
        $this->servicio('Taza sublimada', 'sublimacion');

        // Un pedido mixto: la gorra pesa más que la playera, así que cuenta en Bordado.
        $this->entregado($cliente, '2026-09-02 10:00:00', [[$playera, 10, 1_000], [$gorra, 10, 5_000]]);
        $this->entregado($cliente, '2026-09-03 10:00:00', [[$playera, 100, 3_000]]);
        $this->entregado($cliente, '2026-09-03 11:00:00', [[$playera, 20, 2_000]]);
        // Sin servicio del catálogo no hay técnica.
        $this->entregado($cliente, '2026-09-03 12:00:00', [[null, 1, 10_000]]);

        $reporte = $this->reporte(RangoDeReporte::Dias30);
        $filas = array_map(static fn ($fila): array => [$fila->nombre, $fila->pedidos, $fila->ventasCentavos, $fila->proporcion], $reporte->tecnicas);

        $this->assertSame([
            ['Serigrafía', 2, 340_000, 100],
            ['Bordado', 1, 60_000, 50],
            ['Sin técnica', 1, 10_000, 50],
            ['Sublimación', 0, 0, 0],
        ], $filas);
        $this->assertSame(4, $reporte->pedidosPorTecnica());
        $this->assertSame(4, $reporte->ventas->pedidos);
    }

    public function test_el_uso_de_maquinas_mide_horas_terminadas_contra_las_disponibles_del_rango(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $pedido = $this->venta($cliente, '2026-09-02 10:00:00', 1_000_000);
        $pulpo = $this->maquina('Pulpo automático', 40);
        $prensa = $this->maquina('Prensa de calor', 36, ['cantidad' => 2], 'dtf');
        $this->maquina('Bordadora en mantenimiento', 40, ['activa' => false], 'bordado');
        $this->maquina('Máquina sin horas declaradas', 0, ['horas_por_semana' => null]);

        // Del pulpo: 36 h terminadas dentro de los siete días; lo pendiente, en curso o fuera del rango no cuenta.
        $this->trabajo($pedido, $pulpo, '2026-08-31', 20);
        $this->trabajo($pedido, $pulpo, '2026-09-02', 16);
        $this->trabajo($pedido, $pulpo, '2026-09-03', 8, 'pendiente');
        $this->trabajo($pedido, $pulpo, '2026-09-03', 8, 'en_curso');
        $this->trabajo($pedido, $pulpo, '2026-08-20', 8);
        $this->trabajo($pedido, $prensa, '2026-09-01', 5);

        $usos = $this->reporte(RangoDeReporte::Dias7)->maquinas;

        $this->assertSame(['Pulpo automático', 'Prensa de calor'], array_map(static fn ($uso): string => $uso->nombre, $usos));
        $this->assertSame([36, 40, 90], [$usos[0]->horasTrabajadas, $usos[0]->horasDisponibles, $usos[0]->porcentaje()]);
        $this->assertSame('alto', $usos[0]->nivel());
        // Dos unidades de 36 h por semana: 72 h disponibles en la semana.
        $this->assertSame([5, 72, 7], [$usos[1]->horasTrabajadas, $usos[1]->horasDisponibles, $usos[1]->porcentaje()]);
        $this->assertSame('bajo', $usos[1]->nivel());
        $this->assertTrue($usos[1]->desaprovechada());
        $this->assertFalse($usos[0]->desaprovechada());

        // En 30 días son 30/7 semanas: 40 h × 4.29 = 171 h.
        $this->assertSame([171, 309], array_map(static fn ($uso): int => $uso->horasDisponibles, $this->reporte(RangoDeReporte::Dias30)->maquinas));
    }

    public function test_los_niveles_de_uso_siguen_los_umbrales_del_diseno(): void
    {
        $uso = static fn (int $trabajadas): UsoDeMaquina => new UsoDeMaquina('M', $trabajadas, 100);

        $this->assertSame('alto', $uso(90)->nivel());
        $this->assertSame('medio', $uso(89)->nivel());
        $this->assertSame('medio', $uso(70)->nivel());
        $this->assertSame('bajo', $uso(69)->nivel());
        $this->assertFalse($uso(50)->desaprovechada());
        $this->assertTrue($uso(49)->desaprovechada());
    }

    public function test_el_top_de_servicios_suma_piezas_y_monto_con_el_precio_aplicado_y_deja_cinco(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $playera = $this->servicio('Playera 1 color');
        $gorra = $this->servicio('Gorra bordada', 'bordado');

        $this->entregado($cliente, '2026-09-01 10:00:00', [[$playera, 100, 3_000]]);
        $pedido = $this->entregado($cliente, '2026-09-02 10:00:00', [[$playera, 50, 4_000], [$gorra, 10, 10_000]]);
        // El precio especial del cliente es el que se cobra.
        $pedido->items()->where('servicio_id', $gorra->id)->update(['precio_especial_centavos' => 8_000]);
        $this->entregado($cliente, '2026-09-02 12:00:00', [[null, 5, 2_000]]);
        foreach (range(1, 5) as $n) {
            $this->entregado($cliente, '2026-09-03 10:00:00', [[$this->servicio("Servicio menor {$n}"), 1, $n * 100]]);
        }
        // Un pedido sin entregar no suma.
        $this->entregado($cliente, '2026-09-03 10:00:00', [[$gorra, 500, 10_000]], estado: EstadoPedido::EnProduccion);

        $top = $this->reporte(RangoDeReporte::Dias30)->servicios;

        $this->assertCount(5, $top);
        $this->assertSame(
            [[1, 'Playera 1 color', 150, 500_000, 100], [2, 'Gorra bordada', 10, 80_000, 16], [3, 'Trabajo suelto', 5, 10_000, 2]],
            array_map(static fn ($servicio): array => [$servicio->posicion, $servicio->nombre, $servicio->piezas, $servicio->ventasCentavos, $servicio->proporcion], array_slice($top, 0, 3)),
        );
        $this->assertSame('Servicio menor 5', $top[3]->nombre);
    }

    public function test_el_origen_separa_clientes_que_repiten_de_clientes_nuevos(): void
    {
        $repite = $this->cliente('Colegio Belén');
        $nuevo = $this->cliente('Cafetería La Ceiba');
        $enCurso = $this->cliente('Hotel Antigua Real');

        // Belén ya recibió un pedido antes del rango (30 días: desde el 6 de agosto).
        $this->venta($repite, '2026-07-20 10:00:00', 1_000_000);
        $this->venta($repite, '2026-08-20 10:00:00', 2_000_000);
        $this->venta($repite, '2026-08-25 10:00:00', 1_000_000);
        // La Ceiba compra dos veces dentro del rango, pero es su primera compra: es un solo cliente nuevo.
        $this->venta($nuevo, '2026-08-10 10:00:00', 600_000);
        $this->venta($nuevo, '2026-09-01 10:00:00', 400_000);
        // Antigua tiene un pedido anterior que todavía no se entrega: no se le había comprado antes.
        $this->entregado($enCurso, '2026-07-25 10:00:00', [[null, 1, 5_000_000]], estado: EstadoPedido::EnProduccion);
        $this->venta($enCurso, '2026-09-02 10:00:00', 1_000_000);

        $origen = $this->reporte(RangoDeReporte::Dias30)->origen;

        $this->assertSame([3_000_000, 1], [$origen->repiteCentavos, $origen->repiteClientes]);
        $this->assertSame([2_000_000, 2], [$origen->nuevoCentavos, $origen->nuevoClientes]);
        $this->assertSame([60, 40], [$origen->porcentajeQueRepite(), $origen->porcentajeNuevo()]);
    }

    public function test_sin_ventas_el_origen_no_divide_entre_cero(): void
    {
        $this->venta($this->cliente('Colegio Belén'), '2026-08-25 10:00:00', 1_000_000);

        $origen = $this->reporte(RangoDeReporte::Dias7)->origen;

        $this->assertTrue($origen->sinVentas());
        $this->assertSame([0, 0], [$origen->porcentajeQueRepite(), $origen->porcentajeNuevo()]);
    }

    public function test_sin_permiso_para_ver_precios_nada_de_dinero_se_calcula(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->venta($cliente, '2026-09-02 10:00:00', 1_000_000, servicio: $this->servicio('Playera 1 color'));

        $reporte = $this->reporte(RangoDeReporte::Dias30, conMontos: false);

        $this->assertNull($reporte->ventas->ventasCentavos);
        $this->assertNull($reporte->ventas->serie);
        $this->assertSame([], $reporte->servicios);
        $this->assertNull($reporte->origen);
        $this->assertSame([null], array_unique(array_map(static fn ($fila): ?int => $fila->ventasCentavos, $reporte->tecnicas)));
        $this->assertSame(['Pedidos completados', 'Entregas a tiempo'], array_map(static fn (Indicador $i): string => $i->etiqueta, $reporte->ventas->indicadores()));
        $this->assertSame('1 pedido completado en 30 días', $reporte->subtitulo());
    }

    public function test_un_taller_nunca_cuenta_los_pedidos_de_otro(): void
    {
        $otro = $this->crearTaller();
        $this->venta($this->cliente('Cliente ajeno', $otro), '2026-09-02 10:00:00', 9_000_000, servicio: $this->servicio('Servicio ajeno', taller: $otro));
        $this->maquina('Máquina ajena', 40, taller: $otro);
        $this->venta($this->cliente('Cliente propio'), '2026-09-02 10:00:00', 1_000_000);

        $reporte = $this->reporte(RangoDeReporte::Dias30);

        $this->assertSame(1_000_000, $reporte->ventas->ventasCentavos);
        $this->assertSame(1, $reporte->ventas->pedidos);
        $this->assertSame([], $reporte->maquinas);
        $this->assertSame(['Trabajo suelto'], array_map(static fn ($servicio): string => $servicio->nombre, $reporte->servicios));
        $this->assertSame(0, $reporte->origen->repiteClientes);
        $this->assertSame(1, $reporte->origen->nuevoClientes);
    }

    public function test_los_rangos_y_su_texto(): void
    {
        $hoy = CarbonImmutable::parse('2026-09-04');

        $this->assertSame('29 ago – 4 sep 2026', RangoDeReporte::Dias7->periodo($hoy)->texto());
        $this->assertSame('6 ago – 4 sep 2026', RangoDeReporte::Dias30->periodo($hoy)->texto());
        $this->assertSame('1 – 4 sep 2026', RangoDeReporte::EsteMes->periodo($hoy)->texto());
        $this->assertSame('1 jul – 4 sep 2026', RangoDeReporte::Trimestre->periodo($hoy)->texto());
        $this->assertSame('1 dic 2026', RangoDeReporte::EsteMes->periodo(CarbonImmutable::parse('2026-12-01'))->texto());
        $this->assertSame([7, 30, 4, 66], array_map(static fn (RangoDeReporte $rango): int => $rango->periodo($hoy)->dias, RangoDeReporte::cases()));

        $anterior = RangoDeReporte::Trimestre->periodo($hoy)->anterior();
        $this->assertSame('26 abr – 30 jun 2026', $anterior->texto());
        $this->assertSame(RangoDeReporte::Dias30, RangoDeReporte::desde('cualquier-cosa'));
        $this->assertSame(RangoDeReporte::Dias7, RangoDeReporte::desde('7-dias'));
    }
}
