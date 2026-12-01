<?php

namespace App\Services\Finanzas;

use App\Enums\EstadoDeCobro;
use Carbon\CarbonInterface;

/**
 * Cómo va el cobro de un pedido: cuánto se abonó, cuánto falta y en qué
 * estado está. Lo abonado nunca pasa del total: lo que se cobró de más
 * (un pago adelantado) no se cuenta acá.
 */
final readonly class SaldoDePedido
{
    private function __construct(
        public int $totalCentavos,
        public int $abonadoCentavos,
        /** Cuántos pagos vigentes (no anulados) tiene el pedido. */
        public int $abonos,
    ) {}

    /**
     * @param  int  $pagadoCentavos  Suma de los pagos vigentes, aunque pase del total.
     */
    public static function de(int $totalCentavos, int $pagadoCentavos, int $abonos = 0): self
    {
        return new self($totalCentavos, min($totalCentavos, max(0, $pagadoCentavos)), $abonos);
    }

    public function saldoCentavos(): int
    {
        return $this->totalCentavos - $this->abonadoCentavos;
    }

    public function tieneSaldo(): bool
    {
        return $this->saldoCentavos() > 0;
    }

    /**
     * Pagado si no queda saldo; con anticipo si ya se abonó algo; si no, pendiente.
     */
    public function estado(): EstadoDeCobro
    {
        return match (true) {
            ! $this->tieneSaldo() => EstadoDeCobro::Pagado,
            $this->abonadoCentavos > 0 => EstadoDeCobro::Anticipo,
            default => EstadoDeCobro::Pendiente,
        };
    }

    /**
     * Qué parte del total ya se abonó, de 0 a 100.
     */
    public function porcentaje(): int
    {
        return $this->totalCentavos > 0 ? (int) round($this->abonadoCentavos / $this->totalCentavos * 100) : 100;
    }

    /**
     * Debe y ya pasaron más de `SaldoDePedidos::DIAS_DE_GRACIA` días desde la
     * fecha de entrega.
     */
    public function estaAtrasado(CarbonInterface $fechaDeEntrega, CarbonInterface $hoy): bool
    {
        return $this->tieneSaldo()
            && $fechaDeEntrega->toDateString() < $hoy->subDays(SaldoDePedidos::DIAS_DE_GRACIA)->toDateString();
    }
}
