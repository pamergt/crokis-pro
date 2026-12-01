<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoPedido;
use App\Enums\EstadoTaller;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Qué tan cargado está cada taller esta semana. No tiene tabla propia: sale
 * de la producción de cada taller.
 *
 *  - Capacidad: horas por semana de sus máquinas activas (horas × unidades).
 *  - Uso: horas programadas de lunes a domingo en esas máquinas.
 *
 * Los totales cuentan solo los talleres activos con capacidad; el detalle
 * por técnica, los pedidos y las entregas tarde se calculan solo para las
 * tarjetas que se muestran. Toda consulta agrupa por taller: son las mismas
 * pocas sin importar cuántos talleres haya.
 */
final class CapacidadDeTalleres
{
    /** Horas de trabajo de un pedido típico: de ahí sale cuántos más caben. */
    public const HORAS_POR_PEDIDO = 7;

    /** Entregas tarde, en porcentaje, desde el que se marcan en rojo. */
    public const ENTREGAS_TARDE_ALTAS = 10;

    /** Cuántos días atrás miran las entregas tarde. */
    private const DIAS_DE_ENTREGAS = 30;

    public function __construct(private readonly ConsultaDeTalleres $consulta) {}

    public function panorama(string $busqueda, int $limite): PanoramaDeCapacidad
    {
        $semana = now()->startOfWeek();

        $capacidades = $this->capacidadesDeLosActivos();
        $usos = $this->usosDeLosActivos($semana);

        $conteo = ['saturado' => 0, 'ajustado' => 0, 'margen' => 0];

        foreach ($capacidades as $tallerId => $horas) {
            $conteo[SemaforoDeCapacidad::paraPorcentaje(self::porcentaje($usos[$tallerId] ?? 0, $horas))->value]++;
        }

        // Se pide uno de más para saber si quedan otros sin traerlos.
        $talleres = $this->consulta->coincidentes($busqueda)->orderBy('created_at')->orderBy('id')->limit($limite + 1)->get();

        return new PanoramaDeCapacidad(
            horasInstaladas: (int) $capacidades->sum(),
            horasUsadas: (int) $usos->only($capacidades->keys()->all())->sum(),
            conteo: $conteo,
            tarjetas: $this->tarjetas($talleres->take($limite)->all(), $capacidades, $usos, $semana),
            hayMas: $talleres->count() > $limite,
        );
    }

    /**
     * Horas por semana de las máquinas activas de cada taller activo.
     *
     * @return Collection<int, int> Id del taller → horas.
     */
    private function capacidadesDeLosActivos(): Collection
    {
        return $this->maquinasActivas()
            ->groupBy('m.taller_id')
            ->selectRaw('m.taller_id, sum(coalesce(m.horas_por_semana, 0) * m.cantidad) as horas')
            ->pluck('horas', 'taller_id')
            ->map(static fn (mixed $horas): int => (int) $horas)
            ->filter(static fn (int $horas): bool => $horas > 0);
    }

    /**
     * Horas programadas esta semana en las máquinas activas de cada taller activo.
     *
     * @return Collection<int, int> Id del taller → horas.
     */
    private function usosDeLosActivos(CarbonInterface $semana): Collection
    {
        return $this->programacionesDeLaSemana($semana)
            ->groupBy('p.taller_id')
            ->selectRaw('p.taller_id, sum(p.horas) as horas')
            ->pluck('horas', 'taller_id')
            ->map(static fn (mixed $horas): int => (int) $horas);
    }

    /**
     * @param  list<Taller>  $talleres
     * @param  Collection<int, int>  $capacidades
     * @param  Collection<int, int>  $usos
     * @return list<TarjetaDeCapacidad>
     */
    private function tarjetas(array $talleres, Collection $capacidades, Collection $usos, CarbonInterface $semana): array
    {
        $conCapacidad = collect($talleres)
            ->filter(static fn (Taller $taller): bool => $taller->estado === EstadoTaller::Activo && $capacidades->has($taller->getKey()))
            ->map(static fn (Taller $taller): int => $taller->getKey())
            ->values()
            ->all();

        $tecnicas = $this->tecnicasDe($conCapacidad, $semana);
        $pedidos = $this->pedidosDelMes($conCapacidad);
        $tarde = $this->entregasTarde($conCapacidad);

        return array_map(function (Taller $taller) use ($capacidades, $usos, $tecnicas, $pedidos, $tarde): TarjetaDeCapacidad {
            $id = $taller->getKey();
            $base = [
                'uuid' => $taller->uuid,
                'nombre' => $taller->nombre,
                'ubicacion' => FormatoDeTaller::ubicacion($taller->departamento, $taller->municipio_zona),
                'iniciales' => $taller->iniciales(),
                'estado' => $taller->estado,
            ];

            if ($taller->estado !== EstadoTaller::Activo || ! $capacidades->has($id)) {
                return new TarjetaDeCapacidad(...$base, nota: self::notaSinDatos($taller));
            }

            $capacidad = $capacidades[$id];
            $usadas = $usos[$id] ?? 0;
            $porcentaje = self::porcentaje($usadas, $capacidad);

            return new TarjetaDeCapacidad(
                ...$base,
                semaforo: SemaforoDeCapacidad::paraPorcentaje($porcentaje),
                porcentaje: $porcentaje,
                horasUsadas: $usadas,
                horasDeCapacidad: $capacidad,
                pedidosCaben: intdiv(max(0, $capacidad - $usadas), self::HORAS_POR_PEDIDO),
                pedidosDelMes: $pedidos[$id] ?? 0,
                entregasTarde: $tarde[$id] ?? 0,
                tecnicas: $tecnicas[$id] ?? [],
            );
        }, $talleres);
    }

    private static function notaSinDatos(Taller $taller): string
    {
        return match ($taller->estado) {
            EstadoTaller::Suspendido => 'Taller suspendido: no hay producción que medir.',
            EstadoTaller::Pendiente => 'Todavía no activa su cuenta, así que no hay datos de producción.',
            EstadoTaller::Activo => 'Sin capacidad declarada todavía.',
        };
    }

    private static function porcentaje(int $usadas, int $capacidad): int
    {
        return $capacidad > 0 ? (int) round($usadas / $capacidad * 100) : 0;
    }

    /**
     * Capacidad y uso de la semana por técnica, de mayor a menor capacidad.
     *
     * @param  list<int>  $tallerIds
     * @return array<int, list<UsoDeTecnica>> Id del taller → técnicas.
     */
    private function tecnicasDe(array $tallerIds, CarbonInterface $semana): array
    {
        if ($tallerIds === []) {
            return [];
        }

        $capacidades = $this->maquinasActivas()
            ->whereIn('m.taller_id', $tallerIds)
            ->groupBy('m.taller_id', 'm.tecnica_id')
            ->selectRaw('m.taller_id, m.tecnica_id, sum(coalesce(m.horas_por_semana, 0) * m.cantidad) as horas')
            ->get();

        $usos = $this->programacionesDeLaSemana($semana)
            ->whereIn('p.taller_id', $tallerIds)
            ->groupBy('p.taller_id', 'm.tecnica_id')
            ->selectRaw('p.taller_id, m.tecnica_id, sum(p.horas) as horas')
            ->get()
            ->mapWithKeys(static fn (object $uso): array => ["{$uso->taller_id}-{$uso->tecnica_id}" => (int) $uso->horas]);

        $nombres = Tecnica::query()->pluck('nombre', 'id');

        return $capacidades
            ->filter(static fn (object $fila): bool => (int) $fila->horas > 0)
            ->sort(static fn (object $a, object $b): int => [(int) $b->horas, $nombres[$a->tecnica_id]] <=> [(int) $a->horas, $nombres[$b->tecnica_id]])
            ->groupBy('taller_id')
            ->map(static fn ($filas): array => $filas->map(static fn (object $fila): UsoDeTecnica => new UsoDeTecnica(
                nombre: (string) $nombres[$fila->tecnica_id],
                horasDeCapacidad: (int) $fila->horas,
                horasUsadas: $usos["{$fila->taller_id}-{$fila->tecnica_id}"] ?? 0,
            ))->values()->all())
            ->all();
    }

    /**
     * @param  list<int>  $tallerIds
     * @return array<int, int> Id del taller → pedidos registrados este mes.
     */
    private function pedidosDelMes(array $tallerIds): array
    {
        if ($tallerIds === []) {
            return [];
        }

        $mes = now()->startOfMonth();

        return DB::table('ventas.pedidos')
            ->whereIn('taller_id', $tallerIds)
            ->whereNull('deleted_at')
            ->whereNotIn('estado', array_map(static fn (EstadoPedido $estado): string => $estado->value, EstadoPedido::descartados()))
            ->whereBetween('created_at', [$mes, $mes->copy()->endOfMonth()])
            ->groupBy('taller_id')
            ->selectRaw('taller_id, count(*) as total')
            ->pluck('total', 'taller_id')
            ->map(static fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * Porcentaje de entregas tarde de los pedidos que vencieron en el último
     * mes: llegaron después de su fecha o siguen sin entregarse.
     *
     * @param  list<int>  $tallerIds
     * @return array<int, int> Id del taller → porcentaje.
     */
    private function entregasTarde(array $tallerIds): array
    {
        if ($tallerIds === []) {
            return [];
        }

        $hoy = now()->toDateString();

        return DB::table('ventas.pedidos')
            ->whereIn('taller_id', $tallerIds)
            ->whereNull('deleted_at')
            ->whereNotIn('estado', array_map(static fn (EstadoPedido $estado): string => $estado->value, EstadoPedido::descartados()))
            ->whereBetween('fecha_entrega', [now()->subDays(self::DIAS_DE_ENTREGAS)->toDateString(), $hoy])
            ->groupBy('taller_id')
            ->selectRaw(
                'taller_id, count(*) as total, count(*) filter (where '
                .'(entregado_at is not null and (entregado_at at time zone ?)::date > fecha_entrega) '
                .'or (entregado_at is null and fecha_entrega < ?)) as tarde',
                [config('app.timezone'), $hoy],
            )
            ->get()
            ->mapWithKeys(static fn (object $fila): array => [(int) $fila->taller_id => self::porcentaje((int) $fila->tarde, (int) $fila->total)])
            ->all();
    }

    /**
     * Máquinas que hoy suman capacidad (activas y no eliminadas) de talleres activos.
     */
    private function maquinasActivas(): Builder
    {
        return DB::table('produccion.maquinas as m')
            ->join('plataforma.talleres as t', 't.id', '=', 'm.taller_id')
            ->where('t.estado', EstadoTaller::Activo->value)
            ->whereNull('t.deleted_at')
            ->whereNull('m.deleted_at')
            ->where('m.activa', true);
    }

    /**
     * Horas programadas de lunes a domingo en esas mismas máquinas.
     */
    private function programacionesDeLaSemana(CarbonInterface $semana): Builder
    {
        return DB::table('produccion.programaciones as p')
            ->join('produccion.maquinas as m', 'm.id', '=', 'p.maquina_id')
            ->join('plataforma.talleres as t', 't.id', '=', 'p.taller_id')
            ->where('t.estado', EstadoTaller::Activo->value)
            ->whereNull('t.deleted_at')
            ->whereNull('m.deleted_at')
            ->where('m.activa', true)
            ->whereBetween('p.fecha', [$semana->toDateString(), $semana->copy()->endOfWeek()->toDateString()]);
    }
}
