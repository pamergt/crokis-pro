<?php

namespace Tests\Feature\Reportes;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Models\Auditoria\RegistroAuditoria;
use Illuminate\Testing\TestResponse;

/**
 * «Exportar»: la descarga en CSV de los pedidos completados del rango.
 * Reloj fijo: viernes 4 de septiembre de 2026.
 */
class ReportesExportacionTest extends PruebaDeReportes
{
    private const BOM = "\xEF\xBB\xBF";

    private function exportar(string $consulta = '', ?ClaveRol $rol = null): TestResponse
    {
        return $this->entrarComo($this->miembro($rol ?? ClaveRol::Dueno), $this->taller)->get('/reportes/exportar'.$consulta);
    }

    /**
     * Las filas del CSV (sin el BOM), cada una como lista de celdas.
     *
     * @return list<list<string>>
     */
    private function filas(TestResponse $respuesta): array
    {
        $contenido = $respuesta->streamedContent();
        $this->assertStringStartsWith(self::BOM, $contenido);

        $lineas = array_filter(explode("\r\n", substr($contenido, strlen(self::BOM))), static fn (string $linea): bool => $linea !== '');

        return array_values(array_map(static fn (string $linea): array => str_getcsv($linea, ',', '"', ''), $lineas));
    }

    public function test_baja_un_csv_utf8_con_bom_con_los_pedidos_completados_del_rango(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $playera = $this->servicio('Playera 1 color', 'serigrafia');
        $gorra = $this->servicio('Gorra bordada', 'bordado');

        $mixto = $this->entregado($cliente, '2026-09-03 10:00:00', [[$playera, 10, 1_000], [$gorra, 5, 2_050]], promesa: '2026-09-05');
        $solo = $this->venta($cliente, '2026-09-01 15:30:00', 1_250_075);
        // Fuera: sin entregar, eliminado, de otro rango y de otro taller.
        $this->entregado($cliente, '2026-09-02 10:00:00', [[$playera, 1, 99_000]], estado: EstadoPedido::Listo);
        $this->venta($cliente, '2026-09-02 11:00:00', 99_000)->delete();
        $this->venta($cliente, '2026-07-01 10:00:00', 99_000);
        $otro = $this->crearTaller();
        $this->venta($this->cliente('Cliente ajeno', $otro), '2026-09-02 10:00:00', 99_000);

        $respuesta = $this->exportar('?rango=30-dias');

        $respuesta->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertDownload('pedidos-completados-30-dias-2026-09-04.csv');
        $this->assertSame([
            ['Número', 'Cliente', 'Servicio', 'Técnica', 'Fecha de entrega', 'Entregado el', 'Monto (Q)'],
            ['PD-'.$solo->numero, 'Colegio Belén', 'Trabajo suelto', '', '01/09/2026', '01/09/2026', '12500.75'],
            ['PD-'.$mixto->numero, 'Colegio Belén', 'Gorra bordada, Playera 1 color', 'Bordado, Serigrafía', '05/09/2026', '03/09/2026', '202.50'],
        ], $this->filas($respuesta));
    }

    public function test_el_rango_de_la_exportacion_es_el_que_se_pidio(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $reciente = $this->venta($cliente, '2026-09-02 10:00:00', 100_000);
        $anterior = $this->venta($cliente, '2026-08-15 10:00:00', 100_000);

        $numeros = fn (string $consulta): array => array_column(array_slice($this->filas($this->exportar($consulta)), 1), 0);

        $this->assertSame(['PD-'.$reciente->numero], $numeros('?rango=7-dias'));
        $this->assertSame(['PD-'.$reciente->numero], $numeros('?rango=este-mes'));
        $this->assertSame(['PD-'.$anterior->numero, 'PD-'.$reciente->numero], $numeros('?rango=30-dias'));
        // Sin rango o con uno raro, 30 días.
        $this->assertSame($numeros('?rango=30-dias'), $numeros(''));
        $this->assertSame($numeros('?rango=30-dias'), $numeros('?rango=raro'));
    }

    public function test_el_dia_de_entrega_es_el_de_hora_de_guatemala(): void
    {
        $this->venta($this->cliente('Colegio Belén'), '2026-09-03 23:30:00', 100_000);

        $fila = $this->filas($this->exportar('?rango=7-dias'))[1];

        $this->assertSame('03/09/2026', $fila[5]);
    }

    public function test_sin_permiso_para_ver_precios_el_archivo_no_lleva_el_monto(): void
    {
        $this->venta($this->cliente('Colegio Belén'), '2026-09-02 10:00:00', 100_000);
        $this->limitarRol(ClaveRol::Gerente, ['inicio.ver', 'reportes.ver', 'pedidos.ver']);

        $filas = $this->filas($this->exportar(rol: ClaveRol::Gerente));

        $this->assertSame(['Número', 'Cliente', 'Servicio', 'Técnica', 'Fecha de entrega', 'Entregado el'], $filas[0]);
        $this->assertCount(6, $filas[1]);
    }

    public function test_un_texto_que_parece_formula_no_se_ejecuta_en_la_hoja_de_calculo(): void
    {
        $this->venta($this->cliente('=HYPERLINK("http://malo.example")'), '2026-09-02 10:00:00', 100_000);
        $this->venta($this->cliente('+52 Distribuidora'), '2026-09-02 11:00:00', 100_000);
        $this->venta($this->cliente('Colegio, "Belén"'), '2026-09-02 12:00:00', 100_000);

        $filas = $this->filas($this->exportar());

        $this->assertSame(['\'=HYPERLINK("http://malo.example")', "'+52 Distribuidora", 'Colegio, "Belén"'], array_column(array_slice($filas, 1), 1));
    }

    public function test_sin_pedidos_baja_solo_la_cabecera(): void
    {
        $this->assertCount(1, $this->filas($this->exportar()));
    }

    public function test_exporta_muchos_pedidos_sin_perder_ninguno(): void
    {
        $cliente = $this->cliente('Colegio Belén');

        foreach (range(1, 120) as $n) {
            $this->venta($cliente, '2026-09-02 10:00:00', $n * 100);
        }

        $this->assertCount(121, $this->filas($this->exportar()));
    }

    public function test_cada_exportacion_queda_en_la_bitacora(): void
    {
        $this->exportar('?rango=7-dias')->assertOk();

        $registro = RegistroAuditoria::query()->where('evento', 'reportes.exportado')->sole();

        $this->assertSame($this->taller->id, $registro->taller_id);
        $this->assertSame($this->duenoDe($this->taller)->id, $registro->usuario_id);
        $this->assertSame('Exportó los pedidos completados de 7 días', $registro->descripcion);
        $this->assertSame('29 ago – 4 sep 2026', $registro->detalle);
        $this->assertSame(['rango' => '7-dias', 'archivo' => 'pedidos-completados-7-dias-2026-09-04.csv'], $registro->datos);
    }

    public function test_quien_no_puede_o_el_plan_que_no_lo_incluye_no_dejan_rastro_ni_archivo(): void
    {
        $this->exportar(rol: ClaveRol::Ventas)->assertForbidden();

        $sinReportes = $this->tallerConPlan(incluyeReportes: false);
        $this->entrarComo($this->duenoDe($sinReportes), $sinReportes)->get('/reportes/exportar')->assertForbidden();

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'reportes.exportado')->count());
    }
}
