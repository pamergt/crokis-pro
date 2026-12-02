<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Las suscripciones en curso de los talleres, para el panel: la lista con sus
 * filtros y las cifras de arriba. Todo en consultas agregadas: una por las
 * cifras y otra por la lista, con el taller y el plan ya cargados.
 */
final class ConsultaDeSuscripciones
{
    /**
     * Cifras de todas las suscripciones en curso (no dependen de los filtros).
     *
     * `ingresoMensual` suma las que están al día o con el pago pendiente; el
     * anual se divide en 12. `pagando` son las que tienen un monto que cobrar.
     *
     * @return array{total: int, alDia: int, pendiente: int, prueba: int, cancelada: int, ingresoMensual: int, pagando: int}
     */
    public function indicadores(): array
    {
        $cobrando = "estado in ('al_dia', 'pendiente')";

        $fila = $this->enCurso()->toBase()->selectRaw(
            "count(*) as total,
             count(*) filter (where estado = 'al_dia') as al_dia,
             count(*) filter (where estado = 'pendiente') as pendiente,
             count(*) filter (where estado = 'prueba') as prueba,
             count(*) filter (where estado = 'cancelada') as cancelada,
             coalesce(sum(case when {$cobrando} then case when ciclo = 'anual' then round(monto_centavos / 12.0) else monto_centavos end else 0 end), 0) as ingreso_mensual,
             count(*) filter (where monto_centavos > 0 and {$cobrando}) as pagando"
        )->first();

        return [
            'total' => (int) $fila->total,
            'alDia' => (int) $fila->al_dia,
            'pendiente' => (int) $fila->pendiente,
            'prueba' => (int) $fila->prueba,
            'cancelada' => (int) $fila->cancelada,
            'ingresoMensual' => (int) $fila->ingreso_mensual,
            'pagando' => (int) $fila->pagando,
        ];
    }

    public function total(): int
    {
        return $this->enCurso()->count();
    }

    /**
     * Solicitudes de cambio de plan que esperan que el equipo confirme el pago.
     * No son suscripciones en curso: no entran en las cifras, los filtros ni la pestaña.
     */
    public function totalDeSolicitudes(): int
    {
        return $this->solicitudesAbiertas()->count();
    }

    /**
     * Las solicitudes abiertas, la más antigua primero, con su taller, su plan,
     * quién la pidió y su factura pendiente (de ahí sale lo que debe pagar).
     *
     * @param  string  $plan  uuid del plan pedido, o vacío para todos
     * @param  string  $busqueda  parte del nombre o de la ubicación del taller
     * @return Collection<int, Suscripcion>
     */
    public function solicitudes(string $plan, string $busqueda): Collection
    {
        $texto = trim($busqueda);

        return $this->solicitudesAbiertas()
            ->with([
                'taller:id,uuid,nombre,departamento,municipio_zona',
                'plan:id,nombre',
                'solicitadaPor:id,nombre',
                'facturas' => fn ($facturas) => $facturas->where('estado', 'pendiente'),
            ])
            ->when($plan !== '', fn (Builder $consulta) => $consulta->whereIn('plan_id', Plan::query()->withTrashed()->where('uuid', $plan)->select('id')))
            ->when($texto !== '', function (Builder $consulta) use ($texto): void {
                $patron = '%'.addcslashes($texto, '\\%_').'%';

                $consulta->whereHas('taller', fn (Builder $taller) => $taller->where(
                    fn (Builder $coincide) => $coincide
                        ->where('nombre', 'ilike', $patron)
                        ->orWhere('departamento', 'ilike', $patron)
                        ->orWhere('municipio_zona', 'ilike', $patron),
                ));
            })
            ->orderBy('solicitada_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Una página de la lista: primero lo que pide atención (pago pendiente, en
     * prueba), luego lo que está al día y al final lo cancelado; dentro de cada
     * grupo, por nombre del taller.
     *
     * @param  string  $estado  `todos` o un EstadoSuscripcion
     * @param  string  $plan  uuid del plan, o vacío para todos
     * @param  string  $busqueda  parte del nombre o de la ubicación del taller
     * @return array{filas: Collection<int, Suscripcion>, hayMas: bool}
     */
    public function lista(string $estado, string $plan, string $busqueda, int $limite): array
    {
        $texto = trim($busqueda);

        $suscripciones = $this->enCurso()
            ->with(['taller:id,uuid,nombre,departamento,municipio_zona', 'plan:id,nombre'])
            ->when(EstadoSuscripcion::tryFrom($estado), fn (Builder $consulta, EstadoSuscripcion $porEstado) => $consulta->where('estado', $porEstado))
            ->when($plan !== '', fn (Builder $consulta) => $consulta->whereIn('plan_id', Plan::query()->withTrashed()->where('uuid', $plan)->select('id')))
            ->when($texto !== '', function (Builder $consulta) use ($texto): void {
                $patron = '%'.addcslashes($texto, '\\%_').'%';

                $consulta->whereHas('taller', fn (Builder $taller) => $taller->where(
                    fn (Builder $coincide) => $coincide
                        ->where('nombre', 'ilike', $patron)
                        ->orWhere('departamento', 'ilike', $patron)
                        ->orWhere('municipio_zona', 'ilike', $patron),
                ));
            })
            ->orderByRaw("case estado when 'pendiente' then 0 when 'prueba' then 1 when 'al_dia' then 2 else 3 end")
            ->orderBy(Taller::query()->withTrashed()->select('nombre')->whereColumn('plataforma.talleres.id', 'plataforma.suscripciones.taller_id'))
            ->orderBy('id')
            ->limit($limite + 1)
            ->get();

        return ['filas' => $suscripciones->take($limite), 'hayMas' => $suscripciones->count() > $limite];
    }

    /**
     * Las solicitudes abiertas de talleres que existen.
     *
     * @return Builder<Suscripcion>
     */
    private function solicitudesAbiertas(): Builder
    {
        return Suscripcion::query()->solicitudesAbiertas()->whereHas('taller', fn (Builder $taller) => $taller->withoutTrashed());
    }

    /**
     * Las vigentes de talleres que existen (un taller eliminado no cuenta).
     *
     * @return Builder<Suscripcion>
     */
    private function enCurso(): Builder
    {
        return Suscripcion::query()->vigentes()->whereHas('taller', fn (Builder $taller) => $taller->withoutTrashed());
    }
}
