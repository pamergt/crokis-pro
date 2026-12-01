<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoPedido;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Services\Catalogo\PrecioDeServicio;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra un pedido nuevo. Es el único camino por el que nace un pedido,
 * lo use la pantalla Crear pedido o el cajón «Nuevo pedido» de un cliente:
 * numeración correlativa por taller, precios congelados al momento de
 * cotizar, total y primera línea del historial.
 *
 * Cada renglón es un arreglo con:
 *   servicio: Servicio           (activo y del taller actual)
 *   cantidad: int                (≥ 1)
 *   descripcion: string          (lo que ve el cliente)
 *   tecnica_detalle?: string     («Serigrafía · 2 tintas»)
 *   especificacion?: array       (valores de las características de la categoría)
 *   tallas?: array<string, int>  (cantidad por talla)
 *   precio_especial_centavos?: int  (acuerdo puntual para este pedido)
 */
final class RegistradorDePedidos
{
    public const ENTREGAS = ['taller', 'domicilio'];

    public function __construct(
        private readonly PrecioDeServicio $precios,
        private readonly ContextoTaller $contexto,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $renglones
     *
     * @throws ValidationException
     */
    public function registrar(
        Usuario $actor,
        Cliente $cliente,
        array $renglones,
        CarbonInterface $fechaEntrega,
        string $formaEntrega = 'taller',
        ?string $notas = null,
        bool $borrador = false,
    ): Pedido {
        $taller = $this->contexto->taller() ?? throw new \LogicException('Registrar un pedido necesita un taller en el contexto.');

        if (! in_array($formaEntrega, self::ENTREGAS, true)) {
            throw ValidationException::withMessages(['forma_entrega' => 'Elegí cómo se entrega el pedido.']);
        }

        if ($renglones === []) {
            throw ValidationException::withMessages(['renglones' => 'Agregá al menos un producto al pedido.']);
        }

        $cotizados = array_map(fn (array $renglon): array => $this->cotizar($renglon, $cliente), $renglones);

        return DB::transaction(function () use ($actor, $cliente, $cotizados, $fechaEntrega, $formaEntrega, $notas, $borrador, $taller): Pedido {
            // El correlativo se reserva con el taller bloqueado: dos pedidos a la vez no repiten número.
            $numero = Taller::query()->whereKey($taller->getKey())->lockForUpdate()->value('siguiente_numero_pedido');
            $taller->newQuery()->whereKey($taller->getKey())->update(['siguiente_numero_pedido' => $numero + 1]);

            $pedido = new Pedido([
                'numero' => $numero,
                'cliente_id' => $cliente->getKey(),
                'forma_entrega' => $formaEntrega,
                'fecha_entrega' => $fechaEntrega->toDateString(),
                'forma_pago' => $cliente->forma_pago,
                'total_centavos' => array_sum(array_column($cotizados, 'total')),
                'notas' => $notas,
                'creado_por_id' => $actor->getKey(),
            ]);
            $pedido->forceFill(['estado' => $borrador ? EstadoPedido::Borrador : EstadoPedido::Recibido])->save();

            foreach ($cotizados as $renglon) {
                $pedido->items()->create($renglon['item']);
            }

            PedidoHistorial::query()->create([
                'pedido_id' => $pedido->getKey(),
                'evento' => 'pedido.recibido',
                'etiqueta' => $borrador ? 'Borrador guardado' : 'Pedido recibido',
                'estado_nuevo' => $pedido->estado->value,
                'usuario_id' => $actor->getKey(),
                'ocurrido_at' => now(),
            ]);

            return $pedido;
        });
    }

    /**
     * Valida un renglón y congela su precio.
     *
     * @param  array<string, mixed>  $renglon
     * @return array{total: int, item: array<string, mixed>}
     *
     * @throws ValidationException
     */
    private function cotizar(array $renglon, Cliente $cliente): array
    {
        /** @var Servicio $servicio */
        $servicio = $renglon['servicio'];
        $cantidad = (int) $renglon['cantidad'];

        if (! $servicio->activo) {
            throw ValidationException::withMessages(['servicio' => "«{$servicio->nombre}» está pausado: no se puede cotizar."]);
        }

        if ($cantidad < 1) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad tiene que ser al menos 1.']);
        }

        if ($servicio->respetar_minimo && $cantidad < $servicio->cantidad_minima) {
            throw ValidationException::withMessages(['cantidad' => "El mínimo de «{$servicio->nombre}» es de {$servicio->cantidad_minima} piezas."]);
        }

        $catalogo = $this->precios->deCatalogo($servicio, $cantidad);
        $especial = $renglon['precio_especial_centavos'] ?? $this->precios->especialDelCliente($servicio, $cliente);

        if ($catalogo === null && $especial === null) {
            throw ValidationException::withMessages(['cantidad' => "Esa cantidad no cae en ninguna escala de precio de «{$servicio->nombre}»."]);
        }

        // Si no hay escala, el precio especial es también la referencia de catálogo.
        $unitario = $catalogo ?? $especial;
        $aplicado = $especial ?? $unitario;

        return [
            'total' => $this->precios->total($cantidad, $aplicado),
            'item' => [
                'servicio_id' => $servicio->getKey(),
                'descripcion' => (string) $renglon['descripcion'],
                'tecnica_detalle' => $renglon['tecnica_detalle'] ?? null,
                'cantidad' => $cantidad,
                'especificacion' => $renglon['especificacion'] ?? [],
                'tallas' => $renglon['tallas'] ?? [],
                'precio_unitario_centavos' => $unitario,
                'precio_especial_centavos' => $especial !== null && $especial !== $unitario ? $especial : null,
            ],
        ];
    }
}
