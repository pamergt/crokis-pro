<?php

namespace App\Services\Clientes;

use App\Enums\EstadoPedido;
use App\Models\Finanzas\Pago;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * La lista de clientes del taller con lo que se deriva de sus pedidos:
 * cuántos tiene, cuánto ha gastado, su saldo y el último. Todo sale de una
 * sola consulta (sin N+1) y calculado en la base, para poder ordenar por ello.
 *
 * Lo que se cuenta son los pedidos registrados: sin borradores ni rechazados.
 * Saldo pendiente = total de esos pedidos − sus pagos no anulados.
 */
final class CarteraDeClientes
{
    public const ORDEN_PREDETERMINADO = 'reciente';

    /** Órdenes del selector. «gastado» enseña cuánto gastó cada uno: pide ver montos. */
    public const ORDENES = [
        'reciente' => 'Pedido más reciente',
        'gastado' => 'Más han gastado',
        'pedidos' => 'Más pedidos',
        'nombre' => 'Nombre A–Z',
    ];

    public const ORDEN_CON_MONTOS = 'gastado';

    public const LARGO_MAXIMO_BUSQUEDA = 80;

    public function __construct(
        private readonly VisibilidadDeMontos $visibilidad,
        private readonly ContextoTaller $contexto,
    ) {}

    /**
     * @param  string  $busqueda  nombre, contacto, teléfono o correo, sin distinguir mayúsculas
     * @param  string  $orden  una clave de ORDENES; una desconocida o sin permiso cae al predeterminado
     */
    public function listar(Usuario $actor, string $busqueda = '', string $orden = self::ORDEN_PREDETERMINADO, int $limite = 50): PaginaDeClientes
    {
        $montos = $this->visibilidad->montos($actor);
        $orden = self::ordenValido($orden, $montos);

        $consulta = $this->conDerivados($actor);
        $this->buscar($consulta, $busqueda);
        $this->ordenar($consulta, $orden);

        // Se pide uno de más para saber si hay otra página.
        $filas = $consulta->limit($limite + 1)->get();
        $hayMas = $filas->count() > $limite;
        $etiquetas = $this->etiquetas();

        return new PaginaDeClientes(
            $filas->take($limite)->map(fn (Cliente $fila): ResumenDeCliente => $this->resumir($fila, $etiquetas))->values()->all(),
            $hayMas,
        );
    }

    /**
     * Un solo cliente con sus derivados.
     */
    public function resumenDe(Usuario $actor, Cliente $cliente): ResumenDeCliente
    {
        $fila = $this->conDerivados($actor, $cliente->getKey())->whereKey($cliente->getKey())->firstOrFail();

        return $this->resumir($fila, $this->etiquetas());
    }

    /**
     * Para el encabezado: cuántos clientes hay y, si la persona ve montos, cuánto se les ha facturado.
     *
     * @return array{clientes: int, facturadoCentavos: int|null}
     */
    public function totales(Usuario $actor): array
    {
        return [
            'clientes' => Cliente::query()->count(),
            'facturadoCentavos' => $this->visibilidad->montos($actor)
                ? (int) Pedido::query()->whereNotIn('estado', EstadoPedido::descartados())->sum('total_centavos')
                : null,
        ];
    }

    public static function ordenValido(string $orden, bool $conMontos): string
    {
        if (! array_key_exists($orden, self::ORDENES) || (! $conMontos && $orden === self::ORDEN_CON_MONTOS)) {
            return self::ORDEN_PREDETERMINADO;
        }

        return $orden;
    }

    /**
     * Clientes con sus pedidos, su último pedido y, si la persona lo ve, el
     * total gastado y el saldo, unidos como columnas calculadas.
     *
     * @return Builder<Cliente>
     */
    private function conDerivados(Usuario $actor, ?int $clienteId = null): Builder
    {
        $descartados = EstadoPedido::descartados();

        $resumen = Pedido::query()->select('ventas.pedidos.cliente_id')
            ->selectRaw('count(*) as pedidos, sum(ventas.pedidos.total_centavos) as total_centavos')
            ->whereNotIn('ventas.pedidos.estado', $descartados)
            ->when($clienteId !== null, static fn (Builder $q) => $q->where('ventas.pedidos.cliente_id', $clienteId))
            ->groupBy('ventas.pedidos.cliente_id');

        $ultimo = Pedido::query()
            ->selectRaw('distinct on (ventas.pedidos.cliente_id) ventas.pedidos.cliente_id, ventas.pedidos.created_at, ventas.pedidos.fecha_entrega, ventas.pedidos.estado')
            ->whereNotIn('ventas.pedidos.estado', $descartados)
            ->when($clienteId !== null, static fn (Builder $q) => $q->where('ventas.pedidos.cliente_id', $clienteId))
            ->orderBy('ventas.pedidos.cliente_id')->orderByDesc('ventas.pedidos.created_at')->orderByDesc('ventas.pedidos.id');

        $consulta = Cliente::query()
            ->select('ventas.clientes.*')
            ->selectRaw('coalesce(resumen.pedidos, 0) as pedidos_total')
            ->selectRaw('ultimo.fecha_entrega as ultimo_entrega, ultimo.estado as ultimo_estado')
            ->leftJoinSub($resumen, 'resumen', 'resumen.cliente_id', '=', 'ventas.clientes.id')
            ->leftJoinSub($ultimo, 'ultimo', 'ultimo.cliente_id', '=', 'ventas.clientes.id');

        if ($this->visibilidad->montos($actor)) {
            $consulta->selectRaw('coalesce(resumen.total_centavos, 0) as total_centavos');
        }

        if (($alcance = $this->visibilidad->saldos($actor)) !== null) {
            $consulta
                ->selectRaw('coalesce(saldos.saldo_centavos, 0) as saldo_centavos')
                ->leftJoinSub($this->saldos($actor, $alcance, $clienteId), 'saldos', 'saldos.cliente_id', '=', 'ventas.clientes.id');
        }

        return $consulta;
    }

    /**
     * Saldo por cliente: lo registrado menos lo cobrado (pagos no anulados).
     * Con `finanzas.ver_propias` cuenta solo los pedidos que creó quien consulta.
     *
     * @return Builder<Pedido>
     */
    private function saldos(Usuario $actor, string $alcance, ?int $clienteId): Builder
    {
        $cobrado = Pago::query()->select('finanzas.pagos.pedido_id')
            ->selectRaw('sum(finanzas.pagos.monto_centavos) as cobrado')
            ->whereNull('finanzas.pagos.anulado_at')
            ->groupBy('finanzas.pagos.pedido_id');

        return Pedido::query()->select('ventas.pedidos.cliente_id')
            ->selectRaw('sum(ventas.pedidos.total_centavos) - coalesce(sum(cobros.cobrado), 0) as saldo_centavos')
            ->leftJoinSub($cobrado, 'cobros', 'cobros.pedido_id', '=', 'ventas.pedidos.id')
            ->whereNotIn('ventas.pedidos.estado', EstadoPedido::descartados())
            ->when($alcance === VisibilidadDeMontos::SALDO_DE_LOS_PROPIOS, static fn (Builder $q) => $q->where('ventas.pedidos.creado_por_id', $actor->getKey()))
            ->when($clienteId !== null, static fn (Builder $q) => $q->where('ventas.pedidos.cliente_id', $clienteId))
            ->groupBy('ventas.pedidos.cliente_id');
    }

    /**
     * @param  Builder<Cliente>  $consulta
     */
    private function buscar(Builder $consulta, string $busqueda): void
    {
        $termino = mb_substr(trim($busqueda), 0, self::LARGO_MAXIMO_BUSQUEDA);

        if ($termino === '') {
            return;
        }

        $patron = '%'.addcslashes($termino, '\\%_').'%';
        // «55482210» también encuentra «5548 2210».
        $digitos = (string) preg_replace('/\D/', '', $termino);

        $consulta->where(function (Builder $donde) use ($patron, $digitos): void {
            $donde->where('ventas.clientes.nombre', 'ilike', $patron)
                ->orWhere('ventas.clientes.contacto', 'ilike', $patron)
                ->orWhere('ventas.clientes.telefono', 'ilike', $patron)
                ->orWhere('ventas.clientes.correo', 'ilike', $patron);

            if ($digitos !== '') {
                $donde->orWhereRaw("replace(ventas.clientes.telefono, ' ', '') like ?", ['%'.$digitos.'%']);
            }
        });
    }

    /**
     * @param  Builder<Cliente>  $consulta
     */
    private function ordenar(Builder $consulta, string $orden): void
    {
        // Nombre sin mayúsculas ni tildes: la base usa la colación C, que pondría «Álvaro» después de «Zeta».
        $porNombre = "lower(translate(ventas.clientes.nombre, 'ÁÉÍÓÚÜáéíóúü', 'AEIOUUaeiouu'))";

        match ($orden) {
            'gastado' => $consulta->orderByRaw('coalesce(resumen.total_centavos, 0) desc'),
            'pedidos' => $consulta->orderByRaw('coalesce(resumen.pedidos, 0) desc'),
            'nombre' => null,
            default => $consulta->orderByRaw('ultimo.created_at desc nulls last'),
        };

        $consulta->orderByRaw($porNombre)->orderBy('ventas.clientes.id');
    }

    private function resumir(Cliente $fila, EtiquetasDeEntrega $etiquetas): ResumenDeCliente
    {
        $atributos = $fila->getAttributes();
        $entrega = $atributos['ultimo_entrega'] ?? null;

        $ultimo = null;

        if ($entrega !== null) {
            $estado = EstadoPedido::from($atributos['ultimo_estado']);
            $ultimo = $etiquetas->corta(CarbonImmutable::parse($entrega), in_array($estado, EstadoPedido::enCurso(), true));
        }

        return new ResumenDeCliente(
            $fila,
            (int) $atributos['pedidos_total'],
            isset($atributos['total_centavos']) ? (int) $atributos['total_centavos'] : null,
            isset($atributos['saldo_centavos']) ? (int) $atributos['saldo_centavos'] : null,
            $ultimo,
        );
    }

    private function etiquetas(): EtiquetasDeEntrega
    {
        $taller = $this->contexto->taller();

        return new EtiquetasDeEntrega(CarbonImmutable::now($taller?->zona_horaria ?? config('app.timezone')));
    }
}
