<?php

namespace App\Enums;

use App\Services\Reportes\Agrupacion;
use App\Services\Reportes\PeriodoDeReporte;
use Carbon\CarbonImmutable;

/**
 * Los cuatro rangos del selector de Reportes. Todos terminan hoy y se
 * comparan con el periodo anterior de igual duración. El valor es el que
 * va en la URL (`?rango=`).
 */
enum RangoDeReporte: string
{
    case Dias7 = '7-dias';
    case Dias30 = '30-dias';
    case EsteMes = 'este-mes';
    case Trimestre = 'trimestre';

    public const PREDETERMINADO = self::Dias30;

    /**
     * El rango de la URL; si no existe, el de siempre.
     */
    public static function desde(?string $valor): self
    {
        return self::tryFrom((string) $valor) ?? self::PREDETERMINADO;
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Dias7 => '7 días',
            self::Dias30 => '30 días',
            self::EsteMes => 'Este mes',
            self::Trimestre => 'Trimestre',
        };
    }

    /**
     * Para completar «pedidos completados …».
     */
    public function enElTexto(): string
    {
        return match ($this) {
            self::Dias7 => 'en 7 días',
            self::Dias30 => 'en 30 días',
            self::EsteMes => 'en este mes',
            self::Trimestre => 'en el trimestre',
        };
    }

    /**
     * Cómo se agrupa la gráfica de ventas: por día (7 días y este mes), por semana (30 días) o por mes (trimestre).
     */
    public function agrupacion(): Agrupacion
    {
        return match ($this) {
            self::Dias7 => Agrupacion::DiaDeLaSemana,
            self::EsteMes => Agrupacion::DiaDelMes,
            self::Dias30 => Agrupacion::Semana,
            self::Trimestre => Agrupacion::Mes,
        };
    }

    /**
     * El periodo que cubre el rango, contando hoy: los últimos 7 o 30 días, el
     * mes en curso desde el 1 o el trimestre calendario en curso desde su primer día.
     */
    public function periodo(CarbonImmutable $hoy): PeriodoDeReporte
    {
        $hoy = $hoy->startOfDay();

        return new PeriodoDeReporte(
            match ($this) {
                self::Dias7 => $hoy->subDays(6),
                self::Dias30 => $hoy->subDays(29),
                self::EsteMes => $hoy->startOfMonth(),
                self::Trimestre => $hoy->startOfQuarter(),
            },
            $hoy,
        );
    }
}
