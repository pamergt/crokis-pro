<?php

namespace App\Services\Plataforma\Planes;

use Carbon\CarbonImmutable;

/**
 * El pago vencido de la suscripción de un taller: de qué plan, desde cuándo y
 * hasta cuándo se puede regularizar sin perder la edición.
 */
final readonly class MoraDeSuscripcion
{
    public function __construct(
        public string $plan,
        /** El día en que había que pagar (el próximo cobro de la suscripción). */
        public CarbonImmutable $vencioEl,
        /** Días que pasaron desde ese día, en la fecha del taller (siempre 1 o más). */
        public int $dias,
        /** El último día en que el taller todavía puede editar. */
        public CarbonImmutable $limiteDeGracia,
        /** Pasada la gracia: el taller se puede consultar pero no se puede modificar. */
        public bool $soloLectura,
    ) {}
}
