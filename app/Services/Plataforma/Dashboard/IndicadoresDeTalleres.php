<?php

namespace App\Services\Plataforma\Dashboard;

/**
 * Las cifras de talleres y de personas de los indicadores del dashboard.
 */
final readonly class IndicadoresDeTalleres
{
    public function __construct(
        /** Talleres de la plataforma, sea cual sea su estado. */
        public int $totales,
        /** Talleres creados en lo que va del mes. */
        public int $nuevosEsteMes,
        /** Talleres activos que entraron en los últimos días. */
        public int $activos,
        /** Personas con acceso a algún taller (quien está en varios cuenta una vez). */
        public int $usuarios,
    ) {}
}
