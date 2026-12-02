<?php

namespace App\Services\Finanzas;

use Carbon\CarbonImmutable;

/**
 * El filtro de fechas de Finanzas. Se aplica a la fecha de entrega del
 * pedido, que es la fecha que muestra cada fila.
 */
enum RangoDeCobros: string
{
    case Mes = 'mes';
    case UltimosSieteDias = '7-dias';
    case MesPasado = 'mes-pasado';
    case Todo = 'todo';

    public const PREDETERMINADO = self::Mes;

    public function etiqueta(): string
    {
        return match ($this) {
            self::Mes => 'Este mes',
            self::UltimosSieteDias => 'Últimos 7 días',
            self::MesPasado => 'Mes pasado',
            self::Todo => 'Todo el historial',
        };
    }

    /**
     * Cómo se nombra el periodo en el título de una cifra: «Gastos del mes».
     */
    public function periodo(): string
    {
        return match ($this) {
            self::Mes => 'del mes',
            self::UltimosSieteDias => 'de los últimos 7 días',
            self::MesPasado => 'del mes pasado',
            self::Todo => 'de todo el historial',
        };
    }

    /**
     * Primer y último día del rango (inclusive), o nulo si no limita.
     *
     * @return array{string, string}|null
     */
    public function limites(CarbonImmutable $hoy): ?array
    {
        return match ($this) {
            self::Mes => [$hoy->startOfMonth()->toDateString(), $hoy->endOfMonth()->toDateString()],
            self::UltimosSieteDias => [$hoy->subDays(7)->toDateString(), $hoy->toDateString()],
            self::MesPasado => [
                $hoy->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $hoy->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            self::Todo => null,
        };
    }

    /**
     * Valor del filtro → texto del selector, en el orden del diseño.
     *
     * @return array<string, string>
     */
    public static function opciones(): array
    {
        $opciones = [];

        foreach (self::cases() as $rango) {
            $opciones[$rango->value] = $rango->etiqueta();
        }

        return $opciones;
    }
}
