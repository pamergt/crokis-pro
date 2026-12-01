<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoPedido;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lo que muestran la lista y el tablero de Pedidos: los pedidos que la
 * persona puede ver, con el estado, la fecha y la búsqueda que eligió.
 * Solo lee; todo pasa por los modelos, así que queda dentro del taller.
 */
final class ConsultaDePedidos
{
    /** Valor del filtro de fechas → texto del selector. */
    public const RANGOS = [
        'todo' => 'Todas las fechas',
        'hoy' => 'Entregas de hoy',
        'semana' => 'Esta semana',
        'mes' => 'Este mes',
        'atrasados' => 'Solo atrasados',
    ];

    /**
     * Cuántos pedidos hay en cada estado (y `todos`: los del flujo), sin
     * contar los filtros de fecha ni de búsqueda.
     *
     * @return array<string, int>
     */
    public function conteos(Usuario $usuario): array
    {
        $porEstado = Pedido::query()->visiblesPara($usuario)
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        $conteos = ['todos' => 0];

        foreach (EstadoPedido::cases() as $estado) {
            $conteos[$estado->value] = (int) ($porEstado[$estado->value] ?? 0);
        }

        foreach (EstadoPedido::flujo() as $estado) {
            $conteos['todos'] += $conteos[$estado->value];
        }

        return $conteos;
    }

    /**
     * La tabla: del más nuevo al más viejo. Pide uno más del `limite` para
     * saber si hay para «Mostrar más».
     *
     * @param  array{estado: string, rango: string, busqueda: string}  $filtros
     * @return array{filas: Collection<int, Pedido>, hayMas: bool}
     */
    public function lista(Usuario $usuario, PlazoDeEntrega $plazo, array $filtros, int $limite): array
    {
        $filas = $this->consulta($usuario, $plazo, $filtros)
            ->with(['cliente', 'items.servicio.categoria.tecnica'])
            ->orderByDesc('numero')
            ->limit($limite + 1)
            ->get();

        return ['filas' => $filas->take($limite)->values(), 'hayMas' => $filas->count() > $limite];
    }

    /**
     * Las columnas del tablero con sus tarjetas. El filtro de estado deja una
     * sola columna; `total` es lo que hay en la columna aunque se muestren menos.
     *
     * @param  array{estado: string, rango: string, busqueda: string}  $filtros
     * @return list<array{estado: EstadoPedido, total: int, pedidos: Collection<int, Pedido>}>
     */
    public function tablero(Usuario $usuario, PlazoDeEntrega $plazo, array $filtros, int $limitePorColumna): array
    {
        $totales = $this->consulta($usuario, $plazo, [...$filtros, 'estado' => 'todos'])
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        $columnas = [];

        foreach (EstadoPedido::flujo() as $estado) {
            if ($filtros['estado'] !== 'todos' && $filtros['estado'] !== $estado->value) {
                continue;
            }

            $columnas[] = [
                'estado' => $estado,
                'total' => (int) ($totales[$estado->value] ?? 0),
                'pedidos' => $this->consulta($usuario, $plazo, [...$filtros, 'estado' => $estado->value])
                    ->with(['cliente', 'items'])
                    ->orderByDesc('numero')
                    ->limit($limitePorColumna)
                    ->get(),
            ];
        }

        return $columnas;
    }

    /**
     * @param  array{estado: string, rango: string, busqueda: string}  $filtros
     * @return Builder<Pedido>
     */
    private function consulta(Usuario $usuario, PlazoDeEntrega $plazo, array $filtros): Builder
    {
        $consulta = Pedido::query()->visiblesPara($usuario);

        $estado = EstadoPedido::tryFrom($filtros['estado']);
        $estado !== null
            ? $consulta->where('estado', $estado)
            : $consulta->whereIn('estado', EstadoPedido::flujo());

        $limites = $plazo->limites();

        match ($filtros['rango']) {
            'hoy' => $consulta->whereDate('fecha_entrega', $limites['hoy']),
            'semana' => $consulta->whereBetween('fecha_entrega', $limites['semana']),
            'mes' => $consulta->whereBetween('fecha_entrega', $limites['mes']),
            'atrasados' => $consulta->whereDate('fecha_entrega', '<', $limites['hoy'])->whereIn('estado', EstadoPedido::enCurso())->whereNull('entregado_at'),
            default => null,
        };

        $this->buscar($consulta, trim($filtros['busqueda']));

        return $consulta;
    }

    /**
     * Cliente, número (PD-1042 o solo 1042) o producto.
     *
     * @param  Builder<Pedido>  $consulta
     */
    private function buscar(Builder $consulta, string $texto): void
    {
        if ($texto === '') {
            return;
        }

        $parecido = '%'.addcslashes($texto, '%_\\').'%';
        // Escribir «PD-10» o «10» busca por número; «Colegio 2» no.
        $numero = preg_match('/^(pd-?)?\s*(\d+)$/i', $texto, $coincidencia) === 1 ? $coincidencia[2] : null;

        $consulta->where(function (Builder $consulta) use ($parecido, $numero): void {
            $consulta
                ->whereIn('cliente_id', Cliente::withTrashed()->where('nombre', 'ilike', $parecido)->select('id'))
                ->orWhereHas('items', fn (Builder $items) => $items->where('descripcion', 'ilike', $parecido));

            if ($numero !== null) {
                $consulta->orWhereRaw('numero::text like ?', ["%{$numero}%"]);
            }
        });
    }
}
