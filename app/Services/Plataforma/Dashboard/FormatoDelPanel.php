<?php

namespace App\Services\Plataforma\Dashboard;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Cómo se escriben en el dashboard del panel admin los números, los meses y
 * los momentos. Todo se lee en la hora de la aplicación (Guatemala).
 */
final class FormatoDelPanel
{
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /** Hasta cuántos días atrás un momento se escribe con el nombre del día; después, con la fecha. */
    private const DIAS_CON_NOMBRE = 6;

    /**
     * Lo que devuelve la base (texto con su zona) o un modelo, en la hora de la aplicación.
     */
    public static function instante(string|DateTimeInterface $valor): CarbonImmutable
    {
        return CarbonImmutable::parse($valor)->setTimezone((string) config('app.timezone'));
    }

    /**
     * «1 taller», «12 talleres».
     */
    public static function cantidad(int $total, string $uno, string $varios): string
    {
        return number_format($total).' '.($total === 1 ? $uno : $varios);
    }

    /**
     * «sep»: el mes abreviado, sin el punto que agrega la traducción.
     */
    public static function mesCorto(CarbonInterface $fecha): string
    {
        return self::MESES[$fecha->month - 1];
    }

    /**
     * «hoy», «hace 1 día», «hace 9 días».
     */
    public static function haceDias(int $dias): string
    {
        return match (true) {
            $dias <= 0 => 'hoy',
            $dias === 1 => 'hace 1 día',
            default => "hace {$dias} días",
        };
    }

    /**
     * «35 min», «4 h», «2 d»: un lapso corto para una cifra grande.
     */
    public static function duracion(int $minutos): string
    {
        return match (true) {
            $minutos < 60 => max(1, $minutos).' min',
            $minutos < 48 * 60 => (string) round($minutos / 60).' h',
            default => round($minutos / (24 * 60)).' d',
        };
    }

    /**
     * Cuándo pasó algo: «Hace 40 minutos», «Hace 2 horas», «Ayer, 4:20 PM»,
     * «Martes, 8:00 AM» o, pasada la semana, «28 ago, 10:14 AM».
     */
    public static function momento(CarbonInterface $momento, CarbonInterface $ahora): string
    {
        $zona = (string) config('app.timezone');
        $momento = CarbonImmutable::instance($momento)->setTimezone($zona);
        $ahora = CarbonImmutable::instance($ahora)->setTimezone($zona);
        $hora = $momento->format('g:i A');

        if ($momento->isSameDay($ahora)) {
            $minutos = max(0, (int) $momento->diffInMinutes($ahora));

            return match (true) {
                $minutos < 1 => 'Ahora mismo',
                $minutos < 60 => 'Hace '.self::cantidad($minutos, 'minuto', 'minutos'),
                default => 'Hace '.self::cantidad(intdiv($minutos, 60), 'hora', 'horas'),
            };
        }

        return match (true) {
            $momento->isSameDay($ahora->subDay()) => "Ayer, {$hora}",
            $momento->startOfDay()->diffInDays($ahora->startOfDay()) <= self::DIAS_CON_NOMBRE => ucfirst($momento->translatedFormat('l')).", {$hora}",
            default => $momento->day.' '.self::mesCorto($momento).", {$hora}",
        };
    }
}
