<?php

namespace App\Services\Plataforma\Planes;

/**
 * Lo que paga un taller en el primer cobro de un plan: el precio de lista del
 * ciclo, el subtotal una vez descontado el cupón, el IVA del 12 % y el total.
 * Todo en centavos; es lo que se anota en la factura de la solicitud.
 */
final readonly class PrimerCobro
{
    public const IVA_PORCENTAJE = 12;

    public function __construct(
        public int $precioCentavos,
        public int $subtotalCentavos,
        public int $ivaCentavos,
        public int $totalCentavos,
    ) {}

    /**
     * @param  int  $precioCentavos  precio de lista del plan en el ciclo, sin IVA
     * @param  int  $subtotalCentavos  lo que se cobra después del cupón, sin IVA
     */
    public static function de(int $precioCentavos, int $subtotalCentavos): self
    {
        $iva = (int) round($subtotalCentavos * self::IVA_PORCENTAJE / 100);

        return new self($precioCentavos, $subtotalCentavos, $iva, $subtotalCentavos + $iva);
    }

    public function descuentoCentavos(): int
    {
        return $this->precioCentavos - $this->subtotalCentavos;
    }
}
