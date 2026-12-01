<?php

namespace Tests\Feature\Integracion;

use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Models\Logistica\Envio;
use App\Models\Plataforma\Transportista;
use App\Models\Ventas\PedidoHistorial;
use App\Services\Logistica\GestorDeEnvios;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Entregas\PruebaDeEntregas;

/**
 * Entregas y Pedidos trabajan juntos: entregar el envío cierra el pedido.
 */
class EntregaCierraElPedidoTest extends PruebaDeEntregas
{
    private GestorDeEnvios $envios;

    protected function setUp(): void
    {
        parent::setUp();

        $this->envios = app(GestorDeEnvios::class);
        $this->trabajarEn($this->taller, $this->duenio);
    }

    public function test_entregar_el_envio_cierra_el_pedido_con_su_historial(): void
    {
        $pedido = $this->pedido();

        $this->envios->mover($pedido, FaseDeEnvio::Entregado, $this->duenio);

        $pedido->refresh();
        $this->assertSame(EstadoPedido::EntregadoEnTaller, $pedido->estado);
        $this->assertNotNull($pedido->entregado_at);
        $this->assertTrue(PedidoHistorial::query()->where('pedido_id', $pedido->id)->where('etiqueta', 'Entregado al cliente')->exists());
        $this->assertNotNull(Envio::query()->sole()->entregado_at);
    }

    public function test_si_el_pedido_no_esta_listo_para_cerrarse_la_fase_no_cambia(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::EnProduccion]);

        // Un pedido todavía en producción no tiene envío posible; si lo hubiera, no se cierra.
        $envio = new Envio(['pedido_id' => $pedido->id, 'modo' => 'mensajero', 'transportista_id' => Transportista::query()->where('clave', 'propio')->value('id')]);
        $envio->forceFill(['fase' => FaseDeEnvio::Empacado])->save();

        try {
            $this->envios->mover($pedido, FaseDeEnvio::Entregado, $this->duenio);
            $this->fail('Se entregó un envío de un pedido que no estaba listo.');
        } catch (ValidationException) {
            $this->assertSame(FaseDeEnvio::Empacado, $envio->fresh()->fase, 'la transacción deshace el cambio de fase');
            $this->assertSame(EstadoPedido::EnProduccion, $pedido->fresh()->estado);
        }
    }

    public function test_un_envio_entregado_no_se_reabre(): void
    {
        $pedido = $this->pedido();
        $this->envios->mover($pedido, FaseDeEnvio::Entregado, $this->duenio);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('ya se entregó');

        $this->envios->mover($pedido, FaseDeEnvio::EnTransito, $this->duenio);
    }

    public function test_devuelto_no_cierra_el_pedido(): void
    {
        $pedido = $this->pedido();

        $this->envios->mover($pedido, FaseDeEnvio::Devuelto, $this->duenio);

        $this->assertSame(EstadoPedido::ListoParaEntregar, $pedido->fresh()->estado);
    }
}
