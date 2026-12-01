<?php

namespace App\Services\Taller;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoPedido;
use App\Enums\SituacionEntrega;
use App\Models\Catalogo\Servicio;
use App\Models\Finanzas\Pago;
use App\Models\Inventario\Insumo;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use App\Services\Taller\Resumen\CargaDeTecnica;
use App\Services\Taller\Resumen\CargaSemanal;
use App\Services\Taller\Resumen\EntregaProxima;
use App\Services\Taller\Resumen\IngresosDelMes;
use App\Services\Taller\Resumen\Resumen;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Calcula el resumen de Inicio: pedidos, entregas, carga de la semana,
 * ingresos y alertas del taller, limitado a lo que el rol de la persona
 * puede ver.
 *
 * Solo lee. Las consultas pasan por los modelos, así que quedan dentro del
 * taller del contexto; «hoy», la semana (de lunes a domingo) y el mes se
 * cuentan en la zona horaria del taller.
 */
final class ResumenDelTaller
{
    /** Con cualquiera de estos permisos se ve la carga de producción de la semana. */
    public const PERMISOS_DE_CARGA = ['produccion.ver', 'maquinas.ver'];

    /** Los ingresos son de todo el taller: no alcanza con ver los cobros propios. */
    public const PERMISO_DE_INGRESOS = 'finanzas.ver';

    /** Filas de «Próximos a entregar». */
    private const ENTREGAS_VISIBLES = 5;

    /** Hasta cuántos días adelante llega «Próximos a entregar». */
    private const DIAS_PROXIMOS = 7;

    /** Clientes que la alerta de atrasados menciona por nombre. */
    private const ATRASADOS_NOMBRADOS = 2;

    public function ahora(Taller $taller): CarbonImmutable
    {
        return CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'));
    }

    public function para(Taller $taller, Usuario $usuario): Resumen
    {
        $ahora = $this->ahora($taller);

        if (Pedido::query()->where('estado', '!=', EstadoPedido::Borrador)->doesntExist()) {
            return new Resumen($ahora, sinPedidos: true, avanceConfiguracion: $this->avanceDeConfiguracion($taller));
        }

        // Qué pedidos alcanza su rol se resuelve una vez; cada consulta parte de una copia.
        $pedidos = Pedido::query()->visiblesPara($usuario);

        $conteos = $this->conteosDePedidos($pedidos->clone(), $ahora);
        $entregas = $this->entregasProximas($pedidos->clone(), $ahora);
        $mockups = $this->mockupsPorAprobar($pedidos->clone(), $ahora);

        return new Resumen(
            ahora: $ahora,
            sinPedidos: false,
            pedidosActivos: (int) $conteos->activos,
            pedidosNuevos: $this->pedidosNuevos($pedidos->clone(), $ahora),
            entregasHoy: (int) $conteos->hoy,
            entregasHoyConRetraso: (int) $conteos->hoy_con_retraso,
            entregasSemana: (int) $conteos->semana,
            entregasSemanaVencidas: (int) $conteos->semana_vencidas,
            carga: $usuario->canAny(self::PERMISOS_DE_CARGA) ? $this->cargaSemanal($ahora) : null,
            ingresos: $usuario->can(self::PERMISO_DE_INGRESOS) ? $this->ingresosDelMes($ahora) : null,
            insumosPorReponer: $usuario->can('inventario.ver') ? Insumo::query()->porReponer()->get() : new Collection,
            pedidosAtrasados: (int) $conteos->atrasados,
            clientesAtrasados: array_slice(
                array_column(array_filter($entregas, static fn (EntregaProxima $entrega): bool => $entrega->dias < 0), 'cliente'),
                0,
                self::ATRASADOS_NOMBRADOS,
            ),
            mockupsPorAprobar: $mockups['cantidad'],
            diasEsperandoMockup: $mockups['dias'],
            entregas: $entregas,
        );
    }

    /**
     * Pedidos sin entregar que la persona puede ver, contados de una sola pasada.
     *
     * - `hoy_con_retraso`: se entregan hoy y su hora ya pasó.
     * - `semana_vencidas`: de esta semana, con la fecha ya pasada.
     * - `atrasados`: la fecha de entrega pasó, sea de la semana que sea.
     *
     * @param  Builder<Pedido>  $pedidos
     * @return object{activos: int, hoy: int, hoy_con_retraso: int, semana: int, semana_vencidas: int, atrasados: int}
     */
    private function conteosDePedidos(Builder $pedidos, CarbonImmutable $ahora): object
    {
        $hoy = $ahora->toDateString();
        $lunes = $this->lunesDe($ahora)->toDateString();
        $domingo = $this->lunesDe($ahora)->addDays(6)->toDateString();

        return $pedidos
            ->pendientesDeEntrega()
            ->toBase()
            ->selectRaw(
                'count(*) as activos, '
                .'count(*) filter (where fecha_entrega = ?) as hoy, '
                .'count(*) filter (where fecha_entrega = ? and hora_entrega < ?) as hoy_con_retraso, '
                .'count(*) filter (where fecha_entrega between ? and ?) as semana, '
                .'count(*) filter (where fecha_entrega >= ? and fecha_entrega < ?) as semana_vencidas, '
                .'count(*) filter (where fecha_entrega < ?) as atrasados',
                [$hoy, $hoy, $ahora->format('H:i:s'), $lunes, $domingo, $lunes, $hoy, $hoy],
            )
            ->first();
    }

    /**
     * Pedidos registrados desde el lunes, sin borradores ni rechazados.
     *
     * @param  Builder<Pedido>  $pedidos
     */
    private function pedidosNuevos(Builder $pedidos, CarbonImmutable $ahora): int
    {
        return $pedidos
            ->whereNotIn('estado', EstadoPedido::descartados())
            // Los instantes se guardan con la hora de la aplicación: se compara en esa misma zona.
            ->where('created_at', '>=', $this->lunesDe($ahora)->setTimezone(config('app.timezone')))
            ->count();
    }

    /**
     * Lo más urgente por entregar: primero lo que ya pasó su fecha y después
     * lo de hoy y los siguientes días.
     *
     * @param  Builder<Pedido>  $pedidos
     * @return list<EntregaProxima>
     */
    private function entregasProximas(Builder $pedidos, CarbonImmutable $ahora): array
    {
        return $pedidos
            ->pendientesDeEntrega()
            ->where('fecha_entrega', '<=', $ahora->addDays(self::DIAS_PROXIMOS)->toDateString())
            ->with(['cliente', 'items'])
            ->withExists(['mockups as espera_mockup' => static fn (Builder $mockups) => $mockups->esperandoAprobacion()])
            ->orderBy('fecha_entrega')
            ->orderByRaw('hora_entrega asc nulls last')
            ->orderBy('id')
            ->limit(self::ENTREGAS_VISIBLES)
            ->get()
            ->map(fn (Pedido $pedido): EntregaProxima => $this->entrega($pedido, $ahora))
            ->all();
    }

    private function entrega(Pedido $pedido, CarbonImmutable $ahora): EntregaProxima
    {
        $tieneHora = $pedido->hora_entrega !== null;
        $entrega = CarbonImmutable::parse(
            $pedido->fecha_entrega->toDateString().' '.($pedido->hora_entrega ?? '00:00:00'),
            $ahora->getTimezone(),
        );
        $dias = (int) round($ahora->startOfDay()->diffInDays($entrega->startOfDay()));
        $atrasada = $dias < 0 || ($tieneHora && $entrega->lessThan($ahora));

        return new EntregaProxima(
            cliente: $pedido->cliente->nombre,
            iniciales: $pedido->cliente->iniciales(),
            producto: $this->producto($pedido),
            entrega: $entrega,
            tieneHora: $tieneHora,
            dias: $dias,
            atrasada: $atrasada,
            situacion: SituacionEntrega::de($pedido->estado, $atrasada, (bool) $pedido->espera_mockup),
        );
    }

    /**
     * «120 camisas serigrafía, 2 tintas», y cuántos productos más trae el pedido.
     */
    private function producto(Pedido $pedido): string
    {
        $primero = $pedido->items->first();

        if ($primero === null) {
            return 'Sin productos';
        }

        // «Playeras deportivas» baja a minúscula después de la cantidad; una sigla («DTF…») queda igual.
        $descripcion = preg_match('/^\p{Lu}\p{Ll}/u', $primero->descripcion) === 1
            ? Str::lcfirst($primero->descripcion)
            : $primero->descripcion;

        $otros = $pedido->items->count() - 1;

        return number_format($primero->cantidad).' '.$descripcion.match (true) {
            $otros === 0 => '',
            $otros === 1 => ' y 1 producto más',
            default => " y {$otros} productos más",
        };
    }

    /**
     * Mockups que esperan respuesta del cliente y desde hace cuántos días espera el más viejo.
     *
     * @param  Builder<Pedido>  $pedidos
     * @return array{cantidad: int, dias: int}
     */
    private function mockupsPorAprobar(Builder $pedidos, CarbonImmutable $ahora): array
    {
        $fila = Mockup::query()
            ->esperandoAprobacion()
            ->whereIn('pedido_id', $pedidos->pendientesDeEntrega()->select('id'))
            ->toBase()
            ->selectRaw('count(*) as cantidad, min(coalesce(enviado_at, created_at)) as desde')
            ->first();

        $desde = $fila->desde !== null
            ? CarbonImmutable::parse($fila->desde)->setTimezone($ahora->getTimezone())->startOfDay()
            : $ahora;

        return [
            'cantidad' => (int) $fila->cantidad,
            'dias' => max(0, (int) round($desde->diffInDays($ahora->startOfDay()))),
        ];
    }

    /**
     * Piezas programadas de lunes a domingo contra la capacidad declarada,
     * solo para las técnicas donde el taller declaró capacidad.
     */
    private function cargaSemanal(CarbonImmutable $ahora): CargaSemanal
    {
        $capacidades = CapacidadTecnica::query()->with('tecnica')->get()->sortBy('tecnica.orden');

        if ($capacidades->isEmpty()) {
            return new CargaSemanal([]);
        }

        $programadas = $this->piezasProgramadasPorTecnica($this->lunesDe($ahora));

        return new CargaSemanal($capacidades->map(static fn (CapacidadTecnica $capacidad): CargaDeTecnica => new CargaDeTecnica(
            nombre: $capacidad->tecnica->nombre,
            programadas: (int) ($programadas[$capacidad->tecnica_id] ?? 0),
            capacidad: $capacidad->declarada_piezas_semana,
        ))->values()->all());
    }

    /**
     * Regla de «piezas programadas»: un pedido suma sus piezas a la técnica
     * de cada máquina donde tiene trabajo programado esa semana, una sola
     * vez aunque ocupe varios días. Si el producto viene del catálogo, solo
     * suma a la técnica de su categoría (un pedido de camisas serigrafiadas
     * y gorras bordadas no carga las gorras a serigrafía).
     *
     * @return array<int, numeric-string> Piezas por `tecnica_id`.
     */
    private function piezasProgramadasPorTecnica(CarbonImmutable $lunes): array
    {
        $programados = Programacion::query()
            ->join('produccion.maquinas', 'produccion.maquinas.id', '=', 'produccion.programaciones.maquina_id')
            ->whereBetween('produccion.programaciones.fecha', [$lunes->toDateString(), $lunes->addDays(6)->toDateString()])
            ->select(['produccion.programaciones.pedido_id', 'produccion.maquinas.tecnica_id'])
            ->distinct();

        return PedidoItem::query()
            ->joinSub($programados, 'programados', 'programados.pedido_id', '=', 'ventas.pedido_items.pedido_id')
            ->join('ventas.pedidos', 'ventas.pedidos.id', '=', 'ventas.pedido_items.pedido_id')
            ->leftJoin('catalogo.servicios', 'catalogo.servicios.id', '=', 'ventas.pedido_items.servicio_id')
            ->leftJoin('catalogo.categorias', 'catalogo.categorias.id', '=', 'catalogo.servicios.categoria_id')
            ->whereNull('ventas.pedidos.deleted_at')
            ->whereNotIn('ventas.pedidos.estado', EstadoPedido::descartados())
            ->where(static function (Builder $tecnica): void {
                $tecnica->whereNull('catalogo.categorias.tecnica_id')
                    ->orWhereColumn('catalogo.categorias.tecnica_id', 'programados.tecnica_id');
            })
            ->groupBy('programados.tecnica_id')
            ->toBase()
            ->selectRaw('programados.tecnica_id, sum(ventas.pedido_items.cantidad) as piezas')
            ->pluck('piezas', 'tecnica_id')
            ->all();
    }

    /**
     * Cobros no anulados con fecha en el mes en curso y en el anterior.
     */
    private function ingresosDelMes(CarbonImmutable $ahora): IngresosDelMes
    {
        $inicioDeMes = $ahora->startOfMonth();
        $inicioAnterior = $inicioDeMes->subMonthNoOverflow();

        $fila = Pago::query()
            ->vigentes()
            ->whereBetween('fecha', [$inicioAnterior->toDateString(), $ahora->endOfMonth()->toDateString()])
            ->toBase()
            ->selectRaw(
                'coalesce(sum(monto_centavos) filter (where fecha >= ?), 0) as mes, '
                .'coalesce(sum(monto_centavos) filter (where fecha < ?), 0) as anterior',
                [$inicioDeMes->toDateString(), $inicioDeMes->toDateString()],
            )
            ->first();

        return new IngresosDelMes(
            mesCentavos: (int) $fila->mes,
            mesAnteriorCentavos: (int) $fila->anterior,
            nombreMesAnterior: $inicioAnterior->translatedFormat('F'),
        );
    }

    /**
     * Cuánto lleva configurado un taller que todavía no tiene pedidos. Cinco
     * pasos de 20 % cada uno: perfil con dirección y teléfono, horario con
     * algún día abierto, al menos una máquina, al menos un servicio en el
     * catálogo y al menos otra persona en el equipo (activa o invitada).
     */
    private function avanceDeConfiguracion(Taller $taller): int
    {
        $pasos = [
            filled($taller->direccion) && filled($taller->telefono),
            TallerHorario::query()->where('abierto', true)->exists(),
            Maquina::query()->exists(),
            Servicio::query()->exists(),
            $taller->membresias()->where('estado', '!=', EstadoMembresia::Desactivado)->count() > 1,
        ];

        return intdiv(count(array_filter($pasos)) * 100, count($pasos));
    }

    private function lunesDe(CarbonImmutable $ahora): CarbonImmutable
    {
        return $ahora->startOfWeek(CarbonInterface::MONDAY);
    }
}
