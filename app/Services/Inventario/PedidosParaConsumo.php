<?php

namespace App\Services\Inventario;

use App\Enums\EstadoPedido;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Los pedidos del taller entre los que se elige para un «Consumo en pedido»:
 * los registrados (sin borradores ni rechazados), el más reciente primero.
 * Solo lee los pedidos; cuáles hay y cómo cambian es cosa de Pedidos.
 */
final class PedidosParaConsumo
{
    public const MAXIMO_RESULTADOS = 6;

    public const LARGO_MAXIMO_BUSQUEDA = 80;

    /**
     * Sin texto, los más recientes. Con texto, los que coinciden con su número
     * («PD-10» o «10») o con el nombre del cliente.
     *
     * @return list<array{uuid: string, etiqueta: string}>
     */
    public function buscar(string $texto = ''): array
    {
        $texto = mb_substr(trim($texto), 0, self::LARGO_MAXIMO_BUSQUEDA);

        return $this->consulta($texto)
            ->with('cliente')
            ->orderByDesc('numero')
            ->limit(self::MAXIMO_RESULTADOS)
            ->get()
            ->map(static fn (Pedido $pedido): array => ['uuid' => $pedido->uuid, 'etiqueta' => self::etiqueta($pedido)])
            ->all();
    }

    /**
     * Un pedido por su uuid, solo si es del taller y está entre los que se pueden elegir.
     */
    public function encontrar(string $uuid): ?Pedido
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }

        return $this->consulta('')->with('cliente')->where('uuid', $uuid)->first();
    }

    /** «PD-1042 · Colegio Belén». */
    public static function etiqueta(Pedido $pedido): string
    {
        return $pedido->etiquetaNumero().' · '.$pedido->cliente->nombre;
    }

    /**
     * @return Builder<Pedido>
     */
    private function consulta(string $texto): Builder
    {
        $consulta = Pedido::query()->whereNotIn('estado', EstadoPedido::descartados());

        if ($texto === '') {
            return $consulta;
        }

        $parecido = '%'.addcslashes($texto, '%_\\').'%';
        // Escribir «PD-10» o «10» busca por número; «Colegio 2» no.
        $numero = preg_match('/^(pd-?)?\s*(\d+)$/i', $texto, $coincidencia) === 1 ? $coincidencia[2] : null;

        return $consulta->where(function (Builder $donde) use ($parecido, $numero): void {
            $donde->whereIn('cliente_id', Cliente::withTrashed()->where('nombre', 'ilike', $parecido)->select('id'));

            if ($numero !== null) {
                $donde->orWhereRaw('numero::text like ?', ["%{$numero}%"]);
            }
        });
    }
}
