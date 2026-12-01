<?php

namespace App\Services\Finanzas;

/**
 * Cómo quedaría el saldo de un pedido con el monto que se está escribiendo:
 * el recuadro «Saldo después de este pago» del panel. Cobrar más que el
 * saldo solo avisa (puede ser un pago adelantado); no bloquea.
 */
final readonly class VistaPreviaDelCobro
{
    public const TONO_EXCEDE = 'excede';

    public const TONO_SALDADO = 'saldado';

    public const TONO_PENDIENTE = 'pendiente';

    private function __construct(
        public int $saldoFinalCentavos,
        public bool $excede,
        public string $tono,
        public string $aviso,
    ) {}

    public static function de(SaldoDePedido $saldo, int $montoCentavos): self
    {
        $pendiente = $saldo->saldoCentavos();
        $final = max(0, $pendiente - $montoCentavos);
        $excede = $montoCentavos > $pendiente;

        return new self(
            saldoFinalCentavos: $final,
            excede: $excede,
            tono: match (true) {
                $excede => self::TONO_EXCEDE,
                $final === 0 => self::TONO_SALDADO,
                default => self::TONO_PENDIENTE,
            },
            aviso: match (true) {
                $excede => 'Estás cobrando '.Quetzal::exacto($montoCentavos - $pendiente).' más que el saldo. Revisá el monto o dejalo como pago adelantado del cliente.',
                $montoCentavos <= 0 => 'Poné el monto que recibiste para ver cómo queda el saldo.',
                $final === 0 => 'Con este pago el pedido queda saldado.',
                default => 'Queda '.Quetzal::exacto($final).' por cobrar contra entrega.',
            },
        );
    }
}
