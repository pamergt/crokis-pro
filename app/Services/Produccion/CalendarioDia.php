<?php

namespace App\Services\Produccion;

use Carbon\CarbonImmutable;

/**
 * Un día de la semana: sus trabajos y lo ocupado contra las horas de
 * producción del taller ese día (0 = taller cerrado).
 */
final readonly class CalendarioDia
{
    /**
     * @param  list<CalendarioTrabajo>  $trabajos
     */
    public function __construct(
        public CarbonImmutable $fecha,
        public int $capacidad,
        public int $usadas,
        public array $trabajos,
    ) {}

    public function nombre(): string
    {
        return CalendarioSemana::nombreCorto($this->fecha);
    }

    public function estaAbierto(): bool
    {
        return $this->capacidad > 0;
    }

    public function nivel(): CargaNivel
    {
        return CargaNivel::de($this->usadas, $this->capacidad);
    }

    /**
     * Ancho de la barra, en por ciento y sin pasar de 100.
     */
    public function porcentaje(): int
    {
        return $this->capacidad > 0 ? min(100, (int) round($this->usadas / $this->capacidad * 100)) : 0;
    }

    public function textoDeCarga(): string
    {
        return $this->estaAbierto() ? "{$this->usadas} de {$this->capacidad} h ocupadas" : 'Sin turno';
    }
}
