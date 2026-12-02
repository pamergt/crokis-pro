<?php

namespace App\Services\Finanzas;

use App\Enums\EstadoDeCobro;
use App\Enums\EstadoPedido;
use App\Models\Finanzas\Pago;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Pedidos\PlazoDeEntrega;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Lo que muestra Finanzas: los pedidos que la persona puede cobrar o ver,
 * sus cifras y el detalle de cada uno. Solo lee. Todo pasa por los modelos
 * del taller y cada cifra sale de una consulta agregada, nunca de un
 * recorrido pedido por pedido.
 *
 * Quien tiene `finanzas.ver` ve los cobros de todo el taller; quien solo
 * tiene `finanzas.ver_propias` (Ventas), los de los pedidos que creó. Los
 * borradores y los rechazados no se cobran, así que no cuentan.
 */
class ConsultaDeCobros
{
    /** Pedidos que ofrece el selector del panel «Registrar pago». */
    private const OPCIONES_DEL_SELECTOR = 150;

    public function __construct(private readonly SaldoDePedidos $saldos) {}

    /**
     * Los pedidos cobrables que esta persona puede ver, sin cifras de cobro.
     *
     * @return Builder<Pedido>
     */
    public function pedidos(Usuario $usuario): Builder
    {
        $consulta = Pedido::query()->whereNotIn('ventas.pedidos.estado', EstadoPedido::descartados());

        if ($usuario->can('finanzas.ver')) {
            return $consulta;
        }

        return $usuario->can('finanzas.ver_propias')
            ? $consulta->where('ventas.pedidos.creado_por_id', $usuario->getKey())
            : $consulta->whereRaw('1 = 0');
    }

    /**
     * Ya se registró algún pago (vigente) en los pedidos que esta persona ve.
     */
    public function hayCobros(Usuario $usuario): bool
    {
        return Pago::query()->vigentes()
            ->whereIn('pedido_id', $this->pedidos($usuario)->select('ventas.pedidos.id'))
            ->exists();
    }

    /**
     * Las cifras del rango: lo facturado, lo cobrado, lo que falta, los
     * atrasados y cuántos pedidos hay en cada estado de cobro.
     */
    public function resumen(Usuario $usuario, RangoDeCobros $rango, PlazoDeEntrega $plazo): ResumenDeCobros
    {
        $abonado = SaldoDePedidos::ABONADO;
        $saldo = SaldoDePedidos::SALDO;
        $limiteDeAtraso = $plazo->hoy()->subDays(SaldoDePedidos::DIAS_DE_GRACIA)->toDateString();

        $fila = $this->saldos->unirCobros($this->enRango($usuario, $rango, $plazo))
            ->toBase()
            ->selectRaw(
                "count(*) as pedidos,
                coalesce(sum(ventas.pedidos.total_centavos), 0) as facturado,
                coalesce(sum({$abonado}), 0) as cobrado,
                coalesce(sum({$saldo}), 0) as por_cobrar,
                count(*) filter (where {$saldo} > 0) as con_saldo,
                count(*) filter (where {$saldo} > 0 and ventas.pedidos.fecha_entrega < ?) as atrasados,
                coalesce(sum({$saldo}) filter (where {$saldo} > 0 and ventas.pedidos.fecha_entrega < ?), 0) as atrasado,
                count(*) filter (where {$saldo} <= 0) as pagados,
                count(*) filter (where {$saldo} > 0 and {$abonado} > 0) as con_anticipo,
                count(*) filter (where {$saldo} > 0 and {$abonado} <= 0) as pendientes",
                [$limiteDeAtraso, $limiteDeAtraso],
            )
            ->first();

        return new ResumenDeCobros(
            pedidos: (int) $fila->pedidos,
            facturadoCentavos: (int) $fila->facturado,
            cobradoCentavos: (int) $fila->cobrado,
            porCobrarCentavos: (int) $fila->por_cobrar,
            conSaldo: (int) $fila->con_saldo,
            atrasados: (int) $fila->atrasados,
            atrasadoCentavos: (int) $fila->atrasado,
            porEstado: [
                EstadoDeCobro::Pendiente->value => (int) $fila->pendientes,
                EstadoDeCobro::Anticipo->value => (int) $fila->con_anticipo,
                EstadoDeCobro::Pagado->value => (int) $fila->pagados,
            ],
        );
    }

    /**
     * Lo que entró a caja en el rango: la suma de los pagos vigentes con
     * fecha de pago dentro de él, en los pedidos que la persona ve. No es lo
     * mismo que `resumen()->cobradoCentavos`, que cuenta lo abonado a los
     * pedidos que se entregan en el rango sin importar cuándo se pagó.
     */
    public function cobradoEnFechas(Usuario $usuario, RangoDeCobros $rango, PlazoDeEntrega $plazo): int
    {
        $pagos = Pago::query()->vigentes()
            ->whereIn('pedido_id', $this->pedidos($usuario)->select('ventas.pedidos.id'));
        $limites = $rango->limites($plazo->hoy());

        if ($limites !== null) {
            $pagos->whereBetween('fecha', $limites);
        }

        return (int) $pagos->sum('monto_centavos');
    }

    /**
     * La tabla: del más reciente al más viejo. Pide una fila más que el
     * `limite` para saber si hay para «Mostrar más».
     *
     * @return array{filas: list<FilaDeCobro>, hayMas: bool}
     */
    public function filas(Usuario $usuario, RangoDeCobros $rango, ?EstadoDeCobro $estado, string $busqueda, PlazoDeEntrega $plazo, int $limite): array
    {
        $consulta = $this->saldos->conSaldo($this->enRango($usuario, $rango, $plazo));

        if ($estado !== null) {
            $this->saldos->enEstado($consulta, $estado);
        }

        $this->buscar($consulta, $busqueda);

        $pedidos = $consulta
            ->with(['cliente', 'items'])
            ->orderByDesc('ventas.pedidos.fecha_entrega')
            ->orderByDesc('ventas.pedidos.numero')
            ->limit($limite + 1)
            ->get();

        return [
            'filas' => $pedidos->take($limite)
                ->map(fn (Pedido $pedido): FilaDeCobro => FilaDeCobro::de($pedido, $this->saldos->desdeFila($pedido), $plazo))
                ->values()
                ->all(),
            'hayMas' => $pedidos->count() > $limite,
        ];
    }

    /**
     * Los pedidos entre los que se elige en el panel «Registrar pago»: primero
     * los que todavía deben algo. Si el pedido ya elegido no entra en la lista,
     * se agrega al principio.
     *
     * @return list<array{uuid: string, numero: string}>
     */
    public function opcionesParaCobrar(Usuario $usuario, ?string $elegido = null): array
    {
        $pedidos = $this->saldos->conSaldo($this->pedidos($usuario))
            ->orderByRaw(SaldoDePedidos::SALDO.' > 0 desc')
            ->orderByDesc('ventas.pedidos.fecha_entrega')
            ->orderByDesc('ventas.pedidos.numero')
            ->limit(self::OPCIONES_DEL_SELECTOR)
            ->get();

        if ($elegido !== null && $pedidos->doesntContain('uuid', $elegido)) {
            $extra = $this->pedidos($usuario)->where('ventas.pedidos.uuid', $elegido)->first();
            $pedidos = $extra === null ? $pedidos : $pedidos->prepend($extra);
        }

        return $pedidos->map(static fn (Pedido $pedido): array => ['uuid' => $pedido->uuid, 'numero' => $pedido->etiquetaNumero()])->values()->all();
    }

    /**
     * El pedido con su saldo y sus pagos (también los anulados), o nulo si no
     * existe, no es de este taller o la persona no lo ve.
     */
    public function cobro(Usuario $usuario, string $uuid, PlazoDeEntrega $plazo): ?CobroDelPedido
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }

        $pedido = $this->pedidos($usuario)->with(['cliente', 'items'])->where('ventas.pedidos.uuid', $uuid)->first();

        if ($pedido === null) {
            return null;
        }

        $abonos = Pago::query()
            ->where('pedido_id', $pedido->getKey())
            ->orderBy('fecha')
            ->orderBy('id')
            ->get()
            ->map(static fn (Pago $pago): AbonoDelPedido => AbonoDelPedido::de($pago, $plazo))
            ->all();

        return CobroDelPedido::de($pedido, $this->saldos->deUnPedido($pedido), $abonos);
    }

    /**
     * Los pedidos de la persona cuya fecha de entrega cae en el rango.
     *
     * @return Builder<Pedido>
     */
    private function enRango(Usuario $usuario, RangoDeCobros $rango, PlazoDeEntrega $plazo): Builder
    {
        $consulta = $this->pedidos($usuario);
        $limites = $rango->limites($plazo->hoy());

        return $limites === null ? $consulta : $consulta->whereBetween('ventas.pedidos.fecha_entrega', $limites);
    }

    /**
     * Número de pedido (con o sin «PD-»), nombre del cliente o producto.
     *
     * @param  Builder<Pedido>  $consulta
     */
    private function buscar(Builder $consulta, string $busqueda): void
    {
        $texto = trim($busqueda);

        if ($texto === '') {
            return;
        }

        $patron = '%'.addcslashes($texto, '\\%_').'%';

        $consulta->where(function (Builder $coincide) use ($texto, $patron): void {
            $coincide->whereHas('cliente', static fn (Builder $cliente) => $cliente->where('nombre', 'ilike', $patron))
                ->orWhereHas('items', static fn (Builder $item) => $item->where('descripcion', 'ilike', $patron));

            if (preg_match('/^(?:pd-?)?(\d{1,9})$/i', $texto, $numero) === 1) {
                $coincide->orWhereRaw('ventas.pedidos.numero::text like ?', [$numero[1].'%']);
            }
        });
    }
}
