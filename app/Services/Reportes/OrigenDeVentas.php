<?php

namespace App\Services\Reportes;

/**
 * De quién viene lo facturado: clientes que repiten (ya habían recibido un
 * pedido antes del periodo) contra clientes nuevos.
 */
final readonly class OrigenDeVentas
{
    /** Desde este porcentaje de la facturación, el taller vive de clientes que vuelven. */
    public const DEPENDENCIA = 70;

    public function __construct(
        public int $repiteCentavos,
        public int $repiteClientes,
        public int $nuevoCentavos,
        public int $nuevoClientes,
    ) {}

    public function totalCentavos(): int
    {
        return $this->repiteCentavos + $this->nuevoCentavos;
    }

    public function sinVentas(): bool
    {
        return $this->totalCentavos() === 0;
    }

    /**
     * Porcentaje de la facturación que viene de clientes que repiten.
     */
    public function porcentajeQueRepite(): int
    {
        return $this->sinVentas() ? 0 : (int) round($this->repiteCentavos / $this->totalCentavos() * 100);
    }

    public function porcentajeNuevo(): int
    {
        return $this->sinVentas() ? 0 : 100 - $this->porcentajeQueRepite();
    }
}
