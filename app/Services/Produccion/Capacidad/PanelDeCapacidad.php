<?php

namespace App\Services\Produccion\Capacidad;

/**
 * La capacidad de todas las técnicas del taller, lista para dibujar
 * las barras en la misma escala.
 */
final readonly class PanelDeCapacidad
{
    /**
     * @param  list<CapacidadDeTecnica>  $tecnicas
     */
    public function __construct(public array $tecnicas) {}

    /**
     * Ancho de una barra, en por ciento de la mayor cifra del panel.
     */
    public function ancho(int $piezas): int
    {
        $maximo = max([1, ...array_map(static fn (CapacidadDeTecnica $tecnica): int => max($tecnica->declarada, $tecnica->real ?? 0), $this->tecnicas)]);

        return (int) round($piezas / $maximo * 100);
    }
}
