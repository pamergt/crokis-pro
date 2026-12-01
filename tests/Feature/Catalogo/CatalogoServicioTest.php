<?php

namespace Tests\Feature\Catalogo;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\CatalogoServicio;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use App\Services\Auditoria\Bitacora;
use App\Services\Catalogo\EscalasDeServicio;
use App\Services\Catalogo\GestorDeCategorias;
use App\Services\Catalogo\PrecioDeServicio;
use App\Services\Catalogo\VistaPreviaDeCotizacion;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Catálogo → editor de un servicio: cargar, crear, editar, validar, vista
 * previa de la cotización, estado, eliminar y modo de solo lectura.
 */
class CatalogoServicioTest extends TestCase
{
    use PreparaCatalogo;

    private Taller $taller;

    private Taller $ajeno;

    private Categoria $serigrafia;

    private Categoria $categoriaAjena;

    private Servicio $playera;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearListasGlobales();

        $this->taller = $this->crearTaller();
        $this->ajeno = $this->crearTaller();

        $this->serigrafia = $this->crearCategoria($this->taller, 'Serigrafía');
        $this->playera = $this->crearServicio($this->serigrafia, 'Playera serigrafía 1 color', [
            'tipo_producto' => 'playera',
            'sustrato' => 'Playera algodón 100%, cuello redondo',
            'dias_produccion' => 3,
            'cantidad_minima' => 12,
            'colores' => ['Blanco', 'Negro'],
            'tallas' => ['S', 'M', 'L', 'XL'],
            'valores_caracteristicas' => ['tintas' => '1 tinta', 'ubicacion' => 'Pecho completo'],
        ], [[1, 49, 4_500], [50, 99, 3_800], [100, 249, 3_200], [250, null, 2_800]]);
        $this->categoriaAjena = $this->crearCategoria($this->ajeno, 'Serigrafía ajena');
    }

    // --- Cargar -------------------------------------------------------------

    public function test_abre_un_servicio_existente_con_todo_lo_que_tiene_guardado(): void
    {
        $this->editor($this->playera)
            ->assertSet('nombre', 'Playera serigrafía 1 color')
            ->assertSet('categoria', 'c:'.$this->serigrafia->uuid)
            ->assertSet('tipo', 'playera')
            ->assertSet('dias', '3')
            ->assertSet('minimo', '12')
            ->assertSet('estado', 'activo')
            ->assertSet('valores', ['tintas' => '1 tinta', 'ubicacion' => 'Pecho completo'])
            ->assertSet('colores', ['Blanco', 'Negro'])
            ->assertSet('tallas', ['S', 'M', 'L', 'XL'])
            ->assertSet('escalas.0', ['desde' => '1', 'hasta' => '49', 'precio' => 4_500])
            ->assertSet('escalas.3', ['desde' => '250', 'hasta' => '', 'precio' => 2_800])
            ->assertSee('Colores de tinta')
            ->assertSee('Ubicación del arte')
            ->assertSee('Los cambios aplican a las cotizaciones nuevas.');
    }

    public function test_el_editor_de_un_servicio_nuevo_arranca_con_dos_escalas_vacias(): void
    {
        $this->editor()
            ->assertSet('servicioUuid', null)
            ->assertSet('categoria', 'c:'.$this->serigrafia->uuid)
            ->assertSet('escalas', [['desde' => '1', 'hasta' => '49', 'precio' => 0], ['desde' => '50', 'hasta' => '', 'precio' => 0]])
            ->assertSee('Definí una vez el precio por cantidad');
    }

    public function test_el_uuid_del_servicio_no_se_puede_cambiar_desde_el_navegador(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->editor($this->playera)->set('servicioUuid', '00000000-0000-7000-8000-000000000000');
    }

    // --- Crear ---------------------------------------------------------------

    public function test_una_escala_no_puede_pasar_del_precio_maximo(): void
    {
        $gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);

        $this->editor(usuario: $gerente)
            ->set('nombre', 'Sudadero con capucha')
            ->set('tipo', 'sudadero')
            ->set('dias', '4')
            ->set('minimo', '10')
            ->set('escalas', [['desde' => '1', 'hasta' => '', 'precio' => PHP_INT_MAX]])
            ->call('guardar')
            ->assertHasErrors('escalas.0.precio');

        $this->assertSame(0, Servicio::query()->where('nombre', 'Sudadero con capucha')->count());
    }

    public function test_crea_un_servicio_con_sus_escalas_y_deja_bitacora(): void
    {
        $gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);

        $this->editor(usuario: $gerente)
            ->set('nombre', '  Sudadero con capucha  ')
            ->set('tipo', 'sudadero')
            ->set('sustrato', 'Algodón-poliéster')
            ->set('valores', ['tintas' => '2 tintas', 'ubicacion' => 'Pecho', 'hilos' => 'no es de la categoría', 'medida' => ''])
            ->set('dias', '4')
            ->set('minimo', '10')
            ->set('colores', ['Negro', 'Rojo'])
            ->set('tallas', ['M', 'L'])
            ->set('requiereMockup', false)
            ->set('cobrarTintaAdicional', true)
            ->set('respetarMinimo', true)
            ->set('estado', 'pausado')
            ->set('escalas', [
                ['desde' => '50', 'hasta' => '', 'precio' => 9_000],
                ['desde' => '1', 'hasta' => '49', 'precio' => 11_000],
            ])
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.catalogo'));

        $servicio = Servicio::query()->where('nombre', 'Sudadero con capucha')->with('escalas')->sole();

        $this->assertSame($this->serigrafia->id, $servicio->categoria_id);
        $this->assertSame('sudadero', $servicio->tipo_producto);
        $this->assertSame('Algodón-poliéster', $servicio->sustrato);
        $this->assertSame(4, $servicio->dias_produccion);
        $this->assertSame(10, $servicio->cantidad_minima);
        $this->assertFalse($servicio->activo);
        $this->assertSame(['Negro', 'Rojo'], $servicio->colores);
        $this->assertSame(['M', 'L'], $servicio->tallas);
        $this->assertSame(['tintas' => '2 tintas', 'ubicacion' => 'Pecho'], $servicio->valores_caracteristicas, 'solo las características de la categoría, y sin vacías');
        $this->assertFalse($servicio->requiere_mockup);
        $this->assertTrue($servicio->cobrar_tinta_adicional);
        $this->assertTrue($servicio->respetar_minimo);
        $this->assertSame($this->taller->id, $servicio->taller_id);
        $this->assertTrue(Str::isUuid($servicio->uuid));
        $this->assertSame([[1, 49, 11_000], [50, null, 9_000]], $servicio->escalas->map(fn (EscalaPrecio $e): array => [$e->desde, $e->hasta, $e->precio_centavos])->all());

        $registro = RegistroAuditoria::query()->where('evento', 'catalogo.servicio_creado')->sole();
        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($gerente->id, $registro->usuario_id);
        $this->assertSame($this->taller->id, $registro->taller_id);
        $this->assertSame($servicio->id, $registro->sujeto_id);

        $this->assertSame('Creaste el servicio «Sudadero con capucha».', session('catalogo.aviso'));
    }

    public function test_elegir_una_tecnica_sin_categoria_la_crea_con_sus_caracteristicas_al_guardar(): void
    {
        $this->assertNull(Categoria::query()->where('nombre', 'Bordado')->first());

        $this->editor()
            ->assertSet('categoria', 'c:'.$this->serigrafia->uuid)
            ->assertSee('Bordado')
            ->set('categoria', 't:bordado')
            ->assertSee('Colores de hilo')
            ->assertSee('Puntadas del diseño')
            ->set('nombre', 'Gorra bordada')
            ->set('tipo', 'gorra')
            ->set('dias', '5')
            ->set('minimo', '12')
            ->set('valores', ['hilos' => 'Hasta 6 hilos', 'puntadas' => '6,500'])
            ->set('escalas', [['desde' => '1', 'hasta' => '', 'precio' => 6_500]])
            ->call('guardar')
            ->assertHasNoErrors();

        $categoria = Categoria::query()->where('nombre', 'Bordado')->with('caracteristicas')->sole();
        $this->assertSame(['hilos', 'posicion', 'puntadas'], $categoria->caracteristicas->pluck('clave')->all());
        $this->assertSame(Servicio::query()->where('nombre', 'Gorra bordada')->value('categoria_id'), $categoria->id);
        $this->assertSame(['hilos' => 'Hasta 6 hilos', 'puntadas' => '6,500'], Servicio::query()->where('nombre', 'Gorra bordada')->value('valores_caracteristicas'));
        $this->assertTrue(RegistroAuditoria::query()->where('evento', 'catalogo.categoria_creada')->exists());
    }

    public function test_una_categoria_que_no_existe_o_es_de_otro_taller_no_se_puede_elegir(): void
    {
        $componente = $this->editor()
            ->set('nombre', 'Algo')
            ->set('dias', '1')
            ->set('minimo', '1')
            ->set('escalas', [['desde' => '1', 'hasta' => '', 'precio' => 100]]);

        foreach (['c:123', 't:no-existe', 'c:'.$this->categoriaAjena->uuid, 'cualquier cosa'] as $seleccion) {
            $componente->set('categoria', $seleccion)->assertSet('categoria', 'c:'.$this->serigrafia->uuid);
        }
    }

    public function test_el_servicio_de_catalogo_rechaza_una_seleccion_de_categoria_que_no_es_del_taller(): void
    {
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        foreach (['c:123', 't:no-existe', 'c:'.$this->categoriaAjena->uuid, 'cualquier cosa'] as $seleccion) {
            try {
                app(GestorDeCategorias::class)->resolver($seleccion);
                $this->fail("«{$seleccion}» no debería resolverse.");
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('categoria', $error->errors());
            }
        }

        $this->assertSame(1, Categoria::query()->count());
    }

    // --- Validación ------------------------------------------------------------

    public function test_pide_lo_indispensable_y_no_guarda_nada(): void
    {
        $this->editor()
            ->set('nombre', ' ')
            ->set('dias', '')
            ->set('minimo', '0')
            ->set('escalas', [])
            ->call('guardar')
            ->assertHasErrors(['nombre' => 'required', 'dias' => 'required', 'minimo' => 'min', 'escalas' => 'required'])
            ->assertSee('Poné el nombre del servicio.')
            ->assertSee('Agregá al menos una escala de precio.');

        $this->assertSame(1, Servicio::query()->count());
    }

    public function test_el_nombre_necesita_al_menos_dos_letras_y_el_tipo_tiene_que_ser_de_la_lista(): void
    {
        $this->editor()->set('nombre', 'A')->call('guardar')->assertHasErrors(['nombre' => 'min']);

        $this->editor($this->playera)->set('tipo', 'cohete')->assertSet('tipo', 'playera');
    }

    public function test_cada_escala_necesita_desde_valido_y_precio(): void
    {
        $this->editor($this->playera)
            ->set('escalas', [['desde' => '0', 'hasta' => '', 'precio' => 0], ['desde' => 'abc', 'hasta' => 'x', 'precio' => 100]])
            ->call('guardar')
            ->assertHasErrors(['escalas.0.desde' => 'min', 'escalas.0.precio' => 'min', 'escalas.1.desde' => 'integer', 'escalas.1.hasta' => 'integer']);
    }

    public function test_el_hasta_no_puede_ser_menor_que_el_desde(): void
    {
        $this->editor($this->playera)
            ->set('escalas', [['desde' => '50', 'hasta' => '10', 'precio' => 100]])
            ->call('guardar')
            ->assertHasErrors('escalas.0.hasta')
            ->assertSee('El «hasta» no puede ser menor que el «desde».');
    }

    public function test_las_escalas_no_se_pueden_cruzar(): void
    {
        $componente = $this->editor($this->playera)
            ->set('escalas', [
                ['desde' => '1', 'hasta' => '50', 'precio' => 4_500],
                ['desde' => '40', 'hasta' => '99', 'precio' => 3_800],
            ])
            ->call('guardar')
            ->assertHasErrors('escalas.1.desde')
            ->assertSee('Esta escala se cruza con otra.');

        // Una escala sin tope seguida de otra también se cruza.
        $componente
            ->set('escalas', [
                ['desde' => '1', 'hasta' => '', 'precio' => 4_500],
                ['desde' => '50', 'hasta' => '', 'precio' => 3_800],
            ])
            ->call('guardar')
            ->assertHasErrors('escalas.1.desde');

        $this->assertSame(4, EscalaPrecio::query()->where('servicio_id', $this->playera->id)->count(), 'nada se guardó');
    }

    public function test_dejar_huecos_entre_escalas_si_se_permite(): void
    {
        $this->editor($this->playera)
            ->set('escalas', [['desde' => '1', 'hasta' => '10', 'precio' => 4_500], ['desde' => '50', 'hasta' => '', 'precio' => 3_800]])
            ->call('guardar')
            ->assertHasNoErrors();
    }

    public function test_las_tallas_tienen_que_ser_del_tipo_de_producto(): void
    {
        $this->editor($this->playera)->set('tallas', ['S', '28'])->call('guardar')->assertHasErrors('tallas.1');
    }

    // --- Formulario ------------------------------------------------------------

    public function test_cambiar_el_tipo_descarta_las_tallas_que_ya_no_existen(): void
    {
        $this->editor($this->playera)
            ->assertSee('Tallas disponibles')
            ->set('tipo', 'gorra')
            ->assertSet('tallas', [])
            ->assertSee('Tallas de gorra')
            ->set('tallas', ['S/M', 'L/XL'])
            ->set('tipo', 'overol')
            ->assertSet('tallas', [])
            ->assertSee('Tallas de overol')
            ->set('tipo', 'taza')
            ->assertSee('Este tipo de producto no lleva tallas.');

        $this->editor($this->playera)->set('tipo', 'polo')->assertSet('tallas', ['S', 'M', 'L', 'XL']);
    }

    public function test_agregar_escala_propone_desde_despues_de_la_ultima(): void
    {
        $this->editor($this->playera)
            ->call('agregarEscala')
            ->assertSet('escalas.4', ['desde' => '251', 'hasta' => '', 'precio' => 0])
            ->set('escalas.4.hasta', '300')
            ->call('agregarEscala')
            ->assertSet('escalas.5.desde', '301');

        $this->editor()->set('escalas', [])->call('agregarEscala')->assertSet('escalas.0.desde', '1');
    }

    public function test_quitar_una_escala_reordena_las_que_quedan(): void
    {
        $this->editor($this->playera)
            ->call('quitarEscala', 1)
            ->assertCount('escalas', 3)
            ->assertSet('escalas.1.desde', '100');
    }

    // --- Vista previa ----------------------------------------------------------

    public function test_la_vista_previa_muestra_la_escala_el_precio_y_el_total(): void
    {
        $this->editor($this->playera)
            ->set('cantidadPrueba', '100')
            ->assertSee('100–249 pzas')
            ->assertSee('Q 32.00')
            ->assertSee('3 días hábiles')
            ->assertSee('Total 100 piezas')
            ->assertSee('Q 3,200.00')
            ->set('cantidadPrueba', '250')
            ->assertSee('250+ pzas')
            ->assertSee('Q 28.00')
            ->set('cantidadPrueba', '1')
            ->assertSee('Total 1 pieza')
            ->assertSee('Q 45.00');
    }

    public function test_la_vista_previa_avisa_si_la_cantidad_no_cae_en_ninguna_escala(): void
    {
        $this->editor($this->playera)
            ->set('escalas', [['desde' => '1', 'hasta' => '10', 'precio' => 4_500]])
            ->set('cantidadPrueba', '100')
            ->assertSee('Ninguna')
            ->assertSee('Esa cantidad no cae en ninguna escala. Agregá una escala que la cubra o dejá la última sin tope.');
    }

    public function test_la_vista_previa_avisa_del_minimo_y_dice_si_bloquea(): void
    {
        $this->editor($this->playera)
            ->set('cantidadPrueba', '6')
            ->assertSee('La cantidad mínima de este servicio es 12 piezas.')
            ->assertDontSee('No se puede cotizar menos.')
            ->set('respetarMinimo', true)
            ->assertSee('La cantidad mínima de este servicio es 12 piezas. No se puede cotizar menos.')
            ->set('cantidadPrueba', '12')
            ->assertDontSee('La cantidad mínima de este servicio es');
    }

    public function test_el_precio_de_la_vista_previa_es_el_del_contrato_de_precios(): void
    {
        $vista = app(VistaPreviaDeCotizacion::class);
        $precios = app(PrecioDeServicio::class);
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));
        $servicio = Servicio::query()->with('escalas')->findOrFail($this->playera->id);

        foreach ([1, 49, 50, 99, 100, 249, 250, 9_999] as $cantidad) {
            $esperado = EscalasDeServicio::quetzales($precios->deCatalogo($servicio, $cantidad));
            $filas = $servicio->escalas->map(fn (EscalaPrecio $e): array => ['desde' => $e->desde, 'hasta' => $e->hasta, 'precio' => $e->precio_centavos])->all();

            $this->assertSame($esperado, $vista->para($filas, $cantidad, 12, 3, false)['precio'], "cantidad {$cantidad}");
        }
    }

    // --- Editar ----------------------------------------------------------------

    public function test_editar_reemplaza_las_escalas_y_los_pedidos_ya_cotizados_conservan_su_precio(): void
    {
        $pedido = $this->pedidoCon($this->playera, 20, 4_500);

        $dueno = $this->duenoDe($this->taller);

        $this->editor($this->playera, $dueno)
            ->set('nombre', 'Playera serigrafía 1 tinta')
            ->set('escalas', [['desde' => '1', 'hasta' => '', 'precio' => 5_000]])
            ->set('estado', 'pausado')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.catalogo'));

        $servicio = $this->playera->refresh();
        $this->assertSame('Playera serigrafía 1 tinta', $servicio->nombre);
        $this->assertFalse($servicio->activo);
        $this->assertSame([[1, null, 5_000]], $servicio->escalas->map(fn (EscalaPrecio $e): array => [$e->desde, $e->hasta, $e->precio_centavos])->all());
        $this->assertSame(4_500, $pedido->items()->sole()->precio_unitario_centavos);

        $registro = RegistroAuditoria::query()->where('evento', 'catalogo.servicio_actualizado')->sole();
        $this->assertSame($dueno->id, $registro->usuario_id);
        $this->assertSame('Cambió: nombre, estado, escalas de precio', $registro->detalle);
        $this->assertSame(['antes' => 'Playera serigrafía 1 color', 'despues' => 'Playera serigrafía 1 tinta'], $registro->datos['nombre']);
        $this->assertSame(['antes' => 'activo', 'despues' => 'pausado'], $registro->datos['activo']);
        $this->assertSame('Guardaste los cambios de «Playera serigrafía 1 tinta».', session('catalogo.aviso'));
    }

    public function test_guardar_sin_cambios_no_deja_bitacora(): void
    {
        $this->editor($this->playera)->call('guardar')->assertHasNoErrors();

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'catalogo.servicio_actualizado')->count());
    }

    public function test_cambiar_de_categoria_conserva_solo_las_caracteristicas_de_la_nueva(): void
    {
        $bordado = $this->crearCategoria($this->taller, 'Bordado', 'bordado');

        $this->editor($this->playera)
            ->set('categoria', 'c:'.$bordado->uuid)
            ->assertSee('Colores de hilo')
            ->set('valores.hilos', 'Hasta 4 hilos')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame(['hilos' => 'Hasta 4 hilos'], $this->playera->refresh()->valores_caracteristicas);
        $this->assertSame($bordado->id, $this->playera->categoria_id);
    }

    // --- Eliminar ----------------------------------------------------------------

    public function test_elimina_un_servicio_sin_pedidos_con_borrado_logico(): void
    {
        $this->editor($this->playera)->call('eliminar')->assertRedirect(route('taller.catalogo'));

        $this->assertSoftDeleted('catalogo.servicios', ['id' => $this->playera->id]);
        $this->assertTrue(RegistroAuditoria::query()->where('evento', 'catalogo.servicio_eliminado')->exists());
        $this->assertSame('Eliminaste el servicio «Playera serigrafía 1 color».', session('catalogo.aviso'));
    }

    public function test_no_elimina_un_servicio_que_tiene_pedidos(): void
    {
        $this->pedidoCon($this->playera, 20, 4_500);

        $this->editor($this->playera)
            ->call('eliminar')
            ->assertHasErrors('servicio')
            ->assertSee('Este servicio tiene pedidos, así que no se puede eliminar.')
            ->assertNoRedirect();

        $this->assertNotSoftDeleted('catalogo.servicios', ['id' => $this->playera->id]);
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'catalogo.servicio_eliminado')->count());
    }

    // --- Permisos ----------------------------------------------------------------

    public function test_quien_solo_ve_el_catalogo_no_puede_guardar_ni_eliminar_ni_cambiar_nada(): void
    {
        $ventas = $this->crearMiembro($this->taller, ClaveRol::Ventas);

        $this->editor($this->playera, $ventas)
            ->assertSee('Podés ver este servicio y probar cantidades')
            ->assertDontSee('Guardar cambios')
            ->assertDontSee('Eliminar servicio')
            ->set('cantidadPrueba', '60')
            ->assertSee('Q 38.00');

        // Cada intento es una petición nueva: una acción rechazada deja el componente sin respuesta.
        $intentos = [
            fn (Testable $c) => $c->set('nombre', 'Cambiado')->call('guardar'),
            fn (Testable $c) => $c->call('eliminar'),
            fn (Testable $c) => $c->call('agregarEscala'),
            fn (Testable $c) => $c->call('quitarEscala', 0),
            fn (Testable $c) => $c->call('configurarCaracteristicas'),
            fn (Testable $c) => $c->call('alternarCaracteristica', 'acabado'),
            fn (Testable $c) => $c->set('tipo', 'gorra'),
            fn (Testable $c) => $c->set('categoria', 'nueva'),
        ];

        foreach ($intentos as $intento) {
            $intento($this->editor($this->playera, $ventas))->assertForbidden();
        }

        $this->assertSame('Playera serigrafía 1 color', $this->playera->refresh()->nombre);
        $this->assertNotSoftDeleted('catalogo.servicios', ['id' => $this->playera->id]);
    }

    public function test_el_operario_no_monta_el_editor(): void
    {
        $this->trabajarEn($this->taller, $this->crearMiembro($this->taller, ClaveRol::Operario));

        Livewire::test(CatalogoServicio::class, ['servicio' => $this->playera])->assertForbidden();
    }

    public function test_solo_gestionar_crea_servicios_nuevos(): void
    {
        $this->trabajarEn($this->taller, $this->crearMiembro($this->taller, ClaveRol::Ventas));

        Livewire::test(CatalogoServicio::class)->assertForbidden();
    }

    // --- Helpers -----------------------------------------------------------------

    private function editor(?Servicio $servicio = null, ?Usuario $usuario = null): Testable
    {
        $this->trabajarEn($this->taller, $usuario ?? $this->duenoDe($this->taller));

        return Livewire::test(CatalogoServicio::class, $servicio === null ? [] : ['servicio' => $servicio]);
    }

    private function pedidoCon(Servicio $servicio, int $piezas, int $precio): Pedido
    {
        $cliente = Cliente::query()->create(['taller_id' => $this->taller->id, 'nombre' => 'Colegio Belén', 'telefono' => '5550 1001']);

        $pedido = new Pedido(['taller_id' => $this->taller->id, 'numero' => 1, 'cliente_id' => $cliente->id, 'fecha_entrega' => '2026-09-09']);
        $pedido->forceFill(['estado' => EstadoPedido::EnProduccion])->save();

        PedidoItem::query()->create([
            'taller_id' => $this->taller->id,
            'pedido_id' => $pedido->id,
            'servicio_id' => $servicio->id,
            'descripcion' => $servicio->nombre,
            'cantidad' => $piezas,
            'precio_unitario_centavos' => $precio,
        ]);

        return $pedido;
    }
}
