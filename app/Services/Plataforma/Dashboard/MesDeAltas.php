<?php

namespace App\Services\Plataforma\Dashboard;

use Carbon\CarbonImmutable;

/**
 * Los talleres que se crearon en un mes.
 */
final readonly class MesDeAltas
{
    public function __construct(
        /** El primer día del mes. */
        public CarbonImmutable $mes,
        public int $altas,
    ) {}
}
