<?php

namespace App\Services\Inventario;

use App\Enums\TipoDeMovimiento;
use App\Models\Inventario\Movimiento;

/**
 * Un movimiento como se lee en el historial de un insumo:
 * «Consumo en pedido · 4 sep · Luis Pérez · PD-1042 · -2 galones».
 */
final readonly class FilaDeMovimiento
{
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    public function __construct(public Movimiento $movimiento, private string $unidad) {}

    public function tipo(): TipoDeMovimiento
    {
        return $this->movimiento->tipo;
    }

    public function motivo(): string
    {
        return $this->movimiento->motivo->etiqueta();
    }

    /** Fecha, quién lo hizo, el pedido y la nota; lo que no haya, no se escribe. */
    public function detalle(): string
    {
        $fecha = $this->movimiento->ocurrido_at->copy()->setTimezone(config('app.timezone'));

        return implode(' · ', array_filter([
            $fecha->day.' '.self::MESES[$fecha->month - 1].($fecha->year === now()->year ? '' : ' '.$fecha->year),
            $this->movimiento->usuario?->nombre,
            $this->movimiento->pedido?->etiquetaNumero(),
            $this->movimiento->nota,
        ]));
    }

    /** «+6 galones», «-2 galones» o, en un ajuste, «Ajuste». */
    public function cantidad(): string
    {
        $cantidad = Cantidades::formato($this->movimiento->cantidad).' '.$this->unidad;

        return match ($this->movimiento->tipo) {
            TipoDeMovimiento::Entrada => "+{$cantidad}",
            TipoDeMovimiento::Salida => "-{$cantidad}",
            TipoDeMovimiento::Ajuste => 'Ajuste',
        };
    }
}
