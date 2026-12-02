<?php

namespace App\Services\Plataforma\Dashboard;

use Carbon\CarbonImmutable;

/**
 * El dashboard del panel admin: reúne los números de talleres, invitaciones,
 * soporte, suscripciones, altas y actividad. Todas son consultas agregadas sobre las tablas
 * de la plataforma (el panel trabaja en ámbito de plataforma, así que cuentan
 * los datos de todos los talleres); nada se guarda ni se calcula en la vista.
 * No es `final` para que las pruebas del estado de error puedan sustituirla.
 */
class ConsultaDeInicio
{
    public function __construct(
        private readonly CifrasDeTalleres $talleres,
        private readonly InvitacionesPendientes $pendientes,
        private readonly CifrasDeSoporte $soporte,
        private readonly CifrasDeSuscripciones $suscripciones,
        private readonly AltasPorMes $altas,
        private readonly ActividadReciente $actividad,
    ) {}

    public function resumen(CarbonImmutable $ahora): ResumenDeInicio
    {
        return new ResumenDeInicio(
            talleres: $this->talleres->calcular($ahora),
            pendientes: $this->pendientes->consultar($ahora),
            soporte: $this->soporte->calcular($ahora),
            suscripciones: $this->suscripciones->calcular(),
            altas: $this->altas->calcular($ahora),
            actividad: $this->actividad->consultar($ahora),
        );
    }
}
