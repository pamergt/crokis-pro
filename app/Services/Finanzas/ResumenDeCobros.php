<?php

namespace App\Services\Finanzas;

use App\Enums\EstadoDeCobro;

/**
 * Las tres cifras de Finanzas para un rango de fechas, y cuántos pedidos
 * hay en cada estado de cobro (el conteo de los filtros).
 */
final readonly class ResumenDeCobros
{
    /**
     * @param  int  $pedidos  Pedidos del rango (sin borradores ni rechazados).
     * @param  int  $facturadoCentavos  Suma de lo que valen esos pedidos.
     * @param  int  $conSaldo  Pedidos que todavía deben algo.
     * @param  int  $atrasados  Pedidos con saldo cuya entrega pasó hace más de los días de gracia.
     * @param  array<string, int>  $porEstado  Valor de EstadoDeCobro → pedidos.
     */
    public function __construct(
        public int $pedidos,
        public int $facturadoCentavos,
        public int $cobradoCentavos,
        public int $porCobrarCentavos,
        public int $conSaldo,
        public int $atrasados,
        public int $atrasadoCentavos,
        public array $porEstado,
    ) {}

    public function conteo(?EstadoDeCobro $estado): int
    {
        return $estado === null ? $this->pedidos : ($this->porEstado[$estado->value] ?? 0);
    }

    /**
     * De 0 a 100: cuánto de lo facturado ya entró.
     */
    public function porcentajeCobrado(): int
    {
        return $this->porcentajeDeLoFacturado($this->cobradoCentavos);
    }

    public function porcentajePorCobrar(): int
    {
        return $this->porcentajeDeLoFacturado($this->porCobrarCentavos);
    }

    private function porcentajeDeLoFacturado(int $centavos): int
    {
        return $this->facturadoCentavos > 0 ? (int) round($centavos / $this->facturadoCentavos * 100) : 0;
    }
}
