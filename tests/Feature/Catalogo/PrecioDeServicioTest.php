<?php

namespace Tests\Feature\Catalogo;

use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\PrecioCliente;
use App\Services\Catalogo\PrecioDeServicio;
use Tests\TestCase;

/**
 * Contrato de precios que comparten Catálogo y Pedidos.
 */
class PrecioDeServicioTest extends TestCase
{
    private Taller $taller;

    private Taller $ajeno;

    private Servicio $servicio;

    protected function setUp(): void
    {
        parent::setUp();

        // Los dos talleres se crean antes de limitar el ámbito a uno.
        $this->taller = $this->crearTaller();
        $this->ajeno = $this->crearTaller();
        $this->contexto()->usarTaller($this->taller);

        $categoria = Categoria::query()->create(['nombre' => 'Serigrafía']);
        $this->servicio = Servicio::query()->create(['categoria_id' => $categoria->id, 'nombre' => 'Playera 1 color']);

        // Q 45, Q 38, Q 32 y Q 28 según la cantidad, como en el diseño.
        foreach ([[1, 49, 4500], [50, 99, 3800], [100, 249, 3200], [250, null, 2800]] as $orden => [$desde, $hasta, $precio]) {
            EscalaPrecio::query()->create([
                'servicio_id' => $this->servicio->id, 'desde' => $desde, 'hasta' => $hasta, 'precio_centavos' => $precio, 'orden' => $orden,
            ]);
        }
    }

    public function test_el_precio_de_catalogo_sale_de_la_escala_que_cubre_la_cantidad(): void
    {
        $precios = app(PrecioDeServicio::class);

        $this->assertSame(4500, $precios->deCatalogo($this->servicio, 1));
        $this->assertSame(4500, $precios->deCatalogo($this->servicio, 49));
        $this->assertSame(3800, $precios->deCatalogo($this->servicio, 50));
        $this->assertSame(3200, $precios->deCatalogo($this->servicio, 120));
        $this->assertSame(2800, $precios->deCatalogo($this->servicio, 250));
        $this->assertSame(2800, $precios->deCatalogo($this->servicio, 100_000), 'sin tope en la última escala');
    }

    public function test_sin_escala_que_cubra_la_cantidad_no_hay_precio(): void
    {
        $precios = app(PrecioDeServicio::class);

        $this->assertNull($precios->deCatalogo($this->servicio, 0));
        $this->assertNull($precios->deCatalogo($this->servicio, -5));

        EscalaPrecio::query()->where('servicio_id', $this->servicio->id)->where('desde', 1)->delete();

        $this->assertNull($precios->deCatalogo($this->servicio->fresh(), 10), 'hueco entre escalas');
    }

    public function test_el_precio_especial_del_cliente_reemplaza_al_de_catalogo(): void
    {
        $cliente = Cliente::query()->create(['nombre' => 'Colegio Belén', 'telefono' => '5548 2210']);
        $otro = Cliente::query()->create(['nombre' => 'Cervecería Zona 4', 'telefono' => '4412 8890']);
        PrecioCliente::query()->create(['cliente_id' => $cliente->id, 'servicio_id' => $this->servicio->id, 'precio_centavos' => 3000]);

        $precios = app(PrecioDeServicio::class);

        $this->assertSame(3000, $precios->paraCliente($this->servicio, 10, $cliente));
        $this->assertSame(3000, $precios->paraCliente($this->servicio, 500, $cliente), 'sea cual sea la cantidad');
        $this->assertSame(4500, $precios->paraCliente($this->servicio, 10, $otro));
        $this->assertSame(4500, $precios->paraCliente($this->servicio, 10, null));
    }

    public function test_calcula_el_total_y_la_variacion_contra_catalogo(): void
    {
        $precios = app(PrecioDeServicio::class);

        $this->assertSame(384_000, $precios->total(120, 3200));
        $this->assertSame(-10, $precios->variacionContraCatalogo(3200, 2880));
        $this->assertSame(25, $precios->variacionContraCatalogo(4000, 5000));
        $this->assertSame(0, $precios->variacionContraCatalogo(0, 5000));
    }

    public function test_los_precios_de_un_taller_no_se_ven_desde_otro(): void
    {
        $this->contexto()->usarTaller($this->ajeno);

        $this->assertSame(0, EscalaPrecio::query()->count());
        $this->assertNull(app(PrecioDeServicio::class)->deCatalogo($this->servicio->setRelation('escalas', EscalaPrecio::query()->get()), 10));
    }
}
