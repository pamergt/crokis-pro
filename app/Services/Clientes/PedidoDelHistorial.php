<?php

namespace App\Services\Clientes;

use App\Enums\EstadoPedido;

/**
 * Una fila del historial de pedidos de un cliente. El monto es nulo si
 * la persona no ve precios.
 */
final readonly class PedidoDelHistorial
{
    public function __construct(
        public string $uuid,
        /** PD-1042 */
        public string $numero,
        /** «120 camisas cuello redondo» */
        public string $producto,
        /** «Serigrafía · 2 tintas»; vacío si el catálogo ya no lo dice. */
        public string $tecnica,
        /** «Entrega hoy», «Venció el 8 sep», «22 ago» */
        public string $fecha,
        public EstadoPedido $estado,
        public ?int $montoCentavos,
    ) {}
}
