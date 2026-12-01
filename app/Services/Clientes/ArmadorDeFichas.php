<?php

namespace App\Services\Clientes;

use App\Enums\EstadoPedido;
use App\Models\Catalogo\Servicio;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\NotaCliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Arma la ficha de un cliente: sus números, los últimos pedidos, lo que más
 * le vende el taller y sus notas. Cada bloque es una consulta, sin importar
 * cuántos pedidos o notas tenga.
 */
final class ArmadorDeFichas
{
    /** Pedidos que enseña el historial. */
    public const PEDIDOS_EN_HISTORIAL = 5;

    /** Servicios que enseña «Lo que más te pide». */
    private const SERVICIOS_FRECUENTES = 3;

    public function __construct(
        private readonly CarteraDeClientes $cartera,
        private readonly VisibilidadDeMontos $visibilidad,
        private readonly ContextoTaller $contexto,
    ) {}

    public function para(Cliente $cliente, Usuario $actor): FichaDelCliente
    {
        $taller = $this->contexto->taller();
        $ahora = CarbonImmutable::now($taller?->zona_horaria ?? config('app.timezone'));
        $etiquetas = new EtiquetasDeEntrega($ahora);

        return new FichaDelCliente(
            $this->cartera->resumenDe($actor, $cliente),
            $this->historial($cliente, $this->visibilidad->montos($actor), $etiquetas),
            $this->loQueMasPide($cliente),
            $this->notas($cliente, $etiquetas, $ahora),
        );
    }

    /**
     * @return list<PedidoDelHistorial>
     */
    private function historial(Cliente $cliente, bool $conMontos, EtiquetasDeEntrega $etiquetas): array
    {
        $pedidos = Pedido::query()
            ->where('cliente_id', $cliente->getKey())
            ->whereNotIn('estado', EstadoPedido::descartados())
            ->with('items')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::PEDIDOS_EN_HISTORIAL)
            ->get();

        $tecnicas = $this->tecnicasDe($pedidos);

        return $pedidos->map(function (Pedido $pedido) use ($conMontos, $etiquetas, $tecnicas): PedidoDelHistorial {
            /** @var PedidoItem|null $principal */
            $principal = $pedido->items->first();

            return new PedidoDelHistorial(
                $pedido->uuid,
                $pedido->etiquetaNumero(),
                $this->producto($pedido),
                $principal === null ? '' : ($principal->tecnica_detalle ?? $tecnicas[$principal->servicio_id] ?? ''),
                $etiquetas->larga($pedido->fecha_entrega, in_array($pedido->estado, EstadoPedido::enCurso(), true) && $pedido->entregado_at === null),
                $pedido->estado,
                $conMontos ? $pedido->total_centavos : null,
            );
        })->all();
    }

    /**
     * «120 camisas cuello redondo»; con varios productos, el primero y cuántos más.
     */
    private function producto(Pedido $pedido): string
    {
        $items = $pedido->items;

        if ($items->isEmpty()) {
            return '—';
        }

        $primero = $items->first();
        $texto = $primero->cantidad.' '.self::enMinusculaInicial($primero->descripcion);

        return $items->count() === 1 ? $texto : $texto.' y '.($items->count() - 1).' más';
    }

    /**
     * «Playeras técnicas» → «playeras técnicas»; una sigla como «DTF» se respeta.
     */
    private static function enMinusculaInicial(string $texto): string
    {
        $segunda = mb_substr($texto, 1, 1);

        return $segunda !== '' && $segunda === mb_strtoupper($segunda) && $segunda !== mb_strtolower($segunda)
            ? $texto
            : mb_strtolower(mb_substr($texto, 0, 1)).mb_substr($texto, 1);
    }

    /**
     * La técnica de cada servicio de esos pedidos, cuando el renglón no la dice.
     *
     * @param  Collection<int, Pedido>  $pedidos
     * @return array<int, string> servicio_id → técnica
     */
    private function tecnicasDe(Collection $pedidos): array
    {
        $servicios = $pedidos->flatMap(static fn (Pedido $pedido) => $pedido->items->pluck('servicio_id'))->filter()->unique()->values();

        if ($servicios->isEmpty()) {
            return [];
        }

        return Servicio::withTrashed()
            ->whereIn('id', $servicios)
            ->with(['categoria' => static fn ($categorias) => $categorias->withTrashed(), 'categoria.tecnica'])
            ->get()
            ->mapWithKeys(static fn (Servicio $servicio): array => [$servicio->getKey() => $servicio->categoria?->tecnica?->nombre ?? $servicio->categoria?->nombre ?? ''])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function loQueMasPide(Cliente $cliente): array
    {
        $nombre = 'coalesce(catalogo.servicios.nombre, ventas.pedido_items.descripcion)';

        return PedidoItem::query()
            ->join('ventas.pedidos', 'ventas.pedidos.id', '=', 'ventas.pedido_items.pedido_id')
            ->leftJoin('catalogo.servicios', 'catalogo.servicios.id', '=', 'ventas.pedido_items.servicio_id')
            ->where('ventas.pedidos.cliente_id', $cliente->getKey())
            ->whereNull('ventas.pedidos.deleted_at')
            ->whereNotIn('ventas.pedidos.estado', EstadoPedido::descartados())
            ->selectRaw("{$nombre} as nombre, sum(ventas.pedido_items.cantidad) as piezas")
            ->groupByRaw($nombre)
            ->orderByDesc('piezas')->orderBy('nombre')
            ->limit(self::SERVICIOS_FRECUENTES)
            ->pluck('nombre')
            ->all();
    }

    /**
     * @return list<NotaDeLaFicha>
     */
    private function notas(Cliente $cliente, EtiquetasDeEntrega $etiquetas, CarbonImmutable $ahora): array
    {
        return $cliente->notas()->with('autor')->get()->map(static function (NotaCliente $nota) use ($etiquetas, $ahora): NotaDeLaFicha {
            $cuando = $nota->created_at->setTimezone($ahora->getTimezone());

            return new NotaDeLaFicha(
                $nota->texto,
                $nota->autor === null ? 'EQ' : Usuario::inicialesDe($nota->autor->nombre),
                ($nota->autor?->nombre ?? 'Tu equipo').' · '.($cuando->diffInMinutes($ahora) < 1 ? 'ahora' : $etiquetas->fecha($cuando)),
            );
        })->all();
    }
}
