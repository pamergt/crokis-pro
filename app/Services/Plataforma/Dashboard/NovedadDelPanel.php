<?php

namespace App\Services\Plataforma\Dashboard;

use App\Enums\TipoDeNovedad;
use App\Enums\TonoDelPanel;
use Carbon\CarbonImmutable;

/**
 * Una línea de «Actividad reciente»: algo que pasó con un taller, con su
 * cuenta o con un ticket.
 */
final readonly class NovedadDelPanel
{
    public function __construct(
        public TipoDeNovedad $tipo,
        public CarbonImmutable $momento,
        public string $texto,
        /** Debajo del texto: cuándo pasó y con quién. */
        public string $detalle,
        /** Etiqueta del estado a la derecha; nula si no lleva. */
        public ?string $chip = null,
        public TonoDelPanel $tonoDelChip = TonoDelPanel::Neutro,
    ) {}
}
