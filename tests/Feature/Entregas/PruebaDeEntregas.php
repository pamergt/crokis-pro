<?php

namespace Tests\Feature\Entregas;

use App\Enums\EstadoPedido;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\Transportista;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use Tests\TestCase;

/**
 * Base de las pruebas de Entregas: un taller con su dueño, la lista global
 * de transportistas y una forma corta de crear pedidos a domicilio.
 */
abstract class PruebaDeEntregas extends TestCase
{
    protected Taller $taller;

    protected Usuario $duenio;

    private int $numero = 1000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taller = $this->crearTaller()->refresh();
        $this->duenio = $this->duenoDe($this->taller);

        foreach ([
            ['cargo', 'Cargo Expreso', true, false],
            ['forza', 'Forza Delivery', true, false],
            ['guatex', 'Guatex', true, false],
            ['moto', 'Moto (Uber / PedidosYa)', true, false],
            ['propio', 'Mensajero propio del taller', true, true],
            ['servi', 'Servientrega', false, false],
        ] as $orden => [$clave, $nombre, $activo, $fijo]) {
            Transportista::query()->create(['clave' => $clave, 'nombre' => $nombre, 'activo' => $activo, 'es_base' => true, 'es_fijo' => $fijo, 'orden' => $orden]);
        }
    }

    /**
     * Un pedido con un renglón y su cliente. Por defecto es a domicilio y
     * está listo para entregar; `$atributos` cambia lo que haga falta.
     *
     * @param  array{taller?: Taller, estado?: EstadoPedido, forma_entrega?: string, fecha_entrega?: string, cliente?: string, telefono?: string, direccion?: ?string, producto?: string}  $atributos
     */
    protected function pedido(array $atributos = []): Pedido
    {
        $taller = $atributos['taller'] ?? $this->taller;

        $cliente = Cliente::query()->create([
            'taller_id' => $taller->getKey(),
            'nombre' => $atributos['cliente'] ?? 'Cervecería Zona 4',
            'telefono' => $atributos['telefono'] ?? '5550 1002',
            'direccion' => array_key_exists('direccion', $atributos) ? $atributos['direccion'] : 'Zona 4, Ciudad de Guatemala',
            'forma_pago' => 'anticipo_50',
        ]);

        $pedido = new Pedido([
            'taller_id' => $taller->getKey(),
            'numero' => ++$this->numero,
            'cliente_id' => $cliente->getKey(),
            'forma_entrega' => $atributos['forma_entrega'] ?? 'domicilio',
            'fecha_entrega' => $atributos['fecha_entrega'] ?? now()->addDays(2)->toDateString(),
            'total_centavos' => 600_000,
        ]);
        $pedido->forceFill(['estado' => $atributos['estado'] ?? EstadoPedido::ListoParaEntregar])->save();

        PedidoItem::query()->create([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'descripcion' => $atributos['producto'] ?? 'Gorras con logo bordado',
            'cantidad' => 60,
            'precio_unitario_centavos' => 10_000,
        ]);

        return $pedido->refresh();
    }

    /**
     * Lo que manda el formulario del envío, con lo mínimo para que sea válido.
     *
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function formulario(array $cambios = []): array
    {
        return [
            'modo' => 'mensajero',
            'transportista' => 'propio',
            'mensajero' => '',
            'guia' => '',
            'destino' => 'Zona 4, Ciudad de Guatemala',
            'llegada' => '',
            'bultos' => '',
            'peso' => '',
            'costoCentavos' => 0,
            'paga' => 'cliente',
            'fase' => 'por_empacar',
            ...$cambios,
        ];
    }
}
