<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoPedido;
use App\Models\Ventas\Pedido;

/**
 * Un pedido como lo muestran la lista y las tarjetas del tablero: ya con el
 * texto de la fecha y sin tener que tocar el modelo desde la vista.
 */
final readonly class FilaDePedido
{
    public function __construct(
        public string $uuid,
        public string $numero,
        public string $cliente,
        public string $producto,
        public string $tecnica,
        public int $cantidad,
        public string $fecha,
        public bool $vencido,
        public EstadoPedido $estado,
        public string $etiquetaDeEstado,
        public string $etiquetaCortaDeEstado,
        public bool $aDomicilio,
    ) {}

    /**
     * El pedido debe traer cargados `cliente` e `items` (y, para la técnica,
     * `items.servicio.categoria.tecnica`).
     */
    public static function de(Pedido $pedido, PlazoDeEntrega $plazo): self
    {
        $primero = $pedido->items->first();
        $categoria = $primero?->relationLoaded('servicio') ? $primero->servicio?->categoria : null;
        $otros = $pedido->items->count() - 1;

        return new self(
            uuid: $pedido->uuid,
            numero: $pedido->etiquetaNumero(),
            cliente: $pedido->cliente->nombre,
            producto: ($primero?->descripcion ?? '—').($otros > 0 ? " (+{$otros} más)" : ''),
            tecnica: $primero?->tecnica_detalle ?? $categoria?->tecnica?->nombre ?? $categoria?->nombre ?? '',
            cantidad: (int) $pedido->items->sum('cantidad'),
            fecha: $plazo->texto($pedido),
            vencido: $plazo->estaVencido($pedido),
            estado: $pedido->estado,
            etiquetaDeEstado: $pedido->etiquetaDeEstado(),
            etiquetaCortaDeEstado: $pedido->etiquetaDeEstado(corta: true),
            aDomicilio: $pedido->esADomicilio(),
        );
    }
}
