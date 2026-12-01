<?php

namespace App\Services\Plataforma\Dashboard;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Models\Plataforma\Taller;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cuántos talleres y cuántas personas hay en la plataforma, para los
 * indicadores del dashboard. El panel trabaja en ámbito de plataforma: se
 * cuentan los de todos los talleres. Los talleres eliminados no cuentan.
 */
final class CifrasDeTalleres
{
    /** Un taller activo está «con uso» si entró en este plazo. */
    public const DIAS_CON_USO = 14;

    public function calcular(CarbonImmutable $ahora): IndicadoresDeTalleres
    {
        $talleres = Taller::query()->toBase()
            ->selectRaw(
                'count(*) as totales,
                 count(*) filter (where created_at >= ?) as nuevos,
                 count(*) filter (where estado = ? and ultima_actividad_at >= ?) as activos',
                [$ahora->startOfMonth(), EstadoTaller::Activo->value, $ahora->subDays(self::DIAS_CON_USO)],
            )
            ->first();

        return new IndicadoresDeTalleres(
            totales: (int) $talleres->totales,
            nuevosEsteMes: (int) $talleres->nuevos,
            activos: (int) $talleres->activos,
            usuarios: $this->usuarios(),
        );
    }

    /**
     * Personas con acceso activo a algún taller que sigue en pie.
     */
    private function usuarios(): int
    {
        return DB::table('seguridad.membresias as m')
            ->join('plataforma.talleres as t', 't.id', '=', 'm.taller_id')
            ->join('seguridad.usuarios as u', 'u.id', '=', 'm.usuario_id')
            ->whereNull('t.deleted_at')
            ->whereNull('u.deleted_at')
            ->where('m.estado', EstadoMembresia::Activo->value)
            ->where('u.estado', EstadoUsuario::Activo->value)
            ->distinct()
            ->count('m.usuario_id');
    }
}
