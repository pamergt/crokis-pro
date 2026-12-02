<?php

namespace App\Services\Pedidos;

/**
 * Cómo se llega al total de un pedido: el subtotal de sus renglones, el IVA
 * que se le suma (solo con «IVA por separado»), el redondeo al quetzal y lo
 * que debe el cliente. Todo en centavos.
 *
 * `ivaCentesimas` es el porcentaje en centésimas de punto (1200 = 12.00 %);
 * `ivaSeparado` dice si el taller cobra el IVA aparte, aunque el IVA de este
 * subtotal en particular sea de cero centavos.
 */
final readonly class DesgloseDeTotal
{
    public function __construct(
        public int $subtotalCentavos,
        public bool $ivaSeparado,
        public int $ivaCentesimas,
        public int $ivaCentavos,
        public int $redondeoCentavos,
        public int $totalCentavos,
    ) {}

    /**
     * Hay algo entre el subtotal y el total que explicar en pantalla.
     */
    public function tieneDesglose(): bool
    {
        return $this->ivaSeparado || $this->redondeoCentavos !== 0;
    }

    /**
     * El porcentaje como se guarda en la base: «12.00».
     */
    public function ivaPorcentaje(): string
    {
        return ImpuestoDelPedido::porcentajeDeCentesimas($this->ivaCentesimas);
    }
}
