<?php

namespace App\Services\Produccion;

use App\Enums\EstadoDeProgramacion;
use Carbon\CarbonImmutable;

/**
 * Un trabajo de la agenda como lo dibuja una tarjeta: ya con los textos del
 * pedido y de la máquina, sin que la vista tenga que tocar los modelos.
 */
final readonly class CalendarioTrabajo
{
    public function __construct(
        public string $uuid,
        public string $pedido,
        public string $numero,
        public string $cliente,
        public string $producto,
        public int $horas,
        public string $tecnica,
        public ?string $maquinaUuid,
        public string $estacion,
        public bool $maquinaDisponible,
        public ?CarbonImmutable $fecha,
        public EstadoDeProgramacion $estado,
        public bool $atrasado,
        public bool $puedeAvanzar,
    ) {}

    /**
     * «Lun 30», o «Sin día» si todavía no tiene fecha.
     */
    public function etiquetaDelDia(): string
    {
        return $this->fecha === null ? 'Sin día' : CalendarioSemana::nombreCorto($this->fecha).' '.$this->fecha->day;
    }

    /**
     * Se puede arrastrar o mover desde el teclado: todo menos lo ya terminado.
     */
    public function sePuedeMover(): bool
    {
        return ! $this->estado->estaTerminada();
    }
}
