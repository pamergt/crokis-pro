<?php

namespace App\Services\Taller\Resumen;

/**
 * Cobros vigentes del mes en curso contra los del mes anterior.
 */
final readonly class IngresosDelMes
{
    public function __construct(
        public int $mesCentavos,
        public int $mesAnteriorCentavos,
        public string $nombreMesAnterior,
    ) {}

    /**
     * Cambio porcentual contra el mes anterior; nulo si no hubo cobros con qué comparar.
     */
    public function variacion(): ?int
    {
        if ($this->mesAnteriorCentavos === 0) {
            return null;
        }

        return (int) round(($this->mesCentavos - $this->mesAnteriorCentavos) / $this->mesAnteriorCentavos * 100);
    }
}
