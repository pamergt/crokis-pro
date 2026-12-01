<?php

namespace App\Services\Inventario;

use App\Enums\EstadoDeInsumo;
use App\Enums\TipoDeMovimiento;
use App\Models\Inventario\Insumo;

/**
 * «Cómo queda el stock» antes de guardar un movimiento: la existencia que
 * quedaría, su estado, el aviso que corresponde y lo que cuesta. No guarda
 * ni bloquea nada; es lo que se ve mientras se escribe.
 */
final readonly class VistaPreviaDeMovimiento
{
    public EstadoDeInsumo $estado;

    /** Existencia que quedaría, en centésimas, sin bajar de cero. */
    public int $resultante;

    /** Una salida mayor que lo que hay: no se puede registrar. */
    public bool $excede;

    /** Este movimiento va a dejar un aviso en la campana. */
    public bool $llegaraAlerta;

    /**
     * @param  int  $cantidad  centésimas; 0 mientras no se escribió nada
     */
    public function __construct(
        public Insumo $insumo,
        public TipoDeMovimiento $tipo,
        public int $cantidad,
    ) {
        $existencia = Cantidades::acentesimas($insumo->existencia);
        $aplicada = $tipo->aplicar($existencia, $cantidad);

        $this->excede = $aplicada < 0;
        $this->resultante = max(0, $aplicada);
        $this->estado = EstadoDeInsumo::de($this->resultante / 100, $insumo->punto_reorden);
        $this->llegaraAlerta = ! $this->excede
            && $insumo->avisar_reorden
            && $this->estado->mereceAvisoDesde($insumo->estado());
    }

    public function existenciaActual(): string
    {
        return Cantidades::formato($this->insumo->existencia).' '.$this->insumo->unidad;
    }

    public function existenciaResultante(): string
    {
        return Cantidades::formato($this->resultante / 100).' '.$this->insumo->unidad;
    }

    public function reorden(): string
    {
        return Cantidades::formato($this->insumo->punto_reorden).' '.$this->insumo->unidad;
    }

    /** Cuánto se llena la barra: lo que queda contra el doble del punto de reorden. Entre 3 y 100 %. */
    public function porcentaje(): int
    {
        $tope = max($this->insumo->punto_reorden * 2, 1);

        return max(3, min(100, (int) round($this->resultante / 100 / $tope * 100)));
    }

    /**
     * El texto de aviso (no bloquea, salvo el de una salida de más) o nulo si no hay nada que decir.
     */
    public function aviso(): ?string
    {
        return match (true) {
            $this->excede => 'No podés sacar más de lo que hay: solo quedan '.$this->existenciaActual().'.',
            $this->estado === EstadoDeInsumo::Agotado => 'Con este movimiento te quedás en cero. Pedí material antes de programar más pedidos con este insumo.',
            $this->estado === EstadoDeInsumo::Bajo && $this->llegaraAlerta => 'Vas a quedar debajo del punto de reorden y te va a llegar la alerta.',
            $this->estado === EstadoDeInsumo::Bajo => 'Vas a quedar debajo del punto de reorden.',
            default => null,
        };
    }

    /** Rojo para lo que bloquea o deja en cero; ámbar para el resto. */
    public function avisoGrave(): bool
    {
        return $this->excede || $this->estado === EstadoDeInsumo::Agotado;
    }

    /** Lo que cuesta el movimiento en centavos; nulo en un ajuste, sin cantidad o en una salida que no se puede hacer. */
    public function costoCentavos(): ?int
    {
        if ($this->tipo === TipoDeMovimiento::Ajuste || $this->cantidad <= 0 || $this->excede) {
            return null;
        }

        return Cantidades::costo($this->cantidad, $this->insumo->costo_unitario_centavos);
    }
}
