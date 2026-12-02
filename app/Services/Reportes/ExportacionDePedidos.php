<?php

namespace App\Services\Reportes;

use App\Models\Plataforma\Taller;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Los pedidos completados de un periodo como filas de CSV. Las filas salen
 * una a una con un cursor: el periodo puede tener miles y no se cargan juntas.
 */
final class ExportacionDePedidos
{
    /**
     * Si alguno de los pedidos del periodo se registró con IVA por separado: solo entonces
     * el archivo trae la columna «IVA (Q)», así el de un taller sin IVA sale como siempre.
     */
    public function conIva(Taller $taller, PeriodoDeReporte $periodo): bool
    {
        return ConsultaDeCompletados::delPeriodo($taller, $periodo)->where('p.iva_centavos', '>', 0)->exists();
    }

    /**
     * El «Monto (Q)» es lo que debe el cliente, con el IVA incluido; la columna «IVA (Q)»
     * dice cuánto de ese monto es IVA.
     *
     * @return list<string>
     */
    public function cabecera(bool $conMontos, bool $conIva = false): array
    {
        return [
            'Número', 'Cliente', 'Servicio', 'Técnica', 'Fecha de entrega', 'Entregado el',
            ...($conMontos ? ['Monto (Q)'] : []),
            ...($conMontos && $conIva ? ['IVA (Q)'] : []),
        ];
    }

    /**
     * Un pedido por fila, del más antiguo al más reciente.
     *
     * @return LazyCollection<int, list<string>>
     */
    public function filas(Taller $taller, PeriodoDeReporte $periodo, bool $conMontos, bool $conIva = false): LazyCollection
    {
        $zona = $taller->zona_horaria ?? config('app.timezone');

        return ConsultaDeCompletados::delPeriodo($taller, $periodo)
            ->join('ventas.clientes as cl', 'cl.id', '=', 'p.cliente_id')
            ->select('p.numero', 'cl.nombre as cliente', 'p.fecha_entrega', 'p.total_centavos', 'p.iva_centavos')
            ->selectRaw('(p.entregado_at at time zone ?)::date as entregado_el', [$zona])
            ->selectSub($this->porRenglon('coalesce(s.nombre, x.descripcion)'), 'servicios')
            ->selectSub($this->porRenglon("coalesce(t.nombre, c.nombre, '')"), 'tecnicas')
            ->orderBy('p.entregado_at')
            ->orderBy('p.id')
            ->cursor()
            ->map(static fn (object $pedido): array => [
                'PD-'.$pedido->numero,
                self::texto($pedido->cliente),
                self::texto((string) $pedido->servicios),
                self::texto((string) $pedido->tecnicas),
                self::fecha($pedido->fecha_entrega),
                self::fecha($pedido->entregado_el),
                ...($conMontos ? [number_format($pedido->total_centavos / 100, 2, '.', '')] : []),
                ...($conMontos && $conIva ? [number_format($pedido->iva_centavos / 100, 2, '.', '')] : []),
            ]);
    }

    /**
     * Nombre del archivo: pedidos-completados-30-dias-2026-12-01.csv.
     */
    public function nombreDeArchivo(string $rango, PeriodoDeReporte $periodo): string
    {
        return "pedidos-completados-{$rango}-{$periodo->fin->toDateString()}.csv";
    }

    /**
     * Subconsulta que junta, para cada pedido, el valor de `$expresion` de
     * todos sus renglones sin repetir y separados por coma.
     */
    private function porRenglon(string $expresion): Builder
    {
        return DB::table('ventas.pedido_items as x')
            ->leftJoin('catalogo.servicios as s', 's.id', '=', 'x.servicio_id')
            ->leftJoin('catalogo.categorias as c', 'c.id', '=', 's.categoria_id')
            ->leftJoin('catalogo.tecnicas as t', 't.id', '=', 'c.tecnica_id')
            ->whereColumn('x.pedido_id', 'p.id')
            ->selectRaw("string_agg(distinct nullif({$expresion}, ''), ', ')");
    }

    /**
     * Un texto escrito por personas, a salvo de que la hoja de cálculo lo
     * tome por una fórmula: si empieza con un signo de fórmula se le antepone un apóstrofo.
     */
    private static function texto(string $valor): string
    {
        return $valor !== '' && str_contains("=+-@\t\r", $valor[0]) ? "'".$valor : $valor;
    }

    /**
     * 2026-12-01 → 01/12/2026.
     */
    private static function fecha(string $fecha): string
    {
        return implode('/', array_reverse(explode('-', substr($fecha, 0, 10))));
    }
}
