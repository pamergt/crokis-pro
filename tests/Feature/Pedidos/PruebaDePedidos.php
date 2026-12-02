<?php

namespace Tests\Feature\Pedidos;

use App\Enums\ClaveRol;
use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Models\Ventas\PedidoItem;
use Carbon\CarbonImmutable;

/**
 * Base de las pruebas de Pedidos: un taller con una persona de cada rol, un
 * cliente, un servicio con escalas de precio y una forma corta de crear
 * pedidos en el estado que haga falta (se crean con ámbito de plataforma:
 * cada prueba fija después el taller y la persona con `trabajarEn()`).
 */
trait PruebaDePedidos
{
    protected Taller $taller;

    protected Usuario $dueno;

    protected Usuario $gerente;

    protected Usuario $ventas;

    protected Usuario $operario;

    protected Cliente $cliente;

    protected Servicio $servicio;

    private int $numeroDePrueba = 1000;

    protected function prepararPedidos(): void
    {
        $this->taller = $this->crearTaller()->refresh();
        $this->dueno = $this->duenoDe($this->taller);
        $this->gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);
        $this->ventas = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $this->operario = $this->crearMiembro($this->taller, ClaveRol::Operario);

        [$this->cliente, $this->servicio] = $this->clienteYServicio($this->taller);
    }

    /**
     * @return array{Cliente, Servicio}
     */
    protected function clienteYServicio(Taller $taller, string $nombreDelCliente = 'Colegio Belén'): array
    {
        $cliente = Cliente::query()->create(['taller_id' => $taller->getKey(), 'nombre' => $nombreDelCliente, 'telefono' => '5548 2210', 'contacto' => 'Ana Gómez', 'forma_pago' => 'anticipo_50'])->refresh();
        $categoria = Categoria::query()->create(['taller_id' => $taller->getKey(), 'nombre' => 'Serigrafía']);
        $servicio = Servicio::query()->create(['taller_id' => $taller->getKey(), 'categoria_id' => $categoria->getKey(), 'nombre' => 'Playera 1 color', 'tipo_producto' => 'playera', 'dias_produccion' => 5, 'requiere_mockup' => false])->refresh();

        foreach ([[1, 99, 3800], [100, null, 3200]] as $orden => [$desde, $hasta, $precio]) {
            EscalaPrecio::query()->create(['taller_id' => $taller->getKey(), 'servicio_id' => $servicio->getKey(), 'desde' => $desde, 'hasta' => $hasta, 'precio_centavos' => $precio, 'orden' => $orden]);
        }

        return [$cliente, $servicio];
    }

    /**
     * Un pedido con un renglón y su línea inicial de historial.
     *
     * @param  array{taller?: Taller, cliente?: Cliente, estado?: EstadoPedido, forma_entrega?: string, fecha_entrega?: string, hora?: string, cantidad?: int, precio?: int, producto?: string, asignado?: Usuario, mockup?: EstadoMockup, tallas?: array<string, int>, costos?: array{int, int}}  $atributos
     */
    protected function pedido(array $atributos = []): Pedido
    {
        $taller = $atributos['taller'] ?? $this->taller;
        $cliente = $atributos['cliente'] ?? $this->cliente;
        $estado = $atributos['estado'] ?? EstadoPedido::Recibido;
        $cantidad = $atributos['cantidad'] ?? 120;
        $precio = $atributos['precio'] ?? 3200;
        $costos = $atributos['costos'] ?? null;

        $pedido = new Pedido([
            'taller_id' => $taller->getKey(),
            'numero' => ++$this->numeroDePrueba,
            'cliente_id' => $cliente->getKey(),
            'forma_entrega' => $atributos['forma_entrega'] ?? 'taller',
            'fecha_entrega' => $atributos['fecha_entrega'] ?? CarbonImmutable::now()->addDays(5)->toDateString(),
            'hora_entrega' => $atributos['hora'] ?? null,
            'forma_pago' => 'anticipo_50',
            'total_centavos' => $cantidad * $precio,
            'creado_por_id' => $this->ventas->getKey(),
        ]);
        $pedido->forceFill([
            'estado' => $estado,
            'costo_materiales_centavos' => $costos[0] ?? null,
            'costo_mano_obra_centavos' => $costos[1] ?? null,
            'entregado_at' => $estado === EstadoPedido::EntregadoEnTaller ? now() : null,
        ])->save();

        PedidoItem::query()->create([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'servicio_id' => $taller->is($this->taller) ? $this->servicio->getKey() : null,
            'descripcion' => $atributos['producto'] ?? 'Camisas cuello redondo',
            'tecnica_detalle' => 'Serigrafía · 2 tintas',
            'cantidad' => $cantidad,
            'tallas' => $atributos['tallas'] ?? [],
            'precio_unitario_centavos' => $precio,
        ]);

        PedidoHistorial::query()->create([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'evento' => 'pedido.recibido',
            'etiqueta' => 'Pedido recibido',
            'estado_nuevo' => EstadoPedido::Recibido->value,
            'usuario_id' => $this->ventas->getKey(),
            'ocurrido_at' => now()->subDay(),
        ]);

        if (isset($atributos['asignado'])) {
            $trabajo = new Programacion(['taller_id' => $taller->getKey(), 'pedido_id' => $pedido->getKey(), 'responsable_id' => $atributos['asignado']->getKey(), 'fecha' => now()->toDateString(), 'horas' => 4, 'estacion' => 2]);
            $trabajo->save();
        }

        if (isset($atributos['mockup'])) {
            $mockup = new Mockup(['taller_id' => $taller->getKey(), 'pedido_id' => $pedido->getKey(), 'version' => 1, 'enviado_at' => now()->subDay()]);
            $mockup->forceFill(['estado' => $atributos['mockup'], 'aprobado_at' => $atributos['mockup'] === EstadoMockup::Aprobado ? now() : null])->save();
        }

        return $pedido->refresh();
    }

    /**
     * Fija el ámbito como la persona de este taller (o de otro).
     */
    protected function como(Usuario $usuario, ?Taller $taller = null): static
    {
        return $this->trabajarEn($taller ?? $this->taller, $usuario);
    }
}
