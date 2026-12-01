<?php

namespace App\Services\Plataforma\Dashboard;

use App\Models\Plataforma\Taller;
use Carbon\CarbonImmutable;

/**
 * Cuántos talleres se crearon cada mes, para la gráfica del dashboard. Los
 * meses se cortan en la hora de la aplicación, no en la del servidor.
 */
final class AltasPorMes
{
    /** Meses de la gráfica, contando el mes en curso. */
    public const MESES = 8;

    public function calcular(CarbonImmutable $ahora): SerieDeAltas
    {
        $primero = $ahora->startOfMonth()->subMonths(self::MESES - 1);

        $altas = Taller::query()->toBase()
            ->where('created_at', '>=', $primero)
            ->selectRaw("to_char(created_at at time zone ?, 'YYYY-MM') as mes, count(*) as total", [(string) config('app.timezone')])
            ->groupBy('mes')
            ->pluck('total', 'mes');

        $meses = [];

        for ($indice = 0; $indice < self::MESES; $indice++) {
            $mes = $primero->addMonthsNoOverflow($indice);

            $meses[] = new MesDeAltas($mes, (int) ($altas[$mes->format('Y-m')] ?? 0));
        }

        return new SerieDeAltas($meses);
    }
}
