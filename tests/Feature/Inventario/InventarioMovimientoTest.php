<?php

namespace Tests\Feature\Inventario;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\InventarioMovimiento;
use App\Models\Inventario\Insumo;
use App\Models\Inventario\Movimiento;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Inventario\RegistradorDeMovimientos;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Registrar movimiento: lo que dice «Cómo queda el stock» mientras se escribe,
 * el selector de pedido de un consumo y lo que pasa al guardar.
 */
class InventarioMovimientoTest extends TestCase
{
    use CreaInventario;

    private Usuario $gerente;

    private Insumo $tinta;

    private Taller $otro;

    private Insumo $ajeno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');

        $this->prepararTaller();
        $this->gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);
        $this->otro = $this->crearTaller();

        $this->tinta = $this->insumo(nombre: 'Tinta blanca plastisol', existencia: 10, reorden: 5);
        $this->insumo(nombre: 'Playera blanca M', existencia: 240, reorden: 100, atributos: ['categoria' => 'prendas', 'unidad' => 'unidades', 'costo_unitario_centavos' => 2_250]);

        $this->trabajarEn($this->otro, $this->duenoDe($this->otro));
        $this->ajeno = $this->insumo($this->otro, 'Tinta ajena');

        $this->trabajarEn($this->taller, $this->gerente);
    }

    private function movimiento(?Insumo $insumo = null): Testable
    {
        $this->trabajarEn($this->taller, $this->gerente);

        return Livewire::test(InventarioMovimiento::class, ['insumo' => ($insumo ?? $this->tinta)->uuid]);
    }

    public function test_arranca_con_una_entrada_por_compra_y_el_stock_actual(): void
    {
        $this->movimiento()
            ->assertSet('tipo', 'entrada')
            ->assertSet('motivo', 'compra')
            ->assertSet('insumo', $this->tinta->uuid)
            ->assertSee('Registrar movimiento')
            ->assertSee('Cada entrada o salida ajusta el stock al instante y queda en el historial con quién lo hizo.')
            ->assertSee('Cómo queda el stock')
            ->assertSee('10 galones')
            ->assertSee('Punto de reorden: 5 galones')
            ->assertSee('N° de factura del proveedor')
            ->assertSee('Todavía no hay movimientos de este insumo.')
            ->assertDontSee('Costo de la compra');
    }

    public function test_el_selector_de_insumo_trae_los_del_taller_y_no_los_de_otro(): void
    {
        $this->movimiento()
            ->assertSeeInOrder(['Playera blanca M', 'Tinta blanca plastisol'])
            ->assertDontSee('Tinta ajena');
    }

    public function test_un_insumo_de_otro_taller_o_inexistente_es_404(): void
    {
        $this->trabajarEn($this->taller, $this->gerente);

        Livewire::test(InventarioMovimiento::class, ['insumo' => $this->ajeno->uuid])->assertNotFound();
        Livewire::test(InventarioMovimiento::class, ['insumo' => '01a232ee-7356-7978-815f-872d25705df1'])->assertNotFound();
    }

    public function test_un_uuid_invalido_es_404(): void
    {
        $this->trabajarEn($this->taller, $this->gerente);

        Livewire::test(InventarioMovimiento::class, ['insumo' => 'no-es-un-uuid'])->assertNotFound();
    }

    // --- Cómo queda el stock --------------------------------------------------

    public function test_una_entrada_suma_y_dice_lo_que_cuesta_la_compra(): void
    {
        $this->movimiento()
            ->set('cantidad', '6')
            ->assertSee('16 galones')
            ->assertSee('Costo de la compra')
            ->assertSee('Q 2,310.00')
            ->assertDontSee('Vas a quedar debajo')
            ->assertDontSee('te quedás en cero');
    }

    public function test_una_salida_resta_y_dice_lo_que_se_carga_al_pedido(): void
    {
        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->set('cantidad', '2')
            ->assertSee('8 galones')
            ->assertSee('Costo que se carga al pedido')
            ->assertSee('Q 770.00')
            ->assertSee('PD-1042 · Colegio Belén');
    }

    public function test_un_ajuste_reemplaza_la_existencia_y_no_tiene_costo(): void
    {
        $this->movimiento()
            ->call('elegirTipo', 'ajuste')
            ->set('cantidad', '7')
            ->assertSee('Cantidad contada')
            ->assertSee('7 galones')
            ->assertDontSee('Costo de la compra')
            ->assertDontSee('Costo que se carga al pedido');
    }

    public function test_avisa_si_queda_debajo_del_punto_de_reorden_y_si_va_a_llegar_la_alerta(): void
    {
        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->set('cantidad', '6')
            ->assertSee('Vas a quedar debajo del punto de reorden y te va a llegar la alerta.');

        // Sin el aviso encendido no llega alerta: el texto lo dice.
        $this->tinta->forceFill(['avisar_reorden' => false])->save();

        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->set('cantidad', '6')
            ->assertSee('Vas a quedar debajo del punto de reorden.')
            ->assertDontSee('te va a llegar la alerta');
    }

    public function test_avisa_si_queda_en_cero(): void
    {
        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->set('cantidad', '10')
            ->assertSee('Con este movimiento te quedás en cero. Pedí material antes de programar más pedidos con este insumo.');
    }

    public function test_avisa_y_no_deja_sacar_mas_de_lo_que_hay(): void
    {
        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->set('cantidad', '11')
            ->assertSee('No podés sacar más de lo que hay: solo quedan 10 galones.')
            ->assertSee('0 galones')
            ->assertDontSee('Costo que se carga al pedido')
            ->call('guardar')
            ->assertHasErrors(['cantidad'])
            ->assertNoRedirect();

        $this->assertSame(10.0, $this->tinta->refresh()->existencia);
        $this->assertSame(0, Movimiento::query()->count());
    }

    public function test_cambiar_el_tipo_cambia_los_motivos_y_el_primero_queda_elegido(): void
    {
        $componente = $this->movimiento();
        $this->assertSame(['Compra a proveedor', 'Devolución de producción', 'Conteo físico', 'Otro'], array_values($componente->viewData('motivos')));

        $componente->call('elegirTipo', 'salida')->assertSet('tipo', 'salida')->assertSet('motivo', 'consumo_pedido');
        $this->assertSame(['Consumo en pedido', 'Merma o desperdicio', 'Muestra o mockup', 'Otro'], array_values($componente->viewData('motivos')));

        $componente->call('elegirTipo', 'ajuste')->assertSet('motivo', 'conteo_fisico');
        $this->assertSame(['Conteo físico', 'Corrección de captura', 'Otro'], array_values($componente->viewData('motivos')));

        $componente->call('elegirTipo', 'invento')->assertSet('tipo', 'ajuste');
    }

    public function test_el_tipo_y_el_pedido_no_se_pueden_cambiar_desde_el_navegador(): void
    {
        $componente = $this->movimiento();

        try {
            $componente->set('tipo', 'salida');
            $this->fail('El tipo está bloqueado.');
        } catch (CannotUpdateLockedPropertyException) {
            $this->assertTrue(true);
        }

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $componente->set('pedido', 'cualquiera');
    }

    // --- Otro insumo ----------------------------------------------------------

    public function test_elegir_otro_insumo_conserva_lo_escrito_y_cambia_el_stock(): void
    {
        $playera = Insumo::query()->where('nombre', 'Playera blanca M')->first();

        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->set('cantidad', '5')
            ->set('insumo', $playera->uuid)
            ->assertSet('tipo', 'salida')
            ->assertSet('cantidad', '5')
            ->assertSee('240 unidades')
            ->assertSee('235 unidades')
            ->assertSee('Q 112.50')
            ->assertDispatched('subtitulo', texto: 'Playera blanca M');
    }

    public function test_no_se_puede_pasar_a_un_insumo_de_otro_taller(): void
    {
        $this->movimiento()->set('insumo', $this->ajeno->uuid)->assertNotFound();
    }

    // --- Pedido ---------------------------------------------------------------

    public function test_un_consumo_ofrece_los_pedidos_del_taller_y_se_busca_por_numero_o_cliente(): void
    {
        $this->trabajarEn($this->taller, $this->gerente);
        $this->pedido($this->taller, 1051, 'Colegio San José');
        $this->pedido($this->taller, 1052, 'Cervecería Zona 4');
        $this->pedido($this->taller, 1053, 'Borrador de alguien', EstadoPedido::Borrador);

        $componente = $this->movimiento()->call('elegirTipo', 'salida');

        $componente->assertSee('PD-1052 · Cervecería Zona 4')
            ->assertSee('PD-1051 · Colegio San José')
            ->assertDontSee('Borrador de alguien');

        $componente->set('nota', 'pd-1051')->assertSee('PD-1051 · Colegio San José')->assertDontSee('Cervecería');
        $componente->set('nota', 'cervec')->assertSee('PD-1052 · Cervecería Zona 4')->assertDontSee('San José');
        $componente->set('nota', '105')->assertSee('PD-1052')->assertSee('PD-1051');
        $componente->set('nota', 'nadie')->assertDontSee('PD-1051')->assertDontSee('PD-1052');
    }

    public function test_elegir_un_pedido_llena_la_referencia_y_al_guardar_el_consumo_queda_atado_al_pedido(): void
    {
        $this->trabajarEn($this->taller, $this->gerente);
        $pedido = $this->pedido($this->taller, 1042, 'Colegio Belén');

        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->set('cantidad', '2')
            ->call('elegirPedido', $pedido->uuid)
            ->assertSet('pedido', $pedido->uuid)
            ->assertSet('nota', 'PD-1042 · Colegio Belén')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.inventario'));

        $movimiento = Movimiento::query()->sole();

        $this->assertSame($pedido->id, $movimiento->pedido_id);
        $this->assertNull($movimiento->nota);
        $this->assertSame(8.0, $this->tinta->refresh()->existencia);
    }

    public function test_editar_la_referencia_despues_de_elegir_un_pedido_lo_suelta(): void
    {
        $this->trabajarEn($this->taller, $this->gerente);
        $pedido = $this->pedido($this->taller, 1042, 'Colegio Belén');

        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->call('elegirPedido', $pedido->uuid)
            ->set('nota', 'Pedido de mostrador')
            ->assertSet('pedido', null)
            ->set('cantidad', '1')
            ->call('guardar')
            ->assertHasNoErrors();

        $movimiento = Movimiento::query()->sole();

        $this->assertNull($movimiento->pedido_id);
        $this->assertSame('Pedido de mostrador', $movimiento->nota);
    }

    public function test_cambiar_de_motivo_suelta_el_pedido_y_limpia_la_referencia(): void
    {
        $this->trabajarEn($this->taller, $this->gerente);
        $pedido = $this->pedido($this->taller, 1042, 'Colegio Belén');

        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->call('elegirPedido', $pedido->uuid)
            ->set('motivo', 'merma')
            ->assertSet('pedido', null)
            ->assertSet('nota', '')
            ->assertSee('N° de factura del proveedor');
    }

    public function test_un_motivo_que_el_tipo_no_admite_vuelve_al_primero(): void
    {
        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->set('motivo', 'compra')
            ->assertSet('motivo', 'consumo_pedido');
    }

    public function test_no_se_puede_elegir_el_pedido_de_otro_taller_ni_fuera_de_un_consumo(): void
    {
        $this->trabajarEn($this->otro, $this->duenoDe($this->otro));
        $ajeno = $this->pedido($this->otro, 7, 'Cliente ajeno');
        $this->trabajarEn($this->taller, $this->gerente);
        $propio = $this->pedido($this->taller, 1042, 'Colegio Belén');

        $this->movimiento()
            ->call('elegirTipo', 'salida')
            ->call('elegirPedido', $ajeno->uuid)
            ->assertSet('pedido', null)
            ->assertHasErrors(['nota'])
            ->assertSee('Ese pedido no está en tu taller.');

        $this->movimiento()
            ->call('elegirPedido', $propio->uuid)
            ->assertSet('pedido', null)
            ->assertHasErrors(['nota']);
    }

    // --- Guardar --------------------------------------------------------------

    public function test_guardar_una_entrada_actualiza_el_stock_y_vuelve_a_la_lista_con_un_aviso(): void
    {
        $this->movimiento()
            ->set('cantidad', '6')
            ->set('nota', 'Factura 8841')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.inventario'));

        $movimiento = Movimiento::query()->sole();

        $this->assertSame(16.0, $this->tinta->refresh()->existencia);
        $this->assertSame('Factura 8841', $movimiento->nota);
        $this->assertSame($this->gerente->id, $movimiento->usuario_id);
        $this->assertSame('Registraste la entrada de 6 galones de «Tinta blanca plastisol».', session('inventario.aviso'));
    }

    public function test_los_avisos_de_guardar_dicen_lo_que_se_hizo(): void
    {
        $this->movimiento()->call('elegirTipo', 'salida')->set('cantidad', '2.5')->call('guardar');
        $this->assertSame('Registraste la salida de 2.5 galones de «Tinta blanca plastisol».', session('inventario.aviso'));

        $this->movimiento()->call('elegirTipo', 'ajuste')->set('cantidad', '12')->call('guardar');
        $this->assertSame('Ajustaste «Tinta blanca plastisol»: quedó en 12 galones.', session('inventario.aviso'));
        $this->assertSame(12.0, $this->tinta->refresh()->existencia);
    }

    public function test_sin_cantidad_o_con_una_cantidad_que_no_es_un_numero_muestra_el_error(): void
    {
        $this->movimiento()
            ->call('guardar')
            ->assertHasErrors(['cantidad'])
            ->assertSee('Poné la cantidad con números, por ejemplo 12 o 2.5.')
            ->set('cantidad', 'abc')
            ->call('guardar')
            ->assertHasErrors(['cantidad']);

        $this->movimiento()
            ->call('elegirTipo', 'ajuste')
            ->call('guardar')
            ->assertSee('Poné la cantidad contada con números, aunque sea 0.');

        $this->assertSame(0, Movimiento::query()->count());
    }

    public function test_muestra_los_ultimos_cuatro_movimientos_del_insumo_con_quien_los_hizo(): void
    {
        $paolo = $this->crearMiembro($this->taller, ClaveRol::Gerente, usuario: Usuario::factory()->create(['nombre' => 'Paolo López'])->refresh());
        $pedido = $this->pedido($this->taller, 1042, 'Colegio Belén');

        $this->trabajarEn($this->taller, $paolo);
        $registro = fn (string $tipo, string $cantidad, string $motivo, array $extra = []) => app(RegistradorDeMovimientos::class)
            ->registrar($paolo, $this->tinta, ['tipo' => $tipo, 'cantidad' => $cantidad, 'motivo' => $motivo, ...$extra]);

        $registro('ajuste', '8', 'conteo_fisico'); // el quinto: ya no se ve
        $this->travel(1)->days();
        $registro('entrada', '6', 'compra', ['nota' => 'Factura 8841']);
        $this->travel(1)->days();
        $registro('salida', '2', 'consumo_pedido', ['pedido' => $pedido->uuid]);
        $this->travel(1)->days();
        $registro('salida', '1', 'merma');
        $this->travel(1)->days();
        $registro('ajuste', '11', 'conteo_fisico');

        $this->movimiento()
            ->assertSeeInOrder(['Conteo físico', '13 sep · Paolo López', 'Ajuste', 'Merma o desperdicio', '12 sep · Paolo López', '-1 galones', 'Consumo en pedido', '11 sep · Paolo López · PD-1042', '-2 galones', 'Compra a proveedor', '10 sep · Paolo López · Factura 8841', '+6 galones'])
            ->assertDontSee('9 sep · Paolo López');
    }

    public function test_quien_no_gestiona_el_inventario_recibe_403_y_no_cambia_nada(): void
    {
        $operario = $this->crearMiembro($this->taller, ClaveRol::Operario);
        $this->trabajarEn($this->taller, $operario);

        Livewire::test(InventarioMovimiento::class, ['insumo' => $this->tinta->uuid])->assertForbidden();

        $this->assertSame(10.0, $this->tinta->refresh()->existencia);
    }
}
