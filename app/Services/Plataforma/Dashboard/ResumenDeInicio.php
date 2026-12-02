<?php

namespace App\Services\Plataforma\Dashboard;

/**
 * Todo lo que muestra el dashboard del panel admin, ya calculado.
 */
final readonly class ResumenDeInicio
{
    public function __construct(
        public IndicadoresDeTalleres $talleres,
        public ResumenDePendientes $pendientes,
        public IndicadoresDeSoporte $soporte,
        public IndicadoresDeSuscripciones $suscripciones,
        public SerieDeAltas $altas,
        public ActividadDelPanel $actividad,
    ) {}

    /**
     * Sin talleres no hay nada que mostrar: el dashboard invita a crear el primero.
     */
    public function estaVacio(): bool
    {
        return $this->talleres->totales === 0;
    }
}
