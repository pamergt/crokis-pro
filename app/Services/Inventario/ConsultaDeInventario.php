<?php

namespace App\Services\Inventario;

use App\Enums\CategoriaDeInsumo;
use App\Enums\EstadoDeInsumo;
use App\Models\Inventario\Insumo;
use Illuminate\Support\Str;

/**
 * Lo que se lee del inventario del taller actual. El ámbito del taller lo
 * pone el modelo; acá solo se consulta, nada cambia.
 *
 * El inventario de un taller son decenas o pocos cientos de filas, así que
 * se leen de una vez (una sola consulta) y los conteos, el valor y los
 * filtros se calculan sobre ellas.
 */
final class ConsultaDeInventario
{
    public const TODOS = 'todos';

    public const TODAS = 'todas';

    public const LARGO_MAXIMO_BUSQUEDA = 80;

    /**
     * Para el encabezado: cuántos insumos hay y cuánto valen. El valor es la suma
     * de lo que vale cada uno (existencia × costo, redondeado), como en la lista.
     *
     * @return array{insumos: int, valorCentavos: int}
     */
    public function totales(): array
    {
        $totales = Insumo::query()
            ->selectRaw('count(*) as insumos, coalesce(sum(round(existencia * costo_unitario_centavos)), 0) as valor')
            ->toBase()
            ->first();

        return ['insumos' => (int) $totales->insumos, 'valorCentavos' => (int) $totales->valor];
    }

    /**
     * @param  string  $estado  «todos» o un valor de EstadoDeInsumo; otra cosa cuenta como «todos»
     * @param  string  $categoria  «todas» o un valor de CategoriaDeInsumo; otra cosa cuenta como «todas»
     * @param  string  $busqueda  nombre, categoría o proveedor, sin distinguir mayúsculas ni tildes
     */
    public function panorama(string $estado = self::TODOS, string $categoria = self::TODAS, string $busqueda = ''): PanoramaDeInventario
    {
        $todas = $this->filas();

        $conteos = [self::TODOS => count($todas), 'ok' => 0, 'bajo' => 0, 'agotado' => 0];
        $valor = 0;

        foreach ($todas as $fila) {
            $conteos[$fila->estado->value]++;
            $valor += $fila->valorCentavos;
        }

        $alertas = array_values(array_filter(
            $todas,
            static fn (FilaDeInsumo $fila): bool => $fila->estado !== EstadoDeInsumo::Ok && $fila->insumo->avisar_reorden,
        ));
        usort($alertas, static fn (FilaDeInsumo $a, FilaDeInsumo $b): int => self::escasez($a) <=> self::escasez($b));

        $estado = EstadoDeInsumo::tryFrom($estado);
        $categoria = CategoriaDeInsumo::tryFrom($categoria);
        $termino = self::plegar(mb_substr(trim($busqueda), 0, self::LARGO_MAXIMO_BUSQUEDA));

        $filas = array_values(array_filter($todas, static fn (FilaDeInsumo $fila): bool => ($estado === null || $fila->estado === $estado)
            && ($categoria === null || $fila->insumo->categoria === $categoria->value)
            && ($termino === '' || str_contains(self::plegar($fila->insumo->nombre.' '.$fila->insumo->categoriaDeInsumo()->etiqueta().' '.$fila->insumo->proveedor), $termino))));

        return new PanoramaDeInventario(
            insumos: count($todas),
            valorCentavos: $valor,
            conteos: $conteos,
            alertas: $alertas,
            filas: $filas,
            primerInsumo: ($alertas[0] ?? $todas[0] ?? null)?->insumo->uuid,
        );
    }

    /**
     * Todos los insumos, para elegir uno: en el orden de la lista.
     *
     * @return list<Insumo>
     */
    public function insumos(): array
    {
        return array_map(static fn (FilaDeInsumo $fila): Insumo => $fila->insumo, $this->filas());
    }

    /**
     * Los últimos movimientos de un insumo, el más reciente primero.
     *
     * @return list<FilaDeMovimiento>
     */
    public function ultimosMovimientos(Insumo $insumo, int $limite = 4): array
    {
        return $insumo->movimientos()
            ->with(['usuario', 'pedido'])
            ->orderByDesc('ocurrido_at')
            ->orderByDesc('id')
            ->limit($limite)
            ->get()
            ->map(static fn ($movimiento): FilaDeMovimiento => new FilaDeMovimiento($movimiento, $insumo->unidad))
            ->all();
    }

    /**
     * @return list<FilaDeInsumo> por categoría (en el orden del selector) y nombre
     */
    private function filas(): array
    {
        $filas = Insumo::query()->get()
            ->map(static fn (Insumo $insumo): FilaDeInsumo => new FilaDeInsumo($insumo))
            ->all();

        usort($filas, static fn (FilaDeInsumo $a, FilaDeInsumo $b): int => [$a->insumo->categoriaDeInsumo()->orden(), self::plegar($a->insumo->nombre), $a->insumo->id]
            <=> [$b->insumo->categoriaDeInsumo()->orden(), self::plegar($b->insumo->nombre), $b->insumo->id]);

        return $filas;
    }

    /**
     * Qué tan escaso está: los agotados primero y, después, los que están más lejos de su punto de reorden.
     *
     * @return array{0: int, 1: float, 2: string}
     */
    private static function escasez(FilaDeInsumo $fila): array
    {
        $insumo = $fila->insumo;

        return [
            $fila->estado === EstadoDeInsumo::Agotado ? 0 : 1,
            $insumo->punto_reorden > 0 ? $insumo->existencia / $insumo->punto_reorden : 0.0,
            self::plegar($insumo->nombre),
        ];
    }

    /**
     * Minúsculas y sin tildes: «Emulsión» se encuentra escribiendo «emulsion».
     */
    private static function plegar(string $texto): string
    {
        return Str::lower(Str::ascii($texto));
    }
}
