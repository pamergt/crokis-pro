<?php

namespace Database\Seeders\VisonDigital;

use Carbon\CarbonImmutable;

/**
 * Cuándo se trabaja en Visón Digital: de lunes a viernes de 8 a 18 y el sábado
 * hasta el mediodía; el domingo las sucursales cierran. Mantiene los momentos de
 * la demostración dentro de ese horario para que la línea de tiempo se lea creíble.
 */
final class Calendario
{
    /** El día hábil más cercano en ese sentido (1 hacia adelante, -1 hacia atrás): el domingo cierra. */
    public static function habil(CarbonImmutable $dia, int $sentido): CarbonImmutable
    {
        return $dia->dayOfWeekIso === 7 ? $dia->addDays($sentido) : $dia;
    }

    /**
     * El momento, llevado al horario de trabajo: antes de las 8 o después de cerrar pasa a la
     * mañana del siguiente día hábil, y el domingo, al lunes.
     */
    public static function laboral(CarbonImmutable $momento, Azar $azar): CarbonImmutable
    {
        $cierre = $momento->dayOfWeekIso === 6 ? 12 : 18;

        return match (true) {
            $momento->dayOfWeekIso === 7 => $momento->addDay()->setTime(8, $azar->entre(0, 59)),
            $momento->hour < 8 => $momento->setTime(8, $azar->entre(0, 59)),
            $momento->hour >= $cierre => self::habil($momento->addDay(), 1)->setTime(8, $azar->entre(0, 59)),
            default => $momento,
        };
    }
}
