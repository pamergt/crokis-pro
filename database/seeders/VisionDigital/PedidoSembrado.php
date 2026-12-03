<?php

namespace Database\Seeders\VisionDigital;

use Carbon\CarbonImmutable;

/**
 * Un pedido ya sembrado: lo que necesitan los avisos y el inventario para
 * referirse a él.
 */
final readonly class PedidoSembrado
{
    public function __construct(
        public int $id,
        public string $uuid,
        public int $numero,
        public string $cliente,
        public string $estado,
        public CarbonImmutable $entrega,
        public CarbonImmutable $creado,
        public int $totalCentavos,
        public int $creadoPorId,
    ) {}

    public function etiqueta(): string
    {
        return 'PD-'.str_pad((string) $this->numero, 4, '0', STR_PAD_LEFT);
    }
}
