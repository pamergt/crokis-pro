<?php

namespace App\Services\Produccion;

use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoPedido;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lee de la base la agenda de una semana de un taller y la deja lista para
 * dibujar: por día, por máquina, la bandeja de lo que falta asignar y la
 * carga por técnica.
 *
 * Quien ve todo el taller (`produccion.ver`) ve cada trabajo; quien solo
 * avanza sus tareas (Operario) ve únicamente las programaciones donde es el
 * responsable, y no la bandeja. Un trabajo está atrasado si su fecha ya pasó
 * sin terminar o si su pedido tiene programado algo después de su fecha de entrega.
 */
final class CalendarioDeProduccion
{
    /** Tarjetas que muestra cada parte de la bandeja. */
    private const LIMITE_DE_BANDEJA = 100;

    public function __construct(
        private readonly CargaDeProduccion $cargas,
        private readonly ProgramadorSugerencia $sugerencia,
    ) {}

    public function semana(Taller $taller, Usuario $usuario, CalendarioSemana $semana): CalendarioDeLaSemana
    {
        $hoy = CalendarioSemana::hoyDe($taller);
        $veTodo = $usuario->can('produccion.ver');

        $maquinas = $this->cargas->maquinas($taller);
        $filas = $this->trabajosDeLaSemana($taller, $usuario, $semana, $veTodo);
        $carga = new CargaDeLaSemana($semana, CalendarioHorario::de($taller), $maquinas, $filas);

        $ultimaFecha = $this->ultimaFechaPorPedido($filas);
        $porId = $maquinas->keyBy('id');
        $trabajos = $filas->map(fn (Programacion $fila): CalendarioTrabajo => $this->trabajo($fila, $porId, $usuario, $hoy, $ultimaFecha))->values();

        $pendientes = $veTodo ? $this->pendientes($taller, $carga, $hoy) : [];

        return new CalendarioDeLaSemana(
            carga: $carga,
            dias: $this->dias($carga, $trabajos),
            estaciones: $this->estaciones($carga, $trabajos),
            pendientes: $pendientes,
            tecnicas: $veTodo ? $this->cargas->porTecnica($carga, $this->horasPorAsignar($pendientes)) : [],
            trabajos: $trabajos->count(),
        );
    }

    /**
     * @return Collection<int, Programacion>
     */
    private function trabajosDeLaSemana(Taller $taller, Usuario $usuario, CalendarioSemana $semana, bool $veTodo): Collection
    {
        return Programacion::query()
            ->where('taller_id', $taller->getKey())
            ->asignadas()
            ->entre($semana->lunes, $semana->domingo())
            ->dePedidoVigente()
            ->when(! $veTodo, static fn (Builder $consulta) => $consulta->delResponsable($usuario))
            ->with(['pedido.cliente', 'pedido.items'])
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();
    }

    /**
     * La fecha más tardía programada de cada pedido de la semana, en cualquier
     * semana: con ella se sabe si el pedido termina después de su entrega.
     *
     * @param  Collection<int, Programacion>  $filas
     * @return array<int, string>
     */
    private function ultimaFechaPorPedido(Collection $filas): array
    {
        if ($filas->isEmpty()) {
            return [];
        }

        return Programacion::query()
            ->whereIn('pedido_id', $filas->pluck('pedido_id')->unique()->all())
            ->whereNotNull('fecha')
            ->groupBy('pedido_id')
            ->toBase()
            ->selectRaw('pedido_id, max(fecha) as ultima')
            ->pluck('ultima', 'pedido_id')
            ->map(static fn (mixed $fecha): string => substr((string) $fecha, 0, 10))
            ->all();
    }

    /**
     * @param  Collection<int, Maquina>  $maquinas  Por id.
     * @param  array<int, string>  $ultimaFecha
     */
    private function trabajo(Programacion $fila, Collection $maquinas, Usuario $usuario, CarbonImmutable $hoy, array $ultimaFecha): CalendarioTrabajo
    {
        $pedido = $fila->pedido;
        $maquina = $fila->maquina_id !== null ? $maquinas->get($fila->maquina_id) : null;
        $fecha = $fila->fecha !== null ? CarbonImmutable::parse($fila->fecha->toDateString(), $hoy->getTimezone()) : null;

        $pasoSuFecha = $fecha !== null && $fecha->lessThan($hoy);
        $terminaTarde = ($ultimaFecha[$pedido->getKey()] ?? '') > $pedido->fecha_entrega->toDateString();

        return new CalendarioTrabajo(
            uuid: $fila->uuid,
            pedido: $pedido->uuid,
            numero: $pedido->etiquetaNumero(),
            cliente: $pedido->cliente->nombre,
            producto: self::producto($pedido),
            horas: $fila->horas,
            tecnica: $maquina?->tecnica->nombre ?? '—',
            maquinaUuid: $maquina?->uuid,
            estacion: $maquina !== null ? ($maquina->nombre_corto ?? $maquina->nombre) : 'Sin máquina',
            maquinaDisponible: $maquina?->activa ?? false,
            fecha: $fecha,
            estado: $fila->estado,
            atrasado: ! $fila->estado->estaTerminada() && ($pasoSuFecha || $terminaTarde),
            puedeAvanzar: $fila->responsable_id === $usuario->getKey()
                && $usuario->can('produccion.avanzar_tareas')
                && $fila->estado->siguiente() !== null
                // Un trabajo pendiente solo se inicia cuando el pedido ya está en producción.
                && ($fila->estado !== EstadoDeProgramacion::Pendiente || $pedido->estado === EstadoPedido::EnProduccion),
        );
    }

    /**
     * @param  Collection<int, CalendarioTrabajo>  $trabajos
     * @return list<CalendarioDia>
     */
    private function dias(CargaDeLaSemana $carga, Collection $trabajos): array
    {
        return array_map(function (CarbonImmutable $dia) use ($carga, $trabajos): CalendarioDia {
            $delDia = $trabajos->filter(static fn (CalendarioTrabajo $trabajo): bool => $trabajo->fecha?->isSameDay($dia) ?? false)->values();

            return new CalendarioDia(
                fecha: $dia,
                capacidad: $carga->capacidadDelDia($dia),
                usadas: $carga->horasDelDia($dia),
                trabajos: $delDia->all(),
            );
        }, $carga->semana->dias());
    }

    /**
     * @param  Collection<int, CalendarioTrabajo>  $trabajos
     * @return list<CalendarioEstacion>
     */
    private function estaciones(CargaDeLaSemana $carga, Collection $trabajos): array
    {
        return $carga->maquinas->map(static fn (Maquina $maquina): CalendarioEstacion => new CalendarioEstacion(
            uuid: $maquina->uuid,
            nombre: $maquina->nombre,
            tecnica: $maquina->tecnica->nombre,
            activa: $maquina->activa,
            nota: $maquina->activa ? null : self::notaDeMantenimiento($maquina),
            capacidad: CargaDeLaSemana::capacidadDeMaquina($maquina),
            usadas: $carga->horasDeMaquina($maquina),
            trabajos: $trabajos->filter(static fn (CalendarioTrabajo $trabajo): bool => $trabajo->maquinaUuid === $maquina->uuid)->values()->all(),
        ))->all();
    }

    /**
     * La bandeja: trabajos a los que les falta máquina o día y pedidos
     * aprobados que todavía no tienen ninguno, los de entrega más cercana primero.
     *
     * @return list<CalendarioPendiente>
     */
    private function pendientes(Taller $taller, CargaDeLaSemana $carga, CarbonImmutable $hoy): array
    {
        $sinAsignar = Programacion::query()
            ->where('taller_id', $taller->getKey())
            ->sinAsignar()
            ->whereHas('pedido', static fn (Builder $pedidos) => $pedidos->whereIn('estado', Programacion::PEDIDOS_PROGRAMABLES))
            ->with(['pedido.cliente', 'pedido.items.servicio.categoria.tecnica'])
            ->orderBy('id')
            ->limit(self::LIMITE_DE_BANDEJA)
            ->get();

        $sinProgramar = Pedido::query()
            ->where('taller_id', $taller->getKey())
            ->whereIn('estado', Programacion::PEDIDOS_PROGRAMABLES)
            ->doesntHave('programaciones')
            ->with(['cliente', 'items.servicio.categoria.tecnica'])
            ->orderBy('id')
            ->limit(self::LIMITE_DE_BANDEJA)
            ->get();

        $tarjetas = collect();

        foreach ($sinAsignar as $trabajo) {
            $tarjetas->push([$trabajo->pedido, $trabajo]);
        }

        foreach ($sinProgramar as $pedido) {
            $tarjetas->push([$pedido, null]);
        }

        return $tarjetas
            ->sortBy(static fn (array $tarjeta): string => $tarjeta[0]->fecha_entrega->toDateString().'|'.str_pad((string) $tarjeta[0]->getKey(), 12, '0', STR_PAD_LEFT))
            ->map(fn (array $tarjeta): CalendarioPendiente => $this->pendiente($tarjeta[0], $tarjeta[1], $carga))
            ->values()
            ->all();
    }

    private function pendiente(Pedido $pedido, ?Programacion $trabajo, CargaDeLaSemana $carga): CalendarioPendiente
    {
        $tecnica = self::tecnicaDelPedido($pedido);
        $maquina = $this->sugerencia->maquina($carga, $tecnica?->getKey());

        return new CalendarioPendiente(
            trabajo: $trabajo?->uuid,
            pedido: $pedido->uuid,
            numero: $pedido->etiquetaNumero(),
            cliente: $pedido->cliente->nombre,
            producto: self::producto($pedido),
            horas: $trabajo?->horas,
            horasEstimadas: $trabajo === null ? self::horasEstimadas($pedido, $maquina) : null,
            tecnica: $tecnica->nombre ?? '—',
            tecnicaId: $tecnica?->getKey(),
            sugerencia: $maquina !== null ? ($maquina->nombre_corto ?? $maquina->nombre) : null,
        );
    }

    /**
     * Horas sin asignar por técnica, para la pestaña Carga.
     *
     * @param  list<CalendarioPendiente>  $pendientes
     * @return array<int, int>
     */
    private function horasPorAsignar(array $pendientes): array
    {
        $horas = [];

        foreach ($pendientes as $pendiente) {
            if ($pendiente->tecnicaId !== null && $pendiente->horas !== null) {
                $horas[$pendiente->tecnicaId] = ($horas[$pendiente->tecnicaId] ?? 0) + $pendiente->horas;
            }
        }

        return $horas;
    }

    /**
     * La técnica del primer producto del pedido que tenga una (la que hereda de su categoría).
     * El pedido debe traer cargado `items.servicio.categoria.tecnica`.
     */
    private static function tecnicaDelPedido(Pedido $pedido): ?Tecnica
    {
        foreach ($pedido->items as $item) {
            $tecnica = $item->servicio?->categoria?->tecnica;

            if ($tecnica !== null) {
                return $tecnica;
            }
        }

        return null;
    }

    /**
     * «120 camisas serigrafía, 2 tintas», y cuántos productos más trae el pedido.
     */
    private static function producto(Pedido $pedido): string
    {
        $primero = $pedido->items->first();

        if ($primero === null) {
            return 'Sin productos';
        }

        // «Playeras deportivas» baja a minúscula después de la cantidad; una sigla («DTF…») queda igual.
        $descripcion = preg_match('/^\p{Lu}\p{Ll}/u', $primero->descripcion) === 1 ? Str::lcfirst($primero->descripcion) : $primero->descripcion;
        $otros = $pedido->items->count() - 1;

        return number_format($primero->cantidad).' '.$descripcion.match (true) {
            $otros === 0 => '',
            $otros === 1 => ' y 1 producto más',
            default => " y {$otros} productos más",
        };
    }

    /**
     * Las horas que llevaría el pedido en la máquina sugerida (entre 1 y 24),
     * o nulo si no se puede estimar.
     */
    private static function horasEstimadas(Pedido $pedido, ?Maquina $maquina): ?int
    {
        $ritmo = $maquina !== null ? (int) $maquina->piezas_por_hora * $maquina->cantidad : 0;

        return $ritmo > 0 ? max(1, min(24, (int) ceil($pedido->items->sum('cantidad') / $ritmo))) : null;
    }

    /**
     * «En mantenimiento desde el 2 dic · esperando lente», la nota que muestra la máquina parada.
     */
    private static function notaDeMantenimiento(Maquina $maquina): string
    {
        $desde = $maquina->mantenimiento_desde !== null ? ' desde el '.CalendarioSemana::fechaCorta($maquina->mantenimiento_desde) : '';
        $motivo = $maquina->nota_mantenimiento !== null ? ' · '.$maquina->nota_mantenimiento : '';

        return "En mantenimiento{$desde}{$motivo}";
    }
}
