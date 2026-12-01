<?php

namespace App\Services\Plataforma\Planes;

use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Plan;

/**
 * Los números de las pestañas del módulo Planes. Con la oferta «Solo Gratis»
 * solo cuenta el plan gratuito y no hay cupones.
 */
final class ResumenDePlanes
{
    public function __construct(
        private readonly OfertaDePlanes $oferta,
        private readonly ConsultaDeSuscripciones $suscripciones,
    ) {}

    /**
     * @return array{planes: int, cupones: int, suscripciones: int}
     */
    public function pestanas(): array
    {
        $soloGratis = $this->oferta->soloGratis();

        return [
            'planes' => Plan::query()->when($soloGratis, fn ($planes) => $planes->gratuitos())->count(),
            'cupones' => $soloGratis ? 0 : Cupon::query()->count(),
            'suscripciones' => $this->suscripciones->total(),
        ];
    }
}
