<?php

namespace App\Services\Taller\Resumen;

/**
 * Carga de producción de la semana, técnica por técnica.
 */
final readonly class CargaSemanal
{
    /**
     * @param  list<CargaDeTecnica>  $tecnicas  Solo las que tienen capacidad declarada.
     */
    public function __construct(public array $tecnicas) {}

    /**
     * Porcentaje de la capacidad total que sigue libre; nulo si el taller
     * todavía no declaró capacidad.
     */
    public function disponible(): ?int
    {
        $capacidad = array_sum(array_column($this->tecnicas, 'capacidad'));

        if ($capacidad === 0) {
            return null;
        }

        $usado = (int) round(array_sum(array_column($this->tecnicas, 'programadas')) / $capacidad * 100);

        return max(0, 100 - $usado);
    }

    /**
     * La técnica donde caben más piezas esta semana; nulo si ninguna tiene lugar.
     */
    public function conMasEspacio(): ?CargaDeTecnica
    {
        $mejor = null;

        foreach ($this->tecnicas as $tecnica) {
            if ($tecnica->espacio() > ($mejor?->espacio() ?? 0)) {
                $mejor = $tecnica;
            }
        }

        return $mejor;
    }
}
