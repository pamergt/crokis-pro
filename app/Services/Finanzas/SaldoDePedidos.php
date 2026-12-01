<?php

namespace App\Services\Finanzas;

use App\Enums\EstadoDeCobro;
use App\Models\Finanzas\Pago;
use App\Models\Ventas\Pedido;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lo abonado, el saldo y el estado de cobro de los pedidos. Es la única
 * fuente de esas cifras: Finanzas la usa para sus listas y totales, y
 * cualquier otro módulo (cartera de un cliente, detalle de un pedido…) puede
 * pedírsela.
 *
 *   - `deUnPedido()` y `deVarios()`: el saldo de pedidos ya cargados, con una
 *     sola consulta agregada.
 *   - `conSaldo()`: a una consulta de pedidos le agrega las columnas
 *     `abonado_centavos`, `saldo_centavos` y `abonos`; `desdeFila()` las lee.
 *   - `unirCobros()` y las constantes `ABONADO` y `SALDO`: para filtrar o
 *     sumar en SQL sin traer filas (la consulta debe haber pasado por
 *     `unirCobros()` o `conSaldo()`).
 *
 * Reglas: abonado = el menor entre el total y la suma de los pagos no
 * anulados; saldo = total − abonado; un pedido «borrador» o «rechazado» no
 * se cobra (quien consulta los excluye).
 */
final class SaldoDePedidos
{
    /** Cuántos días después de la entrega un saldo pendiente cuenta como atrasado. */
    public const DIAS_DE_GRACIA = 3;

    /** Expresión SQL: lo abonado de cada pedido (sin pasar del total). */
    public const ABONADO = 'least(ventas.pedidos.total_centavos, coalesce(cobros.pagado_centavos, 0))';

    /** Expresión SQL: lo que falta por cobrar de cada pedido. */
    public const SALDO = 'ventas.pedidos.total_centavos - least(ventas.pedidos.total_centavos, coalesce(cobros.pagado_centavos, 0))';

    public function deUnPedido(Pedido $pedido): SaldoDePedido
    {
        return $this->deVarios([$pedido])[$pedido->getKey()];
    }

    /**
     * @param  iterable<Pedido>  $pedidos
     * @return array<int, SaldoDePedido> Id del pedido → su saldo.
     */
    public function deVarios(iterable $pedidos): array
    {
        $totales = [];

        foreach ($pedidos as $pedido) {
            $totales[$pedido->getKey()] = $pedido->total_centavos;
        }

        if ($totales === []) {
            return [];
        }

        $cobros = Pago::query()->vigentes()
            ->whereIn('pedido_id', array_keys($totales))
            ->toBase()
            ->groupBy('pedido_id')
            ->selectRaw('pedido_id, sum(monto_centavos) as pagado_centavos, count(*) as abonos')
            ->get()
            ->keyBy('pedido_id');

        $saldos = [];

        foreach ($totales as $id => $total) {
            $cobro = $cobros->get($id);
            $saldos[$id] = SaldoDePedido::de($total, (int) ($cobro->pagado_centavos ?? 0), (int) ($cobro->abonos ?? 0));
        }

        return $saldos;
    }

    /**
     * Agrega a los pedidos sus tres cifras de cobro, para leerlas con `desdeFila()`.
     *
     * @param  Builder<Pedido>  $pedidos
     * @return Builder<Pedido>
     */
    public function conSaldo(Builder $pedidos): Builder
    {
        return $this->unirCobros($pedidos)
            ->select('ventas.pedidos.*')
            ->selectRaw(self::ABONADO.' as abonado_centavos')
            ->selectRaw(self::SALDO.' as saldo_centavos')
            ->selectRaw('coalesce(cobros.abonos, 0) as abonos');
    }

    /**
     * El saldo de un pedido que salió de una consulta con `conSaldo()`.
     */
    public function desdeFila(Pedido $pedido): SaldoDePedido
    {
        return SaldoDePedido::de($pedido->total_centavos, (int) $pedido->getAttribute('abonado_centavos'), (int) $pedido->getAttribute('abonos'));
    }

    /**
     * Une a los pedidos lo cobrado de cada uno (pagos no anulados), para
     * usar `ABONADO` y `SALDO` en la consulta.
     *
     * @param  Builder<Pedido>  $pedidos
     * @return Builder<Pedido>
     */
    public function unirCobros(Builder $pedidos): Builder
    {
        $cobros = Pago::query()->vigentes()
            ->toBase()
            ->groupBy('pedido_id')
            ->selectRaw('pedido_id, sum(monto_centavos) as pagado_centavos, count(*) as abonos');

        return $pedidos->leftJoinSub($cobros, 'cobros', 'cobros.pedido_id', '=', 'ventas.pedidos.id');
    }

    /**
     * Deja solo los pedidos en ese estado de cobro (la consulta debe haber
     * pasado por `unirCobros()` o `conSaldo()`).
     *
     * @param  Builder<Pedido>  $pedidos
     * @return Builder<Pedido>
     */
    public function enEstado(Builder $pedidos, EstadoDeCobro $estado): Builder
    {
        return match ($estado) {
            EstadoDeCobro::Pagado => $pedidos->whereRaw(self::SALDO.' <= 0'),
            EstadoDeCobro::Anticipo => $pedidos->whereRaw(self::SALDO.' > 0')->whereRaw(self::ABONADO.' > 0'),
            EstadoDeCobro::Pendiente => $pedidos->whereRaw(self::SALDO.' > 0')->whereRaw(self::ABONADO.' <= 0'),
        };
    }
}
