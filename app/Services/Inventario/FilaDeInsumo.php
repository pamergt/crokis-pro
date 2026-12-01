<?php

namespace App\Services\Inventario;

use App\Enums\EstadoDeInsumo;
use App\Models\Inventario\Insumo;

/**
 * Un insumo tal como lo dibuja la lista: con su estado, lo que vale lo que
 * hay y los textos de existencia y de lo que falta.
 */
final readonly class FilaDeInsumo
{
    public EstadoDeInsumo $estado;

    public int $valorCentavos;

    public function __construct(public Insumo $insumo)
    {
        $this->estado = $insumo->estado();
        $this->valorCentavos = $insumo->valorCentavos();
    }

    /** «3 galones». */
    public function existencia(): string
    {
        return Cantidades::formato($this->insumo->existencia).' '.$this->insumo->unidad;
    }

    /** «20»: el punto de reorden solo, como lo muestra la lista. */
    public function reorden(): string
    {
        return Cantidades::formato($this->insumo->punto_reorden);
    }

    /** «20 galones». */
    public function reordenConUnidad(): string
    {
        return $this->reorden().' '.$this->insumo->unidad;
    }

    /**
     * Cuánto se llena la barra: la existencia contra el doble del punto de
     * reorden (o contra la existencia, si ya lo pasó). Nunca menos de 3 %.
     */
    public function porcentaje(): int
    {
        $existencia = max(0.0, $this->insumo->existencia);
        $tope = max($this->insumo->punto_reorden * 2, $existencia);

        return $tope > 0 ? max(3, (int) round($existencia / $tope * 100)) : 3;
    }

    /** Lo que le falta para volver a estar bien, en la tarjeta de alerta. */
    public function faltante(): string
    {
        $insumo = $this->insumo;
        $falta = round($insumo->punto_reorden - max(0.0, $insumo->existencia), 2);

        return match (true) {
            $insumo->punto_reorden <= 0 => 'Ya no queda en existencia.',
            $this->estado === EstadoDeInsumo::Agotado => 'Te faltan '.Cantidades::formato($insumo->punto_reorden)." {$insumo->unidad} para volver al punto de reorden.",
            $falta <= 0 => 'Estás justo en el punto de reorden.',
            default => 'Te faltan '.Cantidades::formato($falta)." {$insumo->unidad} para llegar al reorden.",
        };
    }

    /** «Prendas · Textiles del Sur»: la línea bajo el nombre. */
    public function detalle(): string
    {
        return implode(' · ', array_filter([$this->insumo->categoriaDeInsumo()->etiqueta(), $this->insumo->proveedor]));
    }
}
