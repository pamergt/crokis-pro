<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoTaller;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use Carbon\CarbonInterface;

/**
 * Cómo se escriben en el panel las fechas, ubicaciones y planes de un taller.
 */
final class FormatoDeTaller
{
    /** Días sin ingresar a partir de los cuales un taller activo se considera en riesgo. */
    public const DIAS_EN_RIESGO = 14;

    /** Hasta cuántos días atrás la última actividad se cuenta en días; después, en meses. */
    private const DIAS_EN_DIAS = 60;

    /**
     * «Guatemala · zona 9»: el departamento y la zona o municipio que tenga cargados.
     */
    public static function ubicacion(?string $departamento, ?string $zona): string
    {
        $partes = array_filter([$departamento, $zona], static fn (?string $parte): bool => filled($parte));

        return $partes === [] ? 'Sin definir' : implode(' · ', $partes);
    }

    /**
     * «12 mar 2023»: el mes abreviado, sin el punto que agrega la traducción.
     */
    public static function fecha(CarbonInterface $fecha): string
    {
        return str_replace('.', '', $fecha->translatedFormat('j M Y'));
    }

    /**
     * «28 ago, 10:14 AM»: un momento del año en curso para el registro de actividad.
     */
    public static function momento(CarbonInterface $momento): string
    {
        // La hora con AM/PM sin traducir: en español Carbon la escribe «a. m.».
        return str_replace('.', '', $momento->translatedFormat('j M')).', '.$momento->format('g:i A');
    }

    /**
     * «Hace 12 minutos», «Ayer», «Hace 21 días» o «Sin ingresar».
     */
    public static function actividad(?CarbonInterface $ultima): string
    {
        if ($ultima === null) {
            return 'Sin ingresar';
        }

        $minutos = (int) abs($ultima->diffInMinutes(now()));

        return match (true) {
            $minutos < 1 => 'Ahora mismo',
            $minutos < 60 => 'Hace '.self::contar($minutos, 'minuto', 'minutos'),
            $ultima->isToday() => 'Hace '.self::contar(intdiv($minutos, 60), 'hora', 'horas'),
            $ultima->isYesterday() => 'Ayer',
            default => self::haceDias(self::diasDesde($ultima)),
        };
    }

    /**
     * Días enteros desde el último ingreso, o nulo si nunca ingresó.
     */
    public static function diasSinIngresar(?CarbonInterface $ultima): ?int
    {
        return $ultima === null ? null : self::diasDesde($ultima);
    }

    /**
     * Un taller activo que lleva dos semanas o más sin ingresar necesita acompañamiento.
     */
    public static function enRiesgo(EstadoTaller $estado, ?CarbonInterface $ultima): bool
    {
        $dias = self::diasSinIngresar($ultima);

        return $estado === EstadoTaller::Activo && $dias !== null && $dias >= self::DIAS_EN_RIESGO;
    }

    /**
     * «Plan gratis», «Crokis Pro · Taller» o, en prueba, «Crokis Pro · Taller (prueba 30 días)».
     */
    public static function plan(?Suscripcion $suscripcion): string
    {
        if ($suscripcion === null) {
            return 'Sin plan';
        }

        $nombre = self::etiquetaDePlan($suscripcion->plan);

        return $suscripcion->ciclo === 'prueba' ? "{$nombre} (prueba 30 días)" : $nombre;
    }

    public static function etiquetaDePlan(Plan $plan): string
    {
        return $plan->esGratis() ? 'Plan gratis' : $plan->nombre;
    }

    public static function contar(int $cantidad, string $singular, string $plural): string
    {
        return $cantidad.' '.($cantidad === 1 ? $singular : $plural);
    }

    private static function diasDesde(CarbonInterface $momento): int
    {
        return (int) abs($momento->copy()->startOfDay()->diffInDays(now()->startOfDay()));
    }

    private static function haceDias(int $dias): string
    {
        return $dias <= self::DIAS_EN_DIAS
            ? 'Hace '.self::contar($dias, 'día', 'días')
            : 'Hace '.self::contar(intdiv($dias, 30), 'mes', 'meses');
    }
}
