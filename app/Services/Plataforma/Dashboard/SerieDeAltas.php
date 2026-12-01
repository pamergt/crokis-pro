<?php

namespace App\Services\Plataforma\Dashboard;

/**
 * Los talleres nuevos de los últimos meses, del más viejo al mes en curso.
 * El mes en curso va a medias: se lee como tal.
 */
final readonly class SerieDeAltas
{
    /**
     * @param  list<MesDeAltas>  $meses  al menos dos
     */
    public function __construct(public array $meses) {}

    public function actual(): MesDeAltas
    {
        return $this->meses[array_key_last($this->meses)];
    }

    public function previo(): MesDeAltas
    {
        return $this->meses[array_key_last($this->meses) - 1];
    }

    public function acumulado(): int
    {
        return array_sum(array_map(static fn (MesDeAltas $mes): int => $mes->altas, $this->meses));
    }

    public function promedio(): int
    {
        return (int) round($this->acumulado() / count($this->meses));
    }

    public function maximo(): int
    {
        return max(array_map(static fn (MesDeAltas $mes): int => $mes->altas, $this->meses));
    }

    /**
     * El mes con más altas; si hay empate, el más reciente. Nulo si no hubo ninguna.
     */
    public function mejor(): ?MesDeAltas
    {
        $maximo = $this->maximo();

        if ($maximo === 0) {
            return null;
        }

        foreach (array_reverse($this->meses) as $mes) {
            if ($mes->altas === $maximo) {
                return $mes;
            }
        }

        return null;
    }

    /**
     * Cuánto cambió el mes en curso contra el anterior, en porcentaje. Nulo si
     * el anterior no tuvo altas: no hay contra qué comparar.
     */
    public function variacion(): ?int
    {
        $previo = $this->previo()->altas;

        return $previo === 0 ? null : (int) round(($this->actual()->altas - $previo) / $previo * 100);
    }
}
