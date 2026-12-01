<?php

namespace App\Services\Finanzas;

use App\Enums\EstadoDeCobro;
use App\Models\Ventas\Pedido;
use App\Services\Pedidos\PlazoDeEntrega;

/**
 * Un pedido como lo muestra la lista de Finanzas: ya con los textos, el
 * saldo y los colores, sin tener que tocar el modelo desde la vista.
 */
final readonly class FilaDeCobro
{
    public function __construct(
        public string $uuid,
        public string $numero,
        public string $fecha,
        public string $cliente,
        public string $producto,
        public SaldoDePedido $saldo,
        public EstadoDeCobro $estado,
        public bool $atrasado,
    ) {}

    /**
     * El pedido debe venir de una consulta con `SaldoDePedidos::conSaldo()` y
     * traer cargados `cliente` e `items`.
     */
    public static function de(Pedido $pedido, SaldoDePedido $saldo, PlazoDeEntrega $plazo): self
    {
        return new self(
            uuid: $pedido->uuid,
            numero: $pedido->etiquetaNumero(),
            fecha: FechaCorta::de($pedido->fecha_entrega, $plazo),
            cliente: $pedido->cliente->nombre,
            producto: DescripcionDelPedido::de($pedido),
            saldo: $saldo,
            estado: $saldo->estado(),
            atrasado: $saldo->estaAtrasado($pedido->fecha_entrega, $plazo->hoy()),
        );
    }

    /**
     * «Sin abonos», «1 abono» o «3 abonos».
     */
    public function textoDeAbonos(): string
    {
        return match ($this->saldo->abonos) {
            0 => 'Sin abonos',
            1 => '1 abono',
            default => $this->saldo->abonos.' abonos',
        };
    }
}
