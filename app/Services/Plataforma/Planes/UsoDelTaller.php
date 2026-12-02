<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\EstadoMembresia;
use App\Models\Plataforma\Taller;
use App\Services\Taller\LimitesDelPlan;
use Illuminate\Support\Facades\DB;

/**
 * Cuánto de lo que limita un plan está usando un taller hoy: personas (sin las
 * desactivadas, con las invitaciones pendientes), máquinas (la suma de sus
 * cantidades) y pedidos del mes. Lo lee la pantalla Plan y la baja al plan Gratis.
 */
final class UsoDelTaller
{
    public function __construct(private readonly LimitesDelPlan $limites) {}

    public function usuarios(Taller $taller): int
    {
        return $taller->membresias()->where('estado', '!=', EstadoMembresia::Desactivado)->count();
    }

    public function maquinas(Taller $taller): int
    {
        return (int) DB::table('produccion.maquinas')
            ->where('taller_id', $taller->getKey())
            ->whereNull('deleted_at')
            ->sum('cantidad');
    }

    public function pedidosDelMes(Taller $taller): int
    {
        return $this->limites->pedidosDelMes($taller);
    }
}
