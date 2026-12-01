<?php

namespace App\Services\Reportes;

use Carbon\CarbonImmutable;

/**
 * Un tramo de días completos, de `inicio` a `fin` (ambos incluidos), en la
 * zona horaria del taller. Los cortes de día se hacen en esa zona: un
 * pedido entregado a las 8 p. m. del 30 cuenta como del 30.
 */
final readonly class PeriodoDeReporte
{
    public const DIAS = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];

    public const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    public CarbonImmutable $inicio;

    public CarbonImmutable $fin;

    /** Cuántos días abarca. */
    public int $dias;

    public function __construct(CarbonImmutable $inicio, CarbonImmutable $fin)
    {
        $this->inicio = $inicio->startOfDay();
        $this->fin = $fin->startOfDay();
        $this->dias = (int) round($this->inicio->diffInDays($this->fin, true)) + 1;
    }

    /**
     * El periodo de igual duración que termina el día antes de que empiece este.
     */
    public function anterior(): self
    {
        return new self($this->inicio->subDays($this->dias), $this->inicio->subDay());
    }

    /**
     * Primer instante del periodo (inclusive).
     */
    public function desde(): CarbonImmutable
    {
        return $this->inicio;
    }

    /**
     * Primer instante después del periodo (exclusivo): la medianoche que sigue a su último día.
     */
    public function hasta(): CarbonImmutable
    {
        return $this->fin->addDay()->startOfDay();
    }

    /**
     * «6 ago – 4 sep 2026», «1 – 4 sep 2026» o «1 jul – 4 sep 2026».
     */
    public function texto(): string
    {
        $mesInicio = self::MESES[$this->inicio->month - 1];
        $mesFin = self::MESES[$this->fin->month - 1];

        if ($this->inicio->equalTo($this->fin)) {
            return "{$this->fin->day} {$mesFin} {$this->fin->year}";
        }

        if ($this->inicio->year !== $this->fin->year) {
            return "{$this->inicio->day} {$mesInicio} {$this->inicio->year} – {$this->fin->day} {$mesFin} {$this->fin->year}";
        }

        if ($this->inicio->month === $this->fin->month) {
            return "{$this->inicio->day} – {$this->fin->day} {$mesFin} {$this->fin->year}";
        }

        return "{$this->inicio->day} {$mesInicio} – {$this->fin->day} {$mesFin} {$this->fin->year}";
    }
}
