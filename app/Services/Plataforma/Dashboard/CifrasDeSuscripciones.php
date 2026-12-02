<?php

namespace App\Services\Plataforma\Dashboard;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use Illuminate\Support\Facades\DB;

/**
 * Los ingresos recurrentes y las suscripciones por plan del dashboard. El panel
 * trabaja en ámbito de plataforma: cuentan las de todos los talleres. Los
 * talleres eliminados no cuentan.
 *
 * Ingresos recurrentes mensuales (MRR): suma, sobre las suscripciones vigentes
 * al día de un plan de pago, de su precio mensual equivalente, a precio de lista
 * (`monto_centavos`, sin IVA ni cupones): el ciclo anual se divide en 12 y se
 * redondea. No entran las pruebas, las cortesías (sin cobro), las canceladas ni
 * las que tienen el pago pendiente.
 *
 * Suscripciones por plan: las vigentes que no están canceladas, cualquiera sea su estado.
 */
final class CifrasDeSuscripciones
{
    public function calcular(): IndicadoresDeSuscripciones
    {
        $filas = DB::table('plataforma.suscripciones as s')
            ->join('plataforma.planes as p', 'p.id', '=', 's.plan_id')
            ->join('plataforma.talleres as t', 't.id', '=', 's.taller_id')
            ->whereNull('t.deleted_at')
            ->where('s.vigente', true)
            ->where('s.estado', '!=', EstadoSuscripcion::Cancelada->value)
            ->groupBy('p.id', 'p.nombre', 'p.orden')
            ->orderBy('p.orden')
            ->orderBy('p.id')
            ->selectRaw(
                'p.nombre, count(*) as cantidad,
                 coalesce(sum(case
                     when s.estado = ? and s.monto_centavos > 0 and p.precio_mensual_centavos > 0 and s.ciclo = ? then s.monto_centavos
                     when s.estado = ? and s.monto_centavos > 0 and p.precio_mensual_centavos > 0 and s.ciclo = ? then round(s.monto_centavos / 12.0)
                     else 0
                 end), 0) as ingreso',
                [EstadoSuscripcion::AlDia->value, CicloDeSuscripcion::Mensual->value, EstadoSuscripcion::AlDia->value, CicloDeSuscripcion::Anual->value],
            )
            ->get();

        return new IndicadoresDeSuscripciones(
            ingresoRecurrenteCentavos: (int) $filas->sum('ingreso'),
            porPlan: $filas->map(static fn (object $fila): SuscripcionesDelPlan => new SuscripcionesDelPlan($fila->nombre, (int) $fila->cantidad))->all(),
        );
    }
}
