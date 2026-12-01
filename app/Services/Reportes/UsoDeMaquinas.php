<?php

namespace App\Services\Reportes;

use App\Models\Plataforma\Taller;
use Illuminate\Support\Facades\DB;

/**
 * Cuánto se usó cada máquina activa en el periodo: horas trabajadas (las
 * programaciones terminadas con fecha dentro del periodo) contra las horas
 * que tuvo disponibles (horas por semana × unidades × semanas del periodo).
 * Las máquinas sin horas declaradas no se pueden medir y quedan fuera.
 */
final class UsoDeMaquinas
{
    /**
     * @return list<UsoDeMaquina> De la más usada a la menos usada.
     */
    public function calcular(Taller $taller, PeriodoDeReporte $periodo): array
    {
        $trabajadas = DB::table('produccion.programaciones')
            ->where('taller_id', $taller->getKey())
            ->where('estado', 'terminada')
            ->whereNotNull('maquina_id')
            ->whereBetween('fecha', [$periodo->inicio->toDateString(), $periodo->fin->toDateString()])
            ->groupBy('maquina_id')
            ->selectRaw('maquina_id, sum(horas) as horas');

        $usos = DB::table('produccion.maquinas as m')
            ->leftJoinSub($trabajadas, 'h', 'h.maquina_id', '=', 'm.id')
            ->where('m.taller_id', $taller->getKey())
            ->whereNull('m.deleted_at')
            ->where('m.activa', true)
            ->where('m.horas_por_semana', '>', 0)
            ->select('m.nombre', 'm.horas_por_semana', 'm.cantidad')
            ->selectRaw('coalesce(h.horas, 0) as trabajadas')
            ->get()
            ->map(static fn (object $maquina): UsoDeMaquina => new UsoDeMaquina(
                $maquina->nombre,
                (int) $maquina->trabajadas,
                (int) round($maquina->horas_por_semana * $maquina->cantidad * $periodo->dias / 7),
            ))
            ->filter(static fn (UsoDeMaquina $uso): bool => $uso->horasDisponibles > 0)
            ->sortBy([
                static fn (UsoDeMaquina $a, UsoDeMaquina $b): int => $b->porcentaje() <=> $a->porcentaje(),
                static fn (UsoDeMaquina $a, UsoDeMaquina $b): int => $a->nombre <=> $b->nombre,
            ]);

        return $usos->values()->all();
    }
}
