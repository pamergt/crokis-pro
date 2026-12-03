<?php

namespace Database\Seeders\VisionDigital;

use Carbon\CarbonImmutable;

/**
 * Cuándo se trabaja en cada sucursal de Visión Digital: el horario de la sucursal
 * (`DemoVisionDigitalSeeder::SUCURSALES`, clave `jornada`); el domingo cierra.
 * Mantiene los momentos de la demostración dentro de ese horario para que la
 * línea de tiempo se lea creíble.
 */
final class Calendario
{
    /** El día hábil más cercano en ese sentido (1 hacia adelante, -1 hacia atrás): el domingo cierra. */
    public static function habil(CarbonImmutable $dia, int $sentido): CarbonImmutable
    {
        return $dia->dayOfWeekIso === 7 ? $dia->addDays($sentido) : $dia;
    }

    /**
     * El momento, llevado al horario de la sucursal: antes de abrir o después de cerrar pasa a
     * la mañana del siguiente día hábil, y el domingo, al lunes.
     */
    public static function laboral(CarbonImmutable $momento, Azar $azar, Sucursal $sucursal): CarbonImmutable
    {
        [$abre, $cierra] = $sucursal->horasDeAtencion($momento->dayOfWeekIso);

        if ($momento->dayOfWeekIso !== 7 && $momento->hour >= $abre && $momento->hour < $cierra) {
            return $momento;
        }

        $dia = match (true) {
            $momento->dayOfWeekIso !== 7 && $momento->hour < $abre => $momento,
            default => self::habil($momento->addDay(), 1),
        };

        return $dia->setTime($sucursal->horasDeAtencion($dia->dayOfWeekIso)[0], $azar->entre(0, 59));
    }
}
