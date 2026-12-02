<?php

namespace Tests\Feature\Reportes;

use App\Enums\ClaveRol;
use App\Models\Ventas\Pedido;
use Illuminate\Testing\TestResponse;

/**
 * La descarga en CSV con el IVA de los pedidos: la columna «IVA (Q)» solo sale
 * si algún pedido del periodo se registró con IVA por separado; el «Monto (Q)»
 * sigue siendo lo que debe el cliente (con el IVA). Reloj fijo: viernes 4 de septiembre de 2026.
 */
class ReportesExportacionIvaTest extends PruebaDeReportes
{
    private const BOM = "\xEF\xBB\xBF";

    public function test_con_pedidos_con_iva_el_archivo_trae_la_columna_y_el_monto_incluye_el_iva(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $conIva = $this->conIva($this->venta($cliente, '2026-09-02 10:00:00', 384_000), 46_080);
        $sinIva = $this->venta($cliente, '2026-09-03 10:00:00', 125_075);

        $filas = $this->filas($this->exportar());

        $this->assertSame(['Número', 'Cliente', 'Servicio', 'Técnica', 'Fecha de entrega', 'Entregado el', 'Monto (Q)', 'IVA (Q)'], $filas[0]);
        $this->assertSame(['PD-'.$conIva->numero, '4300.80', '460.80'], [$filas[1][0], $filas[1][6], $filas[1][7]]);
        $this->assertSame(['PD-'.$sinIva->numero, '1250.75', '0.00'], [$filas[2][0], $filas[2][6], $filas[2][7]]);
    }

    public function test_sin_pedidos_con_iva_el_archivo_sale_como_siempre(): void
    {
        $this->venta($this->cliente('Colegio Belén'), '2026-09-02 10:00:00', 100_000);

        $filas = $this->filas($this->exportar());

        $this->assertSame(['Número', 'Cliente', 'Servicio', 'Técnica', 'Fecha de entrega', 'Entregado el', 'Monto (Q)'], $filas[0]);
        $this->assertCount(7, $filas[1]);
    }

    public function test_un_pedido_con_iva_de_otro_periodo_u_otro_taller_no_agrega_la_columna(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->venta($cliente, '2026-09-02 10:00:00', 100_000);
        $this->conIva($this->venta($cliente, '2026-07-01 10:00:00', 100_000), 12_000);

        $otro = $this->crearTaller();
        $this->conIva($this->venta($this->cliente('Cliente ajeno', $otro), '2026-09-02 10:00:00', 100_000), 12_000);

        $this->assertCount(7, $this->filas($this->exportar('?rango=7-dias'))[0]);
    }

    public function test_quien_no_ve_precios_no_recibe_ni_el_monto_ni_el_iva(): void
    {
        $this->conIva($this->venta($this->cliente('Colegio Belén'), '2026-09-02 10:00:00', 112_000), 12_000);
        $this->limitarRol(ClaveRol::Gerente, ['inicio.ver', 'reportes.ver', 'pedidos.ver']);

        $filas = $this->filas($this->exportar(rol: ClaveRol::Gerente));

        $this->assertSame(['Número', 'Cliente', 'Servicio', 'Técnica', 'Fecha de entrega', 'Entregado el'], $filas[0]);
        $this->assertCount(6, $filas[1]);
    }

    /**
     * Marca el pedido como registrado con IVA por separado al 12 %.
     */
    private function conIva(Pedido $pedido, int $ivaCentavos): Pedido
    {
        $pedido->forceFill(['iva_centavos' => $ivaCentavos, 'iva_porcentaje' => '12.00', 'total_centavos' => $pedido->total_centavos + $ivaCentavos])->save();

        return $pedido->refresh();
    }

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
}
