<?php

namespace Tests\Feature\Catalogo;

use App\Enums\TipoProducto;
use App\Models\Catalogo\EscalaPrecio;
use App\Services\Catalogo\EscalasDeServicio;
use App\Services\Catalogo\VistaPreviaDeCotizacion;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Reglas de las escalas de precio, cómo se escriben en pantalla y los
 * juegos de tallas de cada tipo de producto.
 */
class EscalasDeServicioTest extends TestCase
{
    private EscalasDeServicio $escalas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->escalas = new EscalasDeServicio;
    }

    public function test_escalas_en_orden_sin_cruces_no_tienen_errores(): void
    {
        $this->assertSame([], $this->escalas->errores([
            ['desde' => 1, 'hasta' => 49, 'precio' => 100],
            ['desde' => 50, 'hasta' => 99, 'precio' => 90],
            ['desde' => 100, 'hasta' => null, 'precio' => 80],
        ]));
    }

    public function test_el_orden_en_que_se_escriben_no_importa(): void
    {
        $this->assertSame([], $this->escalas->errores([
            ['desde' => 100, 'hasta' => null, 'precio' => 80],
            ['desde' => 1, 'hasta' => 99, 'precio' => 100],
        ]));
    }

    public function test_detecta_el_cruce_con_cualquier_escala_anterior_y_no_solo_con_la_inmediata(): void
    {
        $errores = $this->escalas->errores([
            ['desde' => 1, 'hasta' => 100, 'precio' => 100],
            ['desde' => 10, 'hasta' => 20, 'precio' => 90],
            ['desde' => 30, 'hasta' => 40, 'precio' => 80],
        ]);

        $this->assertSame(['escalas.1.desde', 'escalas.2.desde'], array_keys($errores));
    }

    public function test_una_escala_que_empieza_donde_otra_termina_se_cruza(): void
    {
        $this->assertSame(['escalas.1.desde'], array_keys($this->escalas->errores([
            ['desde' => 1, 'hasta' => 50, 'precio' => 100],
            ['desde' => 50, 'hasta' => 99, 'precio' => 90],
        ])));
    }

    public function test_dos_escalas_con_el_mismo_desde_se_cruzan(): void
    {
        $this->assertCount(1, $this->escalas->errores([
            ['desde' => 1, 'hasta' => 10, 'precio' => 100],
            ['desde' => 1, 'hasta' => 20, 'precio' => 90],
        ]));
    }

    public function test_una_escala_sin_tope_cruza_a_las_siguientes(): void
    {
        $this->assertSame(['escalas.1.desde'], array_keys($this->escalas->errores([
            ['desde' => 1, 'hasta' => null, 'precio' => 100],
            ['desde' => 500, 'hasta' => null, 'precio' => 90],
        ])));
    }

    public function test_un_hasta_menor_que_el_desde_es_un_error_de_esa_escala(): void
    {
        $this->assertSame(['escalas.0.hasta'], array_keys($this->escalas->errores([
            ['desde' => 50, 'hasta' => 10, 'precio' => 100],
        ])));
    }

    public function test_siguiente_desde_suma_uno_al_hasta_o_en_su_defecto_al_desde_de_la_ultima(): void
    {
        $this->assertSame(1, $this->escalas->siguienteDesde([]));
        $this->assertSame(50, $this->escalas->siguienteDesde([['desde' => '1', 'hasta' => '49']]));
        $this->assertSame(251, $this->escalas->siguienteDesde([['desde' => '1', 'hasta' => '49'], ['desde' => '250', 'hasta' => '']]));
        $this->assertSame(2, $this->escalas->siguienteDesde([['desde' => 'x', 'hasta' => '']]) + 1);
    }

    public function test_los_montos_se_escriben_en_quetzales_con_separador_de_miles(): void
    {
        $this->assertSame('Q 0.05', EscalasDeServicio::quetzales(5));
        $this->assertSame('Q 45.00', EscalasDeServicio::quetzales(4_500));
        $this->assertSame('Q 1,234.50', EscalasDeServicio::quetzales(123_450));
    }

    public function test_el_rango_es_el_menor_y_el_mayor_precio_y_ignora_los_precios_en_cero(): void
    {
        $this->assertSame('Q 28.00 – Q 45.00', $this->escalas->rango($this->coleccion([4_500, 3_800, 2_800])));
        $this->assertSame('Q 35.00', $this->escalas->rango($this->coleccion([3_500])));
        $this->assertSame('Q 35.00', $this->escalas->rango($this->coleccion([3_500, 3_500])));
        $this->assertSame('Q 35.00', $this->escalas->rango($this->coleccion([0, 3_500])));
        $this->assertSame('Sin precio', $this->escalas->rango($this->coleccion([])));
        $this->assertSame('Sin precio', $this->escalas->rango($this->coleccion([0])));
    }

    public function test_la_etiqueta_de_una_escala(): void
    {
        $this->assertSame('1–49 pzas', $this->escalas->etiqueta(new EscalaPrecio(['desde' => 1, 'hasta' => 49, 'precio_centavos' => 1])));
        $this->assertSame('250+ pzas', $this->escalas->etiqueta(new EscalaPrecio(['desde' => 250, 'hasta' => null, 'precio_centavos' => 1])));
    }

    public function test_la_vista_previa_sin_escalas_ni_cantidad_no_tiene_precio(): void
    {
        $vista = app(VistaPreviaDeCotizacion::class);

        $sinEscalas = $vista->para([], '10', '', '', false);
        $this->assertSame('—', $sinEscalas['precio']);
        $this->assertSame('Sin definir', $sinEscalas['entrega']);
        $this->assertStringStartsWith('Esa cantidad no cae en ninguna escala', $sinEscalas['aviso']);

        $this->assertSame('Total 0 piezas', $vista->para([['desde' => '1', 'hasta' => '', 'precio' => 100]], 'abc', '', '', false)['totalEtiqueta']);
    }

    public function test_una_escala_sin_precio_todavia_no_cotiza(): void
    {
        $vista = app(VistaPreviaDeCotizacion::class)->para([['desde' => '1', 'hasta' => '', 'precio' => 0]], '5', '', '2', false);

        $this->assertSame('1+ pzas', $vista['escala']);
        $this->assertSame('—', $vista['precio']);
        $this->assertSame('2 días hábiles', $vista['entrega']);
    }

    public function test_cada_tipo_de_producto_tiene_su_juego_de_tallas(): void
    {
        $prenda = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];

        $this->assertSame($prenda, TipoProducto::Playera->tallas());
        $this->assertSame($prenda, TipoProducto::Polo->tallas());
        $this->assertSame($prenda, TipoProducto::Sudadero->tallas());
        $this->assertSame(['28', '30', '32', '34', '36', '38', '40'], TipoProducto::Overol->tallas());
        $this->assertSame(['Ajustable', 'Talla única', 'S/M', 'L/XL'], TipoProducto::Gorra->tallas());

        foreach ([TipoProducto::Delantal, TipoProducto::BolsaManta, TipoProducto::Toalla, TipoProducto::Taza, TipoProducto::Llavero, TipoProducto::Impreso, TipoProducto::Otro] as $sinTallas) {
            $this->assertFalse($sinTallas->llevaTallas(), $sinTallas->value);
            $this->assertNull($sinTallas->etiquetaDeTallas());
        }

        $this->assertSame('Tallas de overol', TipoProducto::Overol->etiquetaDeTallas());
        $this->assertCount(12, TipoProducto::cases());
    }

    /**
     * @param  list<int>  $precios
     * @return Collection<int, EscalaPrecio>
     */
    private function coleccion(array $precios): Collection
    {
        return collect($precios)->map(fn (int $precio, int $i): EscalaPrecio => new EscalaPrecio(['desde' => $i + 1, 'hasta' => null, 'precio_centavos' => $precio]));
    }
}
