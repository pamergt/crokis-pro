<?php

namespace Tests\Unit;

use App\Services\Pedidos\ImpuestoDelPedido;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * El cálculo del IVA y el redondeo de un pedido: aritmética entera, la mitad
 * hacia arriba, sin que ningún decimal flotante intervenga.
 */
class ImpuestoDelPedidoTest extends TestCase
{
    private ImpuestoDelPedido $impuesto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->impuesto = new ImpuestoDelPedido;
    }

    /**
     * @return array<string, array{string, int, int}>
     */
    public static function modos(): array
    {
        return [
            'incluido: el total es el subtotal' => ['incluido', 0, 384_000],
            'sin IVA: el total es el subtotal' => ['sin_iva', 0, 384_000],
            'separado: el total suma el 12 %' => ['separado', 46_080, 430_080],
        ];
    }

    #[DataProvider('modos')]
    public function test_los_tres_modos_de_iva(string $modo, int $iva, int $total): void
    {
        $desglose = $this->impuesto->calcular(384_000, $modo, '12.00', false);

        $this->assertSame(384_000, $desglose->subtotalCentavos);
        $this->assertSame($iva, $desglose->ivaCentavos);
        $this->assertSame(0, $desglose->redondeoCentavos);
        $this->assertSame($total, $desglose->totalCentavos);
        $this->assertSame($modo === 'separado', $desglose->ivaSeparado);
        $this->assertSame($modo === 'separado' ? '12.00' : '0.00', $desglose->ivaPorcentaje());
    }

    public function test_fuera_del_modo_separado_el_porcentaje_no_cuenta(): void
    {
        $this->assertSame(0, $this->impuesto->calcular(10_000, 'incluido', 'no es un número', false)->ivaCentavos);
        $this->assertSame(0, $this->impuesto->calcular(10_000, 'sin_iva', '99.99', false)->ivaCentavos);
    }

    /**
     * @return array<string, array{int, string, int}>
     */
    public static function ivaAlCentavo(): array
    {
        return [
            'nada de subtotal, nada de IVA' => [0, '12.00', 0],
            '1 centavo: 0.12 baja' => [1, '12.00', 0],
            '4 centavos: 0.48 baja' => [4, '12.00', 0],
            '5 centavos: 0.60 sube' => [5, '12.00', 1],
            '42 centavos: 5.04 baja' => [42, '12.00', 5],
            'Q 41.67: 5.0004 baja' => [4_167, '12.00', 500],
            'Q 41.70: 5.004 baja' => [4_170, '12.00', 500],
            'justo en la mitad sube (10 % de 5)' => [5, '10.00', 1],
            'justo en la mitad sube (12.5 % de 4)' => [4, '12.50', 1],
            'justo debajo de la mitad baja (12.5 % de 3)' => [3, '12.50', 0],
            'un porcentaje entero escrito sin decimales' => [10_000, '12', 1_200],
            'un porcentaje con un decimal' => [10_000, '12.5', 1_250],
            'el IVA se redondea una vez sobre todo el subtotal, no por renglón' => [3_333 * 3, '12.00', 1_200],
        ];
    }

    #[DataProvider('ivaAlCentavo')]
    public function test_el_iva_se_redondea_al_centavo_con_la_mitad_hacia_arriba(int $subtotal, string $porcentaje, int $iva): void
    {
        $desglose = $this->impuesto->calcular($subtotal, 'separado', $porcentaje, false);

        $this->assertSame($iva, $desglose->ivaCentavos);
        $this->assertSame($subtotal + $iva, $desglose->totalCentavos);
    }

    /**
     * @return array<string, array{int, int, int}>
     */
    public static function redondeos(): array
    {
        return [
            'ya es un quetzal exacto' => [123_400, 0, 123_400],
            '49 centavos bajan' => [123_449, -49, 123_400],
            '50 centavos suben (la mitad hacia arriba)' => [123_450, 50, 123_500],
            '99 centavos suben' => [123_499, 1, 123_500],
            '1 centavo baja' => [123_401, -1, 123_400],
            'menos de 50 centavos de total bajan a cero' => [49, -49, 0],
            'cero sigue en cero' => [0, 0, 0],
        ];
    }

    #[DataProvider('redondeos')]
    public function test_redondea_el_total_al_quetzal_mas_cercano(int $subtotal, int $redondeo, int $total): void
    {
        $desglose = $this->impuesto->calcular($subtotal, 'incluido', '12.00', true);

        $this->assertSame($redondeo, $desglose->redondeoCentavos);
        $this->assertSame($total, $desglose->totalCentavos);
        $this->assertSame($subtotal, $desglose->subtotalCentavos);
    }

    public function test_sin_la_preferencia_no_redondea(): void
    {
        $this->assertSame(123_449, $this->impuesto->calcular(123_449, 'incluido', '12.00', false)->totalCentavos);
    }

    public function test_el_redondeo_se_hace_sobre_el_total_con_iva(): void
    {
        // Q 123.45 + 12 % (14.81) = Q 138.26 → Q 138.
        $desglose = $this->impuesto->calcular(12_345, 'separado', '12.00', true);

        $this->assertSame([1_481, -26, 13_800], [$desglose->ivaCentavos, $desglose->redondeoCentavos, $desglose->totalCentavos]);
        $this->assertSame($desglose->subtotalCentavos + $desglose->ivaCentavos + $desglose->redondeoCentavos, $desglose->totalCentavos);
    }

    public function test_el_redondeo_nunca_se_pasa_de_medio_quetzal(): void
    {
        for ($total = 0; $total <= 1_000; $total++) {
            $desglose = $this->impuesto->calcular($total, 'incluido', '12.00', true);

            $this->assertGreaterThanOrEqual(-49, $desglose->redondeoCentavos);
            $this->assertLessThanOrEqual(50, $desglose->redondeoCentavos);
            $this->assertSame(0, $desglose->totalCentavos % 100);
        }
    }

    public function test_los_montos_grandes_no_pierden_un_centavo(): void
    {
        // Q 999,999.99 × 1 000 000 piezas, el máximo que admite la pantalla.
        $desglose = $this->impuesto->calcular(99_999_999_000_000, 'separado', '12.00', true);

        $this->assertSame(11_999_999_880_000, $desglose->ivaCentavos);
        $this->assertSame(111_999_998_880_000, $desglose->totalCentavos);
        $this->assertSame(0, $desglose->redondeoCentavos);
    }

    public function test_lee_el_porcentaje_como_lo_guarda_la_base_y_lo_escribe_de_vuelta(): void
    {
        $this->assertSame(1_200, ImpuestoDelPedido::centesimasDePorcentaje('12.00'));
        $this->assertSame(1_200, ImpuestoDelPedido::centesimasDePorcentaje('12'));
        $this->assertSame(1_250, ImpuestoDelPedido::centesimasDePorcentaje(' 12.5 '));
        $this->assertSame(0, ImpuestoDelPedido::centesimasDePorcentaje('0.00'));
        $this->assertSame('12.00', ImpuestoDelPedido::porcentajeDeCentesimas(1_200));
        $this->assertSame('7.05', ImpuestoDelPedido::porcentajeDeCentesimas(705));
        $this->assertSame('0.00', ImpuestoDelPedido::porcentajeDeCentesimas(0));
    }

    public function test_la_etiqueta_del_iva_trae_el_porcentaje_sin_ceros_de_mas(): void
    {
        $this->assertSame('IVA (12 %)', ImpuestoDelPedido::etiquetaDeIva('12.00'));
        $this->assertSame('IVA (12.5 %)', ImpuestoDelPedido::etiquetaDeIva('12.50'));
        $this->assertSame('IVA (10 %)', ImpuestoDelPedido::etiquetaDeIva('10.00'));
        $this->assertSame('IVA (100 %)', ImpuestoDelPedido::etiquetaDeIva('100.00'));
        $this->assertSame('IVA (0 %)', ImpuestoDelPedido::etiquetaDeIva('0.00'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function porcentajesInvalidos(): array
    {
        return [
            'vacío' => [''],
            'texto' => ['doce'],
            'negativo' => ['-12'],
            'con coma' => ['12,5'],
            'con signo de porcentaje' => ['12%'],
        ];
    }

    #[DataProvider('porcentajesInvalidos')]
    public function test_rechaza_un_porcentaje_que_no_es_un_numero(string $porcentaje): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->impuesto->calcular(1_000, 'separado', $porcentaje, false);
    }

    public function test_rechaza_un_modo_desconocido_y_un_subtotal_negativo(): void
    {
        try {
            $this->impuesto->calcular(1_000, 'mitad', '12.00', false);
            $this->fail('Un modo de IVA desconocido tiene que fallar.');
        } catch (InvalidArgumentException $error) {
            $this->assertStringContainsString('mitad', $error->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->impuesto->calcular(-1, 'incluido', '12.00', false);
    }

    public function test_dice_si_hay_algo_que_explicar_entre_el_subtotal_y_el_total(): void
    {
        $this->assertFalse($this->impuesto->calcular(1_000, 'incluido', '12.00', false)->tieneDesglose());
        $this->assertFalse($this->impuesto->calcular(1_000, 'sin_iva', '12.00', false)->tieneDesglose());
        $this->assertFalse($this->impuesto->calcular(1_000, 'incluido', '12.00', true)->tieneDesglose(), 'un total ya redondo no tiene redondeo que mostrar');
        $this->assertTrue($this->impuesto->calcular(1_001, 'incluido', '12.00', true)->tieneDesglose());
        $this->assertTrue($this->impuesto->calcular(1_000, 'separado', '12.00', false)->tieneDesglose());
        $this->assertTrue($this->impuesto->calcular(0, 'separado', '12.00', false)->tieneDesglose(), 'con IVA por separado el desglose se ve aunque todavía no haya monto');
    }
}
