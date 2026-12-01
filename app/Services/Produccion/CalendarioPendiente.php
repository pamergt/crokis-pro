<?php

namespace App\Services\Produccion;

/**
 * Una tarjeta de la bandeja «Sin asignar»: un trabajo al que le falta máquina
 * o día, o un pedido aprobado que todavía no tiene horas programadas (sin
 * `trabajo`: ahí la persona pone las horas al asignarlo).
 */
final readonly class CalendarioPendiente
{
    public function __construct(
        public ?string $trabajo,
        public string $pedido,
        public string $numero,
        public string $cliente,
        public string $producto,
        public ?int $horas,
        public ?int $horasEstimadas,
        public string $tecnica,
        public ?int $tecnicaId,
        public ?string $sugerencia,
    ) {}

    /**
     * Sin programación todavía: la tarjeta pide las horas y no se arrastra.
     */
    public function esNuevo(): bool
    {
        return $this->trabajo === null;
    }
}
