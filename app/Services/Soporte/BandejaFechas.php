<?php

namespace App\Services\Soporte;

use Illuminate\Support\Carbon;

/**
 * Cómo se lee una fecha en el panel de soporte: relativa en la bandeja
 * («Hace 3 horas», «Ayer») y con hora en el hilo («Hoy, 8:42 AM»).
 */
final class BandejaFechas
{
    /** Hasta cuántos días atrás se cuenta en relativo; después va la fecha. */
    private const DIAS_EN_RELATIVO = 6;

    /**
     * «Hace 3 horas», «Ayer», «Hace 2 días» o, más atrás, «3 sep».
     */
    public static function relativa(Carbon $fecha, ?Carbon $ahora = null): string
    {
        $ahora ??= now();
        $dias = (int) $fecha->copy()->startOfDay()->diffInDays($ahora->copy()->startOfDay());

        if ($dias === 0) {
            $minutos = max(0, (int) $fecha->diffInMinutes($ahora));

            return match (true) {
                $minutos < 1 => 'Hace un momento',
                $minutos < 60 => 'Hace '.$minutos.' '.($minutos === 1 ? 'minuto' : 'minutos'),
                default => 'Hace '.intdiv($minutos, 60).' '.(intdiv($minutos, 60) === 1 ? 'hora' : 'horas'),
            };
        }

        return match (true) {
            $dias === 1 => 'Ayer',
            $dias <= self::DIAS_EN_RELATIVO => "Hace {$dias} días",
            default => self::fechaCorta($fecha, $ahora),
        };
    }

    /**
     * «Hoy, 8:42 AM», «Ayer, 3:12 PM» o «3 sep, 1:40 PM».
     */
    public static function conHora(Carbon $fecha, ?Carbon $ahora = null): string
    {
        $ahora ??= now();
        $dias = (int) $fecha->copy()->startOfDay()->diffInDays($ahora->copy()->startOfDay());

        $dia = match (true) {
            $dias === 0 => 'Hoy',
            $dias === 1 => 'Ayer',
            default => self::fechaCorta($fecha, $ahora),
        };

        return $dia.', '.$fecha->format('g:i A');
    }

    /**
     * Cuándo se abrió, para una línea corrida: «abierto hace 3 horas», «abierto el 3 sep».
     */
    public static function abierto(Carbon $fecha, ?Carbon $ahora = null): string
    {
        $relativa = self::relativa($fecha, $ahora);

        return 'abierto '.(ctype_digit($relativa[0]) ? 'el ' : '').mb_strtolower($relativa);
    }

    /**
     * «3 sep» y, si no es de este año, «3 sep 2025». Sin el punto que agrega la traducción.
     */
    private static function fechaCorta(Carbon $fecha, Carbon $ahora): string
    {
        $formato = $fecha->year === $ahora->year ? 'j M' : 'j M Y';

        return str_replace('.', '', $fecha->translatedFormat($formato));
    }
}
