<?php

namespace Tests\Feature\Clientes;

use App\Livewire\Taller\Clientes\NuevoPedido;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * El cajón «Nuevo pedido» de un cliente con las preferencias de impuestos del
 * taller: cotiza con el mismo cálculo que el registro (`ImpuestoDelPedido`), así
 * el total que se ve es el del pedido. Hoy es el miércoles 9 de septiembre de 2026.
 */
class ClientesNuevoPedidoIvaTest extends PruebaDeClientes
{
    private Cliente $belen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');
        $this->belen = $this->cliente('Colegio Belén');
        $this->servicio('Playera 1 color', [[1, 99, 3800], [100, null, 3200]]);
    }

    public function test_con_iva_por_separado_cotiza_con_subtotal_iva_y_total_y_registra_ese_total(): void
    {
        $this->taller->forceFill(['iva_modo' => 'separado'])->save();

        $this->panel($this->duenoDe($this->taller))
            ->assertSee('Poné la cantidad para ver el total')
            ->assertSee('IVA (12 %)')
            ->assertSee('Total con IVA')
            ->set('cantidad', '120')
            ->assertSee('120 piezas × Q 32.00 (catálogo)')
            ->assertSee('Q 3,840.00')
            ->assertSee('Q 460.80')
            ->assertSee('Q 4,300.80')
            ->set('fecha', '2026-09-20')
            ->call('registrar')
            ->assertHasNoErrors();

        $pedido = Pedido::query()->sole();
        $this->assertSame([430_080, 46_080, '12.00', 0], [$pedido->total_centavos, $pedido->iva_centavos, $pedido->iva_porcentaje, $pedido->redondeo_centavos]);
    }

    public function test_con_el_iva_incluido_el_cajon_queda_como_siempre(): void
    {
        $this->panel($this->duenoDe($this->taller))
            ->set('cantidad', '120')
            ->assertSee('Q 3,840.00')
            ->assertDontSee('IVA')
            ->assertDontSee('Subtotal')
            ->assertSeeHtml('<span class="text-[18px] font-bold text-primario tabular-nums">Q 3,840.00</span>')
            ->set('fecha', '2026-09-20')
            ->call('registrar')
            ->assertHasNoErrors();

        $pedido = Pedido::query()->sole();
        $this->assertSame([384_000, 0], [$pedido->total_centavos, $pedido->iva_centavos]);
    }

    public function test_sin_iva_tampoco_menciona_el_impuesto(): void
    {
        $this->taller->forceFill(['iva_modo' => 'sin_iva'])->save();

        $this->panel($this->duenoDe($this->taller))->set('cantidad', '120')->assertSee('Q 3,840.00')->assertDontSee('IVA');
    }

    public function test_con_redondeo_explica_la_diferencia_y_registra_el_total_redondeado(): void
    {
        $this->taller->forceFill(['redondear_totales' => true])->save();

        // 7 × Q 38.00 = Q 266.00 (ya exacto); con el precio acordado de Q 38.33 → Q 268.31 → Q 268.00.
        $panel = $this->panel($this->duenoDe($this->taller))
            ->set('cantidad', '7')
            ->assertDontSee('Redondeo al quetzal')
            ->call('alternarAjuste')->set('especialCentavos', 3833)
            ->assertSee('Q 268.31')
            ->assertSee('Redondeo al quetzal')
            ->assertSee('−Q 0.31')
            ->assertSee('Q 268.00');

        $panel->set('fecha', '2026-09-20')->call('registrar')->assertHasNoErrors();

        $pedido = Pedido::query()->sole();
        $this->assertSame([26_800, -31, 0], [$pedido->total_centavos, $pedido->redondeo_centavos, $pedido->iva_centavos]);
    }

    public function test_un_precio_especial_acordado_paga_su_iva_al_registrar(): void
    {
        $this->taller->forceFill(['iva_modo' => 'separado'])->save();

        $this->panel($this->duenoDe($this->taller))
            ->set('cantidad', '120')
            ->call('alternarAjuste')->set('especialCentavos', 2500)
            ->assertSee('Q 3,000.00')
            ->assertSee('Q 360.00')
            ->assertSee('Q 3,360.00')
            ->set('fecha', '2026-09-20')
            ->call('registrar')
            ->assertHasNoErrors();

        $pedido = Pedido::query()->sole();
        $this->assertSame([336_000, 36_000], [$pedido->total_centavos, $pedido->iva_centavos]);
    }

    private function panel(Usuario $usuario): Testable
    {
        $this->trabajarEn($this->taller, $usuario);

        return Livewire::test(NuevoPedido::class, ['uuid' => $this->belen->uuid]);
    }
}
