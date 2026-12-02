<?php

namespace Tests\Feature\Pedidos;

use App\Enums\EstadoPedido;
use App\Livewire\Taller\Pedidos\Crear;
use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Comunicacion\Notificacion;
use App\Models\Ventas\ArchivoArte;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PrecioCliente;
use App\Services\Produccion\FechaSugeridaDeEntrega;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PedidoCrearTest extends TestCase
{
    use PruebaDePedidos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedidos();
        Storage::fake('local');

        // La categoría pide dos datos al crear cada pedido.
        $categoria = Categoria::query()->findOrFail($this->servicio->categoria_id);
        foreach ([['tintas', 'Colores de tinta', 'Blanco y azul petróleo'], ['ubicacion', 'Ubicación del arte', 'Pecho izquierdo']] as $orden => [$clave, $etiqueta, $ejemplo]) {
            $caracteristica = Caracteristica::query()->create(['clave' => $clave, 'etiqueta' => $etiqueta, 'ejemplo' => $ejemplo, 'orden' => $orden]);
            $categoria->caracteristicas()->attach($caracteristica->getKey(), ['taller_id' => $this->taller->getKey(), 'orden' => $orden]);
        }
    }

    // --- Acceso y valores de partida ------------------------------------------------

    public function test_solo_quienes_gestionan_pedidos_abren_crear(): void
    {
        foreach ([$this->dueno, $this->gerente, $this->ventas] as $persona) {
            $this->como($persona);
            Livewire::test(Crear::class)->assertOk();
        }

        $this->como($this->operario);
        Livewire::test(Crear::class)->assertForbidden();
    }

    public function test_la_fecha_sugerida_sigue_la_carga_del_taller_hasta_que_se_elige_una(): void
    {
        // La estimación real vive en FechaSugeridaDeEntrega (con sus propias pruebas): acá se comprueba cómo la usa la pantalla.
        $this->app->bind(FechaSugeridaDeEntrega::class, fn () => new class
        {
            public function para(Servicio $servicio, int $cantidad): CarbonImmutable
            {
                return CarbonImmutable::parse('2027-03-01')->addDays($cantidad);
            }
        });

        $this->como($this->ventas);

        Livewire::test(Crear::class)
            ->set('cantidad', '10')->assertSet('fechaEntrega', '2027-03-11')
            ->set('cantidad', '20')->assertSet('fechaEntrega', '2027-03-21')
            // Una fecha elegida a mano ya no se mueve.
            ->set('fechaEntrega', '2027-04-15')
            ->set('cantidad', '30')->assertSet('fechaEntrega', '2027-04-15');
    }

    public function test_si_la_estimacion_falla_la_fecha_cae_a_los_dias_de_produccion_del_servicio(): void
    {
        $this->app->bind(FechaSugeridaDeEntrega::class, fn () => new class
        {
            public function para(): never
            {
                throw new \RuntimeException('sin datos');
            }
        });

        $this->como($this->ventas);
        $esperada = CarbonImmutable::now($this->taller->zona_horaria ?? config('app.timezone'))->startOfDay()->addWeekdays(5)->toDateString();

        Livewire::test(Crear::class)->set('cantidad', '10')->assertSet('fechaEntrega', $esperada);
    }

    public function test_parte_de_la_primera_categoria_y_servicio_y_sugiere_la_fecha_con_los_dias_de_produccion(): void
    {
        $this->como($this->ventas);
        $prueba = Livewire::test(Crear::class);

        $esperada = CarbonImmutable::now($this->taller->zona_horaria ?? config('app.timezone'))->startOfDay()->addWeekdays(5)->toDateString();

        $prueba->assertSet('servicioUuid', $this->servicio->uuid)
            ->assertSet('categoriaUuid', Categoria::query()->value('uuid'))
            ->assertSet('fechaEntrega', $esperada)
            ->assertSet('formaEntrega', 'taller')
            ->assertSet('clienteUuid', '')
            ->assertSee('Elegí un cliente')
            ->assertSee('Colores de tinta')
            ->assertSee('Ubicación del arte')
            ->assertSee('Estos son los campos que pide Serigrafía')
            ->assertSee('Sin máquina asignada')
            ->assertSee('Forma de entrega')
            ->assertSee('Lo retiran en el taller')
            ->assertSee('Sale a domicilio')
            ->assertSee('Total estimado');
    }

    public function test_solo_se_ofrece_lo_del_taller_y_lo_activo(): void
    {
        $ajeno = $this->crearTaller()->refresh();
        $this->clienteYServicio($ajeno, 'Cliente Ajeno');
        $pausada = Categoria::query()->create(['taller_id' => $this->taller->getKey(), 'nombre' => 'Solo pausados']);
        Servicio::query()->create(['taller_id' => $this->taller->getKey(), 'categoria_id' => $pausada->getKey(), 'nombre' => 'Servicio pausado', 'activo' => false]);
        Servicio::query()->create(['taller_id' => $this->taller->getKey(), 'categoria_id' => $this->servicio->categoria_id, 'nombre' => 'Playera pausada', 'activo' => false]);

        $this->como($this->ventas);
        Livewire::test(Crear::class)
            ->assertSee('Colegio Belén')
            ->assertDontSee('Cliente Ajeno')
            ->assertSee('Playera 1 color')
            ->assertDontSee('Playera pausada')
            ->assertDontSee('Solo pausados')
            ->assertDontSee('Servicio pausado');
    }

    // --- Precio ------------------------------------------------------------------------

    public function test_el_precio_de_catalogo_sigue_a_la_cantidad_y_el_total_es_cantidad_por_precio(): void
    {
        $this->como($this->ventas);
        $prueba = Livewire::test(Crear::class)->assertSee('Q —');

        $prueba->set('cantidad', '50');
        $this->assertSame([3800, 190_000], [$prueba->instance()->precioCatalogo, $prueba->instance()->total]);
        $prueba->assertSee('Q 38.00')->assertSee('Q 1,900.00');

        $prueba->set('cantidad', '120');
        $this->assertSame([3200, 384_000], [$prueba->instance()->precioCatalogo, $prueba->instance()->total]);
        $prueba->assertSee('Q 3,840.00');
    }

    public function test_ajustar_el_precio_para_el_cliente_cambia_el_total_y_dice_cuanto_se_aparta_del_catalogo(): void
    {
        $this->como($this->ventas);
        $prueba = Livewire::test(Crear::class)->set('cantidad', '120')->call('alternarAjuste');

        $this->assertSame(3200, $prueba->get('precioEspecialCentavos'), 'parte del precio de catálogo');
        $prueba->assertSee('Igual que el precio de catálogo');

        $prueba->set('precioEspecialCentavos', 2900)->assertSee('Descuento de 9% sobre catálogo');
        $this->assertSame(348_000, $prueba->instance()->total);

        $prueba->set('precioEspecialCentavos', 3500)->assertSee('Aumento de 9% sobre catálogo');

        $prueba->call('alternarAjuste')->assertSet('ajustarPrecio', false)->assertSet('precioEspecialCentavos', 0);
        $this->assertSame(384_000, $prueba->instance()->total, 'volver al catálogo deshace el ajuste');
    }

    public function test_si_el_cliente_ya_tiene_precio_acordado_el_pedido_parte_de_ese(): void
    {
        PrecioCliente::query()->create(['taller_id' => $this->taller->getKey(), 'cliente_id' => $this->cliente->getKey(), 'servicio_id' => $this->servicio->getKey(), 'precio_centavos' => 2500]);

        $this->como($this->ventas);
        $prueba = Livewire::test(Crear::class)->set('cantidad', '120')->set('clienteUuid', $this->cliente->uuid);

        $prueba->assertSet('ajustarPrecio', true)->assertSet('precioEspecialCentavos', 2500)->assertSee('Descuento de 22% sobre catálogo');
        $this->assertSame(300_000, $prueba->instance()->total);

        $this->completar($prueba)->call('alternarTalla', 1)->set('tallas.1', '120')->call('crear')->assertHasNoErrors();
        $item = Pedido::query()->latest('id')->firstOrFail()->items()->sole();

        $this->assertSame([3200, 2500, 300_000], [$item->precio_unitario_centavos, $item->precio_especial_centavos, Pedido::query()->latest('id')->value('total_centavos')]);
    }

    // --- Crear -----------------------------------------------------------------------

    public function test_crea_el_pedido_con_lo_que_se_ve_en_pantalla_y_lleva_al_detalle(): void
    {
        $this->como($this->ventas);
        $prueba = $this->completar(Livewire::test(Crear::class))
            ->set('formaEntrega', 'domicilio')
            ->set('anticipo', '50%')
            ->set('caracteristicas.tintas', 'Azul petróleo')
            ->call('alternarTalla', 1)->call('alternarTalla', 2)
            ->set('tallas.1', '70')->set('tallas.2', '50');

        $prueba->call('crear')->assertHasNoErrors();

        $pedido = Pedido::query()->with(['items', 'historial'])->sole();
        $prueba->assertRedirect(route('taller.pedidos.detalle', $pedido));

        $this->assertSame([1001, EstadoPedido::Recibido, 'domicilio', 384_000, '50%', $this->ventas->id], [$pedido->numero, $pedido->estado, $pedido->forma_entrega, $pedido->total_centavos, $pedido->anticipo_acordado, $pedido->creado_por_id]);
        $this->assertSame($this->cliente->id, $pedido->cliente_id);

        $item = $pedido->items->sole();
        $this->assertSame(['Camisas cuello redondo', 'Serigrafía', 120, 3200, null], [$item->descripcion, $item->tecnica_detalle, $item->cantidad, $item->precio_unitario_centavos, $item->precio_especial_centavos]);
        $this->assertEquals(['tintas' => 'Azul petróleo'], $item->especificacion);
        $this->assertEquals(['S' => 70, 'M' => 50], $item->tallas);
        $this->assertSame($this->servicio->id, $item->servicio_id);
        $this->assertSame(['Pedido recibido'], $pedido->historial->pluck('etiqueta')->all());

        $this->get(route('taller.pedidos.detalle', $pedido))->assertSee('Creamos el pedido PD-1001.');
    }

    public function test_guarda_un_borrador_sin_exigir_que_las_tallas_cuadren(): void
    {
        $this->como($this->ventas);
        $prueba = $this->completar(Livewire::test(Crear::class))->call('alternarTalla', 1)->set('tallas.1', '5');

        $prueba->call('guardarBorrador')->assertHasNoErrors();

        $pedido = Pedido::query()->sole();
        $this->assertSame(EstadoPedido::Borrador, $pedido->estado);
        $this->assertSame('Borrador guardado', $pedido->historial()->sole()->etiqueta);
        $this->assertSame(0, Notificacion::query()->where('tipo', 'pedido.nuevo')->count(), 'un borrador no avisa a nadie');
        $prueba->assertRedirect(route('taller.pedidos.detalle', $pedido));
    }

    public function test_un_pedido_nuevo_avisa_a_quien_mueve_el_flujo_y_no_a_quien_lo_creo(): void
    {
        $this->como($this->ventas);
        $this->completar(Livewire::test(Crear::class))->call('alternarTalla', 1)->set('tallas.1', '120')->call('crear')->assertHasNoErrors();

        $avisados = Notificacion::query()->where('tipo', 'pedido.nuevo')->pluck('usuario_id')->all();
        $this->assertEqualsCanonicalizing([$this->dueno->id, $this->gerente->id], $avisados);
        $this->assertStringContainsString('registró el pedido PD-1001 de Colegio Belén', Notificacion::query()->first()->titulo);
    }

    public function test_valida_lo_obligatorio_y_dice_que_falta(): void
    {
        $this->como($this->ventas);

        Livewire::test(Crear::class)
            ->call('crear')
            ->assertHasErrors(['clienteUuid', 'descripcion', 'cantidad'])
            ->assertSee('Elegí un cliente.')
            ->assertSee('Poné cuántas piezas lleva el pedido.')
            ->assertSee('Escribí cómo le vas a decir al cliente');

        $this->assertSame(0, Pedido::query()->count());
    }

    public function test_valida_cantidad_fecha_forma_de_entrega_y_anticipo(): void
    {
        $this->como($this->ventas);
        $prueba = $this->completar(Livewire::test(Crear::class));

        $prueba->set('cantidad', '0')->call('guardarBorrador')->assertHasErrors('cantidad');
        $prueba->set('cantidad', 'diez')->call('guardarBorrador')->assertHasErrors('cantidad');
        $prueba->set('cantidad', '120')->set('fechaEntrega', CarbonImmutable::now()->subDays(2)->toDateString())->call('guardarBorrador')->assertHasErrors('fechaEntrega')->assertSee('anterior a hoy');
        $prueba->set('fechaEntrega', 'mañana')->call('guardarBorrador')->assertHasErrors('fechaEntrega');
        $prueba->set('fechaEntrega', CarbonImmutable::now()->addDays(9)->toDateString())->set('formaEntrega', 'dron')->call('guardarBorrador')->assertHasErrors('formaEntrega');
        $prueba->set('formaEntrega', 'taller')->set('anticipo', str_repeat('9', 41))->call('guardarBorrador')->assertHasErrors('anticipo');

        $this->assertSame(0, Pedido::query()->count());
    }

    public function test_las_tallas_tienen_que_sumar_la_cantidad_del_pedido(): void
    {
        $this->como($this->ventas);
        $prueba = $this->completar(Livewire::test(Crear::class));

        $prueba->call('crear')->assertHasErrors('tallas')->assertSee('Elegí las tallas del pedido');

        $prueba->call('alternarTalla', 1)->call('alternarTalla', 2)->set('tallas.1', '60')->set('tallas.2', '50')
            ->call('crear')->assertHasErrors('tallas')->assertSee('Las tallas suman 110 y el pedido es de 120 piezas');

        $prueba->set('tallas.2', '60')->call('crear')->assertHasNoErrors();
        $this->assertSame(1, Pedido::query()->count());
    }

    public function test_la_cantidad_minima_y_las_escalas_las_valida_el_servidor(): void
    {
        $this->servicio->forceFill(['respetar_minimo' => true, 'cantidad_minima' => 12])->save();

        $this->como($this->ventas);
        $prueba = $this->completar(Livewire::test(Crear::class))->call('alternarTalla', 1)->set('cantidad', '5')->set('tallas.1', '5');
        $prueba->call('crear')->assertHasErrors('cantidad')->assertSee('mínimo');

        EscalaPrecio::query()->where('desde', 1)->delete();
        $prueba->set('cantidad', '50')->set('tallas.1', '50')->call('crear')->assertHasErrors('cantidad')->assertSee('ninguna escala');
        $this->assertSame(0, Pedido::query()->count());
    }

    public function test_no_se_crea_un_pedido_con_el_cliente_o_el_servicio_de_otro_taller(): void
    {
        $ajeno = $this->crearTaller()->refresh();
        [$clienteAjeno, $servicioAjeno] = $this->clienteYServicio($ajeno, 'Cliente Ajeno');

        $this->como($this->ventas);
        $prueba = $this->completar(Livewire::test(Crear::class));

        $prueba->set('clienteUuid', $clienteAjeno->uuid)->call('guardarBorrador')->assertHasErrors('clienteUuid');
        $prueba->set('clienteUuid', $this->cliente->uuid)->set('servicioUuid', $servicioAjeno->uuid)->call('guardarBorrador')->assertHasErrors('servicioUuid');
        $prueba->set('servicioUuid', 'no-es-uuid')->call('guardarBorrador')->assertHasErrors('servicioUuid');

        $this->assertSame(0, Pedido::query()->count());
    }

    public function test_un_servicio_pausado_despues_de_abrir_la_pantalla_no_se_cotiza(): void
    {
        $this->como($this->ventas);
        $prueba = $this->completar(Livewire::test(Crear::class));

        $this->servicio->forceFill(['activo' => false])->save();

        $prueba->call('guardarBorrador')->assertHasErrors('servicioUuid');
        $this->assertSame(0, Pedido::query()->count());
    }

    // --- Cambiar de servicio -----------------------------------------------------------

    public function test_cambiar_de_categoria_elige_su_primer_servicio_y_empieza_de_cero(): void
    {
        $bordado = Categoria::query()->create(['taller_id' => $this->taller->getKey(), 'nombre' => 'Bordado', 'orden' => 5]);
        $gorra = Servicio::query()->create(['taller_id' => $this->taller->getKey(), 'categoria_id' => $bordado->getKey(), 'nombre' => 'Gorra bordada', 'tipo_producto' => 'gorra', 'dias_produccion' => 2, 'valores_caracteristicas' => ['tintas' => 'Hasta 4']])->refresh();
        EscalaPrecio::query()->create(['taller_id' => $this->taller->getKey(), 'servicio_id' => $gorra->getKey(), 'desde' => 1, 'hasta' => null, 'precio_centavos' => 5200, 'orden' => 0]);

        $this->como($this->ventas);
        $prueba = Livewire::test(Crear::class)
            ->assertDontSee('Gorra bordada')
            ->call('alternarTalla', 1)->set('tallas.1', '10')->set('caracteristicas.tintas', 'Rojo')->call('alternarAjuste');

        $prueba->set('categoriaUuid', $bordado->uuid)
            ->assertSet('servicioUuid', $gorra->uuid)
            ->assertSet('tallas', [])
            ->assertSet('ajustarPrecio', false)
            ->assertSet('precioEspecialCentavos', 0)
            ->assertSee('Gorra bordada')
            ->assertSee('Tallas de gorra')
            ->assertSee('Talla única')
            ->assertSee('Q 52.00');

        $this->assertSame(['Ajustable', 'Talla única', 'S/M', 'L/XL'], $prueba->instance()->tallasDisponibles);
        $this->assertSame(['tintas' => 'Hasta 4'], $prueba->get('caracteristicas'), 'parte de lo que el catálogo definió para el servicio');
    }

    public function test_elegir_la_fecha_la_protege_de_que_se_la_sugiera_otra_vez(): void
    {
        $manual = CarbonImmutable::now()->addDays(20)->toDateString();

        $this->como($this->ventas);
        $prueba = Livewire::test(Crear::class)->set('fechaEntrega', $manual);

        $prueba->call('alternarAjuste')->set('servicioUuid', $this->servicio->uuid)->assertSet('fechaEntrega', $manual);
    }

    // --- Arte ----------------------------------------------------------------------------

    public function test_guarda_el_arte_en_el_disco_privado_al_crear_el_pedido(): void
    {
        $this->como($this->ventas);
        $this->completar(Livewire::test(Crear::class))
            ->call('alternarTalla', 1)->set('tallas.1', '120')
            ->set('arte', [UploadedFile::fake()->create('logo-belen.pdf', 200, 'application/pdf')])
            ->assertSee('logo-belen.pdf · listo')
            ->call('crear')->assertHasNoErrors();

        $pedido = Pedido::query()->sole();
        $archivo = ArchivoArte::query()->sole();

        $this->assertSame(['logo-belen.pdf', $this->ventas->id], [$archivo->nombre, $archivo->subido_por_id]);
        $this->assertStringStartsWith("pedidos/{$pedido->uuid}/", $archivo->ruta);
        Storage::disk('local')->assertExists($archivo->ruta);
        Storage::disk('public')->assertMissing($archivo->ruta);
        $this->assertSame(1, $pedido->historial()->count(), 'subirlo al crear no agrega una línea aparte');
    }

    public function test_un_arte_de_tipo_no_permitido_impide_crear_el_pedido(): void
    {
        $this->como($this->ventas);
        $this->completar(Livewire::test(Crear::class))
            ->call('alternarTalla', 1)->set('tallas.1', '120')
            ->set('arte', [UploadedFile::fake()->create('programa.exe', 10)])
            ->call('crear')
            ->assertHasErrors('arte.0');

        $this->assertSame(0, Pedido::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_se_puede_quitar_un_archivo_elegido_antes_de_crear(): void
    {
        $this->como($this->ventas);
        $prueba = Livewire::test(Crear::class)->set('arte', [UploadedFile::fake()->create('uno.pdf', 10), UploadedFile::fake()->create('dos.pdf', 10)]);

        $this->assertCount(2, $prueba->get('arte'));
        $prueba->assertSee('2 archivos · listos')->call('quitarArte', 0);
        $this->assertCount(1, $prueba->get('arte'));
        $prueba->assertSee('dos.pdf · listo');
    }

    // --- Cliente nuevo y categoría nueva -----------------------------------------------

    public function test_cliente_nuevo_abre_la_ventana_crea_el_cliente_y_lo_deja_elegido(): void
    {
        $this->como($this->ventas);
        $prueba = Livewire::test(Crear::class)->assertSee('Cliente nuevo…');

        $prueba->set('clienteUuid', Crear::OPCION_NUEVA)
            ->assertSet('creandoCliente', true)
            ->assertSet('clienteUuid', '')
            ->assertSee('Nuevo cliente');

        $prueba->call('crearCliente')->assertHasErrors(['nombre', 'telefono'])->assertSet('creandoCliente', true);
        $this->assertSame(1, Cliente::query()->count());

        $prueba->set('nuevoCliente.nombre', 'Hotel Antigua Real')->set('nuevoCliente.telefono', '5550 9988')->set('nuevoCliente.tipo', 'empresa')
            ->call('crearCliente')->assertHasNoErrors()->assertSet('creandoCliente', false);

        $creado = Cliente::query()->where('nombre', 'Hotel Antigua Real')->sole();
        $prueba->assertSet('clienteUuid', $creado->uuid)->assertSee('Hotel Antigua Real');

        $this->completar($prueba)->set('clienteUuid', $creado->uuid)->call('alternarTalla', 1)->set('tallas.1', '120')->call('crear')->assertHasNoErrors();
        $this->assertSame($creado->id, Pedido::query()->sole()->cliente_id);
    }

    public function test_categoria_nueva_crea_la_categoria_y_su_primer_servicio_y_los_deja_elegidos(): void
    {
        $this->como($this->gerente);
        $prueba = Livewire::test(Crear::class)->assertSee('+ Crear categoría nueva…');

        $prueba->set('categoriaUuid', Crear::OPCION_NUEVA)
            ->assertSet('creandoCategoria', true)
            ->assertSet('categoriaUuid', Categoria::query()->value('uuid'), 'la lista queda donde estaba')
            ->assertSee('Una categoría necesita al menos un servicio');

        $prueba->call('crearCategoria')->assertHasErrors(['nuevaCategoria.categoria', 'nuevaCategoria.servicio', 'nuevoPrecioCentavos'])->assertSet('creandoCategoria', true);

        $prueba->set('nuevaCategoria.categoria', 'Impresión directa a prenda')->set('nuevaCategoria.servicio', 'Playera DTG full color')->set('nuevaCategoria.tipo', 'playera')->set('nuevoPrecioCentavos', 6500)
            ->call('crearCategoria')->assertHasNoErrors()->assertSet('creandoCategoria', false);

        $categoria = Categoria::query()->where('nombre', 'Impresión directa a prenda')->sole();
        $servicio = Servicio::query()->where('nombre', 'Playera DTG full color')->sole();

        $this->assertSame($categoria->id, $servicio->categoria_id);
        $this->assertSame([[1, null, 6500]], $servicio->escalas()->get()->map(fn ($e) => [$e->desde, $e->hasta, $e->precio_centavos])->all());
        $prueba->assertSet('categoriaUuid', $categoria->uuid)->assertSet('servicioUuid', $servicio->uuid)->assertSee('Q 65.00');
    }

    public function test_ventas_no_crea_categorias_porque_no_gestiona_el_catalogo(): void
    {
        $this->como($this->ventas);

        Livewire::test(Crear::class)->assertDontSee('Crear categoría nueva')->set('categoriaUuid', Crear::OPCION_NUEVA)->assertForbidden();
        Livewire::test(Crear::class)->call('crearCategoria')->assertForbidden();
        $this->assertSame(1, Categoria::query()->count());
    }

    /**
     * Llena lo mínimo para crear: cliente, descripción y cantidad.
     */
    private function completar(Testable $prueba): Testable
    {
        return $prueba->set('clienteUuid', $this->cliente->uuid)->set('descripcion', 'Camisas cuello redondo')->set('cantidad', '120');
    }
}
