<?php

namespace App\Services\Produccion;

use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use Carbon\CarbonInterface;

/**
 * Las horas de producción que el taller tiene cada día de la semana
 * (Configuración → horario). Un día sin horas es un día cerrado: no se
 * le programa nada. Un taller sin horario cargado no tiene ningún día abierto.
 */
final readonly class CalendarioHorario
{
    /**
     * @param  array<int, int>  $horas  Día de la semana (1 = lunes … 7 = domingo) → horas.
     */
    public function __construct(private array $horas) {}

    public static function de(Taller $taller): self
    {
        return new self(
            TallerHorario::query()
                ->where('taller_id', $taller->getKey())
                ->pluck('horas_produccion', 'dia_semana')
                ->map(static fn (mixed $horas): int => (int) $horas)
                ->all(),
        );
    }

    public function horasDelDia(CarbonInterface $dia): int
    {
        return $this->horas[$dia->dayOfWeekIso] ?? 0;
    }

    public function estaAbierto(CarbonInterface $dia): bool
    {
        return $this->horasDelDia($dia) > 0;
    }

    /**
     * Horas de producción de una semana completa.
     */
    public function semanal(): int
    {
        return array_sum($this->horas);
    }
}
