<?php

namespace App\Services\Clientes;

use App\Models\Ventas\Cliente;

/**
 * Un cliente con lo que se deriva de sus pedidos registrados (sin borradores
 * ni rechazados). Un monto nulo es un monto que la persona no puede ver.
 */
final readonly class ResumenDeCliente
{
    public function __construct(
        public Cliente $cliente,
        public int $pedidos,
        public ?int $totalCentavos,
        public ?int $saldoCentavos,
        /** «Hoy», «Mañana», «5 sep»…; nulo si todavía no tiene pedidos. */
        public ?string $ultimoPedido,
    ) {}

    /**
     * Total entre pedidos, redondeado al centavo; nulo sin pedidos o sin permiso.
     */
    public function ticketCentavos(): ?int
    {
        if ($this->totalCentavos === null || $this->pedidos === 0) {
            return null;
        }

        return (int) round($this->totalCentavos / $this->pedidos);
    }

    public function tieneSaldo(): bool
    {
        return $this->saldoCentavos !== null && $this->saldoCentavos > 0;
    }
}
