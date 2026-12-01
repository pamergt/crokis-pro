<?php

namespace Tests\Feature\Clientes;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\Clientes\NuevoPedido;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PrecioCliente;
use App\Services\Clientes\PedidoDesdeCliente;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * El cajón «Nuevo pedido» de un cliente: qué ofrece, cómo cotiza, el precio
 * especial que deja guardado y el pedido que registra. Hoy es el miércoles
 * 9 de septiembre de 2026.
 */
class ClientesNuevoPedidoTest extends PruebaDeClientes
{
    private Cliente $belen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');
        $this->belen = $this->cliente('Colegio Belén', ['forma_pago' => 'anticipo_70']);
    }

    public function test_ofrece_solo_servicios_activos_y_empieza_por_el_primero_de_la_primera_categoria(): void
    {
        $bordado = Categoria::query()->create(['taller_id' => $this->taller->id, 'nombre' => 'Bordado', 'orden' => 2]);
        $this->servicio('Playera 1 color', tallas: ['S', 'M', 'L', 'XL']);
        $this->servicio('Playera pausada', activo: false);
        $this->servicio('Gorra bordada', categoria: $bordado);

        $this->panel($this->duenoDe($this->taller))
            ->assertSee('Nuevo pedido')
            ->assertSee('Para Colegio Belén · Anticipo 70%')
            ->assertSet('categoria', Categoria::query()->where('nombre', 'Serigrafía')->value('uuid'))
            ->assertSee('Playera 1 color')
            ->assertDontSee('Playera pausada')
            ->assertSee('Campos de Serigrafía, configurados en Catálogo.')
            ->assertSee('Bordado'); // la otra categoría está en el selector

        // Una categoría con solo servicios pausados no se ofrece.
        $this->servicio('Solo pausado', activo: false, categoria: Categoria::query()->create(['taller_id' => $this->taller->id, 'nombre' => 'Vinil', 'orden' => 3]));
        $this->panel($this->duenoDe($this->taller))->assertDontSee('Vinil');
    }

    public function test_sin_servicios_activos_lo_dice_y_no_deja_crear(): void
    {
        $this->servicio('Pausado', activo: false);

        $this->panel($this->duenoDe($this->taller))
            ->assertSee('Todavía no tenés servicios activos')
            ->assertDontSee('Crear pedido');
    }

    public function test_cambiar_de_categoria_elige_su_primer_servicio_y_cambiar_de_servicio_pone_sus_tallas(): void
    {
        $bordado = Categoria::query()->create(['taller_id' => $this->taller->id, 'nombre' => 'Bordado', 'orden' => 2]);
        $this->servicio('Playera 1 color', tallas: ['XS', 'S', 'M', 'L']);
        $gorra = $this->servicio('Gorra bordada', tallas: ['Ajustable', 'Talla única'], categoria: $bordado);

        $this->panel($this->duenoDe($this->taller))
            ->assertSet('tallas', ['S', 'M', 'L'])
            ->set('categoria', $bordado->uuid)
            ->assertSet('servicio', $gorra->uuid)
            ->assertSet('tallas', [])
            ->assertSee('Ajustable')
            ->assertSee('Talla única');
    }

    public function test_pone_la_fecha_sugerida_con_los_dias_habiles_del_servicio_y_respeta_la_que_la_persona_elige(): void
    {
        $uno = $this->servicio('Playera 1 color'); // 5 días hábiles desde el miércoles 9 → miércoles 16
        $dos = $this->servicio('Playera 2 colores');
        $dos->forceFill(['dias_produccion' => 10])->save();

        $this->panel($this->duenoDe($this->taller))
            ->assertSet('fecha', '2026-09-16')
            ->set('servicio', $dos->uuid)
            ->assertSet('fecha', '2026-09-23')
            ->set('fecha', '2026-09-30')
            ->set('servicio', $uno->uuid)
            ->assertSet('fecha', '2026-09-30');
    }

    public function test_pide_las_caracteristicas_de_la_categoria_con_su_ejemplo(): void
    {
        $this->servicio('Playera 1 color');
        $categoria = Categoria::query()->where('nombre', 'Serigrafía')->sole();
        $tintas = Caracteristica::query()->firstOrCreate(['clave' => 'tintas'], ['etiqueta' => 'Colores de tinta', 'ejemplo' => 'Blanco y azul petróleo', 'orden' => 1]);
        $categoria->caracteristicas()->attach($tintas->id, ['taller_id' => $this->taller->id, 'orden' => 1]);

        $this->panel($this->duenoDe($this->taller))
            ->assertSee('Colores de tinta')
            ->assertSeeHtml('placeholder="Blanco y azul petróleo"');
    }

    public function test_cotiza_con_el_precio_de_catalogo_segun_la_escala_de_la_cantidad(): void
    {
        $this->servicio('Playera 1 color', [[1, 99, 3800], [100, null, 3200]]);

        $this->panel($this->duenoDe($this->taller))
            ->assertSee('Q 38.00')
            ->assertSee('Poné la cantidad para ver el total')
            ->set('cantidad', '120')
            ->assertSee('Q 32.00')
            ->assertSee('120 piezas × Q 32.00 (catálogo)')
            ->assertSee('Q 3,840.00')
            ->set('cantidad', '10')
            ->assertSee('10 piezas × Q 38.00 (catálogo)')
            ->assertSee('Q 380.00');
    }

    public function test_una_cantidad_fuera_de_toda_escala_no_inventa_un_precio(): void
    {
        $this->servicio('Playera 1 color', [[12, null, 3500]]);

        $this->panel($this->duenoDe($this->taller))
            ->set('cantidad', '5')
            ->assertSee('Este servicio no tiene precio de catálogo para esa cantidad')
            ->assertSee('Poné la cantidad para ver el total');
    }

    public function test_registra_el_pedido_con_precio_de_catalogo_caracteristicas_tallas_y_nota(): void
    {
        $servicio = $this->servicio('Playera 1 color', [[1, 99, 3800], [100, null, 3200]], tallas: ['S', 'M', 'L', 'XL']);
        $categoria = Categoria::query()->where('nombre', 'Serigrafía')->sole();
        $tintas = Caracteristica::query()->firstOrCreate(['clave' => 'tintas'], ['etiqueta' => 'Colores de tinta', 'orden' => 1]);
        $categoria->caracteristicas()->attach($tintas->id, ['taller_id' => $this->taller->id, 'orden' => 1]);
        $dueno = $this->duenoDe($this->taller);

        $this->panel($dueno)
            ->set('cantidad', '100')
            ->set('fecha', '2026-09-20')
            ->set('caracteristicas.tintas', 'Blanco y azul')
            ->set('caracteristicas.inventada', 'no debe pasar')
            ->set('tallas', ['S', 'M', 'XXXL'])
            ->set('nota', '  Recoge Ana.  ')
            ->call('registrar')
            ->assertHasNoErrors()
            ->assertDispatched('pedido-registrado', numero: 'PD-1001');

        $pedido = Pedido::query()->sole();
        $this->assertSame(EstadoPedido::Recibido, $pedido->estado);
        $this->assertSame($this->belen->id, $pedido->cliente_id);
        $this->assertSame(320_000, $pedido->total_centavos);
        $this->assertSame('2026-09-20', $pedido->fecha_entrega->toDateString());
        $this->assertSame('taller', $pedido->forma_entrega);
        $this->assertSame('anticipo_70', $pedido->forma_pago);
        $this->assertSame('Recoge Ana.', $pedido->notas);
        $this->assertSame($dueno->id, $pedido->creado_por_id);

        $renglon = $pedido->items()->sole();
        $this->assertSame($servicio->id, $renglon->servicio_id);
        $this->assertSame('Playera 1 color', $renglon->descripcion);
        $this->assertSame(100, $renglon->cantidad);
        $this->assertSame(3200, $renglon->precio_unitario_centavos);
        $this->assertNull($renglon->precio_especial_centavos);
        $this->assertSame(['tintas' => 'Blanco y azul'], $renglon->especificacion);
        // Las tallas elegidas se reparten parejo y solo valen las que ofrece el servicio.
        $this->assertEquals(['S' => 50, 'M' => 50], $renglon->tallas);
        $this->assertSame(0, PrecioCliente::query()->count());
    }

    public function test_la_cantidad_y_la_fecha_se_validan(): void
    {
        $this->servicio();
        $panel = $this->panel($this->duenoDe($this->taller));

        foreach (['', '0', '-3', '12.5', 'doce', '1000001'] as $cantidad) {
            $panel->set('cantidad', $cantidad)->call('registrar')->assertHasErrors(['cantidad']);
        }

        $panel->set('cantidad', '10')->set('fecha', '2026-09-08')->call('registrar')->assertHasErrors(['fecha']);
        $panel->set('fecha', 'mañana')->call('registrar')->assertHasErrors(['fecha']);
        $panel->set('fecha', '2026-09-09')->set('nota', str_repeat('a', 501))->call('registrar')->assertHasErrors(['nota']);

        $this->assertSame(0, Pedido::query()->count());
    }

    public function test_el_minimo_obligatorio_del_servicio_se_respeta_y_no_deja_pedido_ni_precio(): void
    {
        $servicio = $this->servicio('Playera 1 color');
        $servicio->forceFill(['respetar_minimo' => true, 'cantidad_minima' => 50])->save();

        $this->panel($this->duenoDe($this->taller))
            ->set('cantidad', '10')
            ->call('alternarAjuste')
            ->set('especialCentavos', 3000)
            ->call('registrar')
            ->assertHasErrors(['cantidad'])
            ->assertSee('El mínimo de «Playera 1 color» es de 50 piezas.');

        $this->assertSame(0, Pedido::query()->count());
        $this->assertSame(0, PrecioCliente::query()->count(), 'Un pedido rechazado no deja un precio cambiado.');
    }

    public function test_un_servicio_pausado_o_ajeno_no_se_puede_pedir_aunque_se_mande_a_mano(): void
    {
        $this->servicio('Playera 1 color');
        $pausado = $this->servicio('Playera pausada', activo: false);

        $this->panel($this->duenoDe($this->taller))
            ->set('cantidad', '10')
            ->set('servicio', $pausado->uuid)
            ->assertSet('servicio', Categoria::query()->first()->servicios()->where('activo', true)->value('uuid'))
            ->call('registrar')
            ->assertHasNoErrors();

        $this->assertSame('Playera 1 color', Pedido::query()->sole()->items()->sole()->descripcion);
    }

    public function test_ajustar_el_precio_arranca_en_el_de_catalogo_y_muestra_cuanto_se_aparta(): void
    {
        $this->servicio('Playera 1 color', [[1, null, 4000]]);

        $this->panel($this->duenoDe($this->taller))
            ->assertSee('Ajustar precio para este cliente')
            ->assertDontSee('Precio especial para Colegio Belén')
            ->set('cantidad', '120')
            ->call('alternarAjuste')
            ->assertSet('ajuste', true)
            ->assertSet('especialCentavos', 4000)
            ->assertSee('Usar el precio de catálogo')
            ->assertSee('Precio especial para Colegio Belén')
            ->assertSee('Igual que el precio de catálogo')
            ->assertSee('Este precio queda guardado para este cliente y se usa en sus próximas cotizaciones.')
            ->set('especialCentavos', 3600)
            ->assertSee('Descuento de 10% sobre catálogo')
            ->assertSee('120 piezas × Q 36.00 (precio especial)')
            ->set('especialCentavos', 4400)
            ->assertSee('Aumento de 10% sobre catálogo')
            ->set('especialCentavos', 0)
            ->assertSee('Poné el precio acordado con este cliente')
            ->call('alternarAjuste')
            ->assertSet('ajuste', false)
            ->assertSet('especialCentavos', 0);
    }

    public function test_fijar_un_precio_especial_lo_guarda_para_el_cliente_lo_aplica_al_pedido_y_deja_rastro(): void
    {
        $servicio = $this->servicio('Playera 1 color', [[1, null, 4000]]);

        $this->panel($this->duenoDe($this->taller))
            ->set('cantidad', '100')
            ->call('alternarAjuste')
            ->set('especialCentavos', 3600)
            ->call('registrar')
            ->assertHasNoErrors()
            ->assertDispatched('pedido-registrado');

        $precio = PrecioCliente::query()->sole();
        $this->assertSame([$this->belen->id, $servicio->id, 3600], [$precio->cliente_id, $precio->servicio_id, $precio->precio_centavos]);

        $pedido = Pedido::query()->sole();
        $this->assertSame(360_000, $pedido->total_centavos);
        $renglon = $pedido->items()->sole();
        $this->assertSame([4000, 3600], [$renglon->precio_unitario_centavos, $renglon->precio_especial_centavos]);

        $registro = RegistroAuditoria::query()->where('evento', 'cliente.precio_guardado')->sole();
        $this->assertSame($this->belen->id, $registro->sujeto_id);
        $this->assertEquals(['servicio_id' => $servicio->id, 'antes' => null, 'despues' => 3600], $registro->datos);
    }

    public function test_el_precio_guardado_se_usa_en_los_proximos_pedidos_y_se_puede_cambiar(): void
    {
        $servicio = $this->servicio('Playera 1 color', [[1, null, 4000]]);
        PrecioCliente::query()->create(['taller_id' => $this->taller->id, 'cliente_id' => $this->belen->id, 'servicio_id' => $servicio->id, 'precio_centavos' => 3600]);

        $panel = $this->panel($this->duenoDe($this->taller))
            ->assertSet('ajuste', true)
            ->assertSet('especialCentavos', 3600)
            ->assertSee('Descuento de 10% sobre catálogo')
            ->set('cantidad', '10')
            ->set('especialCentavos', 3400)
            ->call('registrar')
            ->assertHasNoErrors();

        $this->assertSame(3400, PrecioCliente::query()->sole()->precio_centavos);
        $this->assertSame(34_000, Pedido::query()->sole()->total_centavos);

        $registro = RegistroAuditoria::query()->where('evento', 'cliente.precio_guardado')->sole();
        $this->assertEquals(['servicio_id' => $servicio->id, 'antes' => 3600, 'despues' => 3400], $registro->datos); // jsonb no conserva el orden de las claves
        $this->assertStringContainsString('De Q 36.00 a Q 34.00', $registro->detalle);
    }

    public function test_volver_al_precio_de_catalogo_quita_el_precio_especial(): void
    {
        $servicio = $this->servicio('Playera 1 color', [[1, null, 4000]]);
        PrecioCliente::query()->create(['taller_id' => $this->taller->id, 'cliente_id' => $this->belen->id, 'servicio_id' => $servicio->id, 'precio_centavos' => 3600]);

        $this->panel($this->duenoDe($this->taller))
            ->set('cantidad', '10')
            ->call('alternarAjuste')
            ->assertSet('ajuste', false)
            ->call('registrar')
            ->assertHasNoErrors();

        $this->assertSame(0, PrecioCliente::query()->count());
        $this->assertSame(40_000, Pedido::query()->sole()->total_centavos);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'cliente.precio_quitado')->count());
    }

    public function test_un_precio_especial_en_cero_se_rechaza(): void
    {
        $this->servicio('Playera 1 color', [[1, null, 4000]]);

        $this->panel($this->duenoDe($this->taller))
            ->set('cantidad', '10')
            ->call('alternarAjuste')
            ->set('especialCentavos', 0)
            ->call('registrar')
            ->assertHasErrors(['especialCentavos']);

        $this->assertSame(0, Pedido::query()->count());
    }

    public function test_sin_precio_de_catalogo_se_puede_pedir_con_un_precio_especial(): void
    {
        $this->servicio('Servicio sin escalas', []);

        $this->panel($this->duenoDe($this->taller))
            ->assertSee('Q —')
            ->set('cantidad', '10')
            ->call('registrar')
            ->assertHasErrors(['cantidad']);

        $this->panel($this->duenoDe($this->taller))
            ->set('cantidad', '10')
            ->call('alternarAjuste')
            ->set('especialCentavos', 2500)
            ->assertSee('Este servicio no tiene precio de catálogo para esa cantidad')
            ->call('registrar')
            ->assertHasNoErrors();

        $this->assertSame(25_000, Pedido::query()->sole()->total_centavos);
    }

    public function test_sin_clientes_gestionar_cotiza_con_el_precio_guardado_pero_no_lo_toca(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver', 'catalogo.ver', 'pedidos.gestionar', 'pedidos.ver_precios']);
        $servicio = $this->servicio('Playera 1 color', [[1, null, 4000]]);
        PrecioCliente::query()->create(['taller_id' => $this->taller->id, 'cliente_id' => $this->belen->id, 'servicio_id' => $servicio->id, 'precio_centavos' => 3600]);

        $panel = $this->panel($this->miembro(ClaveRol::Ventas))
            ->set('cantidad', '10')
            ->assertDontSee('Ajustar precio para este cliente')
            ->assertDontSee('Usar el precio de catálogo')
            ->assertSee('10 piezas × Q 36.00 (precio especial)')
            // Aunque mande el estado a mano, el servidor no cambia el precio.
            ->set('ajuste', false)
            ->set('especialCentavos', 100)
            ->call('registrar')
            ->assertHasNoErrors();

        $this->assertSame(3600, PrecioCliente::query()->sole()->precio_centavos);
        $this->assertSame(36_000, Pedido::query()->sole()->total_centavos);
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'like', 'cliente.precio_%')->count());
    }

    public function test_sin_ver_precios_no_se_dibuja_el_dinero_pero_el_pedido_se_cotiza(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver', 'pedidos.gestionar']);
        $this->servicio('Playera 1 color', [[1, null, 4000]]);

        $this->panel($this->miembro(ClaveRol::Ventas))
            ->set('cantidad', '10')
            ->assertDontSee('Precio de catálogo')
            ->assertDontSee('Q 40.00')
            ->assertDontSee('Ajustar precio')
            ->call('registrar')
            ->assertHasNoErrors();

        $this->assertSame(40_000, Pedido::query()->sole()->total_centavos);
    }

    public function test_el_panel_pide_gestionar_pedidos(): void
    {
        $this->servicio();
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver', 'clientes.gestionar']);
        $this->trabajarEn($this->taller, $this->miembro(ClaveRol::Ventas));

        Livewire::test(NuevoPedido::class, ['uuid' => $this->belen->uuid])->assertForbidden();
        $this->assertSame(0, Pedido::query()->count());
    }

    public function test_no_se_pide_para_un_cliente_de_otro_taller(): void
    {
        $this->servicio();
        $ajeno = $this->cliente('Cliente ajeno', taller: $this->crearTaller());
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(NuevoPedido::class, ['uuid' => $ajeno->uuid])->assertNotFound();
    }

    public function test_el_pedido_nace_con_numero_correlativo_del_taller(): void
    {
        $this->servicio();
        $dueno = $this->duenoDe($this->taller);

        foreach ([1001, 1002] as $numero) {
            $this->panel($dueno)->set('cantidad', '10')->call('registrar')->assertDispatched('pedido-registrado', numero: "PD-{$numero}");
        }
    }

    public function test_repartir_las_tallas_suma_siempre_la_cantidad(): void
    {
        $this->assertSame(['S' => 4, 'M' => 3, 'L' => 3], PedidoDesdeCliente::repartir(['S', 'M', 'L'], 10));
        $this->assertSame(['S' => 1, 'M' => 1], PedidoDesdeCliente::repartir(['S', 'M', 'L'], 2));
        $this->assertSame(['S' => 7], PedidoDesdeCliente::repartir(['S', 'S'], 7));
        $this->assertSame([], PedidoDesdeCliente::repartir([], 7));
    }

    private function panel(Usuario $usuario): Testable
    {
        $this->trabajarEn($this->taller, $usuario);

        return Livewire::test(NuevoPedido::class, ['uuid' => $this->belen->uuid]);
    }
}
