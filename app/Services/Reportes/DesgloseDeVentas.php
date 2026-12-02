<?php

namespace App\Services\Reportes;

use App\Enums\EstadoPedido;
use App\Models\Plataforma\Taller;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cómo se reparte lo entregado en el periodo: por técnica, por servicio
 * y por origen del cliente. Cada una es una consulta agregada.
 */
final class DesgloseDeVentas
{
    /** Servicios que muestra el top. */
    public const TOP = 5;

    /**
     * Pedidos y monto por técnica. Cada pedido cuenta en la técnica de su
     * renglón más grande, así que los pedidos de las filas suman los completados
     * del periodo. Salen también las técnicas que el taller ofrece sin pedidos.
     *
     * @return list<FilaDeTecnica>
     */
    public function porTecnica(Taller $taller, PeriodoDeReporte $periodo, bool $conMontos): array
    {
        $vendidas = ConsultaDeCompletados::delPeriodo($taller, $periodo)
            ->leftJoin('ventas.pedido_items as i', static function (JoinClause $union): void {
                $union->on('i.pedido_id', '=', 'p.id')->whereRaw('i.id = '.ConsultaDeCompletados::renglonPrincipal());
            })
            ->leftJoin('catalogo.servicios as s', 's.id', '=', 'i.servicio_id')
            ->leftJoin('catalogo.categorias as c', 'c.id', '=', 's.categoria_id')
            ->leftJoin('catalogo.tecnicas as t', 't.id', '=', 'c.tecnica_id')
            ->selectRaw("coalesce(t.nombre, c.nombre, 'Sin técnica') as tecnica, count(*) as pedidos, coalesce(min(t.orden), 1000) as orden")
            ->when($conMontos, static fn (Builder $consulta) => $consulta->selectRaw('sum(p.total_centavos - p.iva_centavos) as ventas'))
            ->groupByRaw("coalesce(t.nombre, c.nombre, 'Sin técnica')")
            ->get();

        /** @var array<string, array{pedidos: int, ventas: ?int, orden: int}> $filas */
        $filas = [];

        // Las técnicas del catálogo del taller aparecen aunque no hayan vendido: «Sin pedidos».
        foreach ($this->ofrecidas($taller) as $oferta) {
            $filas[$oferta->nombre] = ['pedidos' => 0, 'ventas' => $conMontos ? 0 : null, 'orden' => (int) $oferta->orden];
        }

        foreach ($vendidas as $fila) {
            $filas[$fila->tecnica] = [
                'pedidos' => (int) $fila->pedidos,
                'ventas' => $conMontos ? (int) $fila->ventas : null,
                'orden' => (int) $fila->orden,
            ];
        }

        uksort($filas, static fn (string $a, string $b): int => [-$filas[$a]['pedidos'], $filas[$a]['orden'], $a] <=> [-$filas[$b]['pedidos'], $filas[$b]['orden'], $b]);

        $mayor = max([1, ...array_column($filas, 'pedidos')]);

        return array_values(array_map(
            static fn (string $nombre, array $fila): FilaDeTecnica => new FilaDeTecnica($nombre, $fila['pedidos'], $fila['ventas'], (int) round($fila['pedidos'] / $mayor * 100)),
            array_keys($filas),
            $filas,
        ));
    }

    /**
     * Los servicios que más facturaron, con sus piezas, en orden de monto.
     * Un renglón sin servicio del catálogo cuenta por su descripción.
     *
     * @return list<ServicioDelTop>
     */
    public function topDeServicios(Taller $taller, PeriodoDeReporte $periodo): array
    {
        $filas = ConsultaDeCompletados::delPeriodo($taller, $periodo)
            ->join('ventas.pedido_items as i', 'i.pedido_id', '=', 'p.id')
            ->leftJoin('catalogo.servicios as s', 's.id', '=', 'i.servicio_id')
            ->selectRaw('coalesce(s.nombre, i.descripcion) as nombre')
            ->selectRaw('sum(i.cantidad) as piezas')
            ->selectRaw('sum(i.cantidad * coalesce(i.precio_especial_centavos, i.precio_unitario_centavos)) as ventas')
            ->groupByRaw('i.servicio_id, coalesce(s.nombre, i.descripcion)')
            ->orderByDesc('ventas')
            ->orderBy('nombre')
            ->limit(self::TOP)
            ->get();

        $mayor = max(1, (int) ($filas->first()->ventas ?? 0));

        return $filas->values()->map(static fn (object $fila, int $posicion): ServicioDelTop => new ServicioDelTop(
            $posicion + 1,
            $fila->nombre,
            (int) $fila->piezas,
            (int) $fila->ventas,
            (int) round($fila->ventas / $mayor * 100),
        ))->all();
    }

    /**
     * Lo facturado a clientes que repiten (ya tenían un pedido entregado
     * antes del periodo) y a clientes nuevos, y cuántos son de cada tipo.
     */
    public function origen(Taller $taller, PeriodoDeReporte $periodo): OrigenDeVentas
    {
        $porCliente = ConsultaDeCompletados::delPeriodo($taller, $periodo)
            ->selectRaw('p.cliente_id, sum(p.total_centavos - p.iva_centavos) as ventas')
            ->selectRaw(
                '(exists (select 1 from ventas.pedidos h where h.taller_id = p.taller_id and h.cliente_id = p.cliente_id '
                .'and h.deleted_at is null and h.estado = ? and h.entregado_at < ?))::int as repite',
                [EstadoPedido::EntregadoEnTaller->value, $periodo->desde()->toIso8601String()],
            )
            ->groupBy('p.taller_id', 'p.cliente_id');

        $grupos = DB::query()
            ->fromSub($porCliente, 'c')
            ->selectRaw('repite, count(*) as clientes, sum(ventas) as ventas')
            ->groupBy('repite')
            ->get()
            ->keyBy(static fn (object $fila): int => (int) $fila->repite);

        return new OrigenDeVentas(
            repiteCentavos: (int) ($grupos[1]->ventas ?? 0),
            repiteClientes: (int) ($grupos[1]->clientes ?? 0),
            nuevoCentavos: (int) ($grupos[0]->ventas ?? 0),
            nuevoClientes: (int) ($grupos[0]->clientes ?? 0),
        );
    }

    /**
     * Las técnicas de las categorías del taller: nombre y su lugar en la lista global.
     *
     * @return Collection<int, object{nombre: string, orden: int}>
     */
    private function ofrecidas(Taller $taller): Collection
    {
        return DB::table('catalogo.categorias as c')
            ->join('catalogo.tecnicas as t', 't.id', '=', 'c.tecnica_id')
            ->where('c.taller_id', $taller->getKey())
            ->whereNull('c.deleted_at')
            ->select('t.nombre', 't.orden')
            ->distinct()
            ->get();
    }
}
