<?php

namespace App\Services\Finanzas;

use App\Enums\CategoriaDeGasto;
use App\Models\Finanzas\Gasto;
use App\Models\Seguridad\Usuario;
use App\Services\Pedidos\PlazoDeEntrega;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Lo que muestra la vista «Gastos» de Finanzas: las cifras del rango y la
 * lista. Solo lee, siempre dentro del taller (scope y Row-Level Security).
 *
 * Quien llama debe haber comprobado `finanzas.ver`: los gastos son del taller
 * entero, no hay una versión «solo los míos». El rango filtra por la fecha del
 * gasto; los anulados salen en la lista, tachados, pero no suman a ninguna cifra.
 * Lo cobrado lo calcula `ConsultaDeCobros`, que ya sabe qué pagos cuentan.
 */
class ConsultaDeGastos
{
    public function __construct(private readonly ConsultaDeCobros $cobros) {}

    /**
     * El taller ya registró algún gasto (anulado o no).
     */
    public function hayGastos(): bool
    {
        return Gasto::query()->exists();
    }

    /**
     * Lo gastado, lo cobrado y los gastos de cada categoría en el rango.
     */
    public function resumen(Usuario $usuario, RangoDeCobros $rango, PlazoDeEntrega $plazo): ResumenDeGastos
    {
        $filas = $this->enRango($rango, $plazo)
            ->vigentes()
            ->toBase()
            ->selectRaw('categoria, count(*) as gastos, coalesce(sum(monto_centavos), 0) as gastado')
            ->groupBy('categoria')
            ->get();

        return new ResumenDeGastos(
            gastos: (int) $filas->sum('gastos'),
            gastadoCentavos: (int) $filas->sum('gastado'),
            cobradoCentavos: $this->cobros->cobradoEnFechas($usuario, $rango, $plazo),
            porCategoria: $filas->pluck('gastos', 'categoria')->map(static fn (mixed $gastos): int => (int) $gastos)->all(),
        );
    }

    /**
     * La lista: del gasto más reciente al más viejo. Pide uno más que el
     * `limite` para saber si hay para «Mostrar más».
     *
     * @return array{filas: list<FilaDeGasto>, hayMas: bool}
     */
    public function filas(RangoDeCobros $rango, ?CategoriaDeGasto $categoria, string $busqueda, PlazoDeEntrega $plazo, int $limite): array
    {
        $consulta = $this->enRango($rango, $plazo);

        if ($categoria !== null) {
            $consulta->where('categoria', $categoria->value);
        }

        $this->buscar($consulta, $busqueda);

        $gastos = $consulta->orderByDesc('fecha')->orderByDesc('id')->limit($limite + 1)->get();

        return [
            'filas' => $gastos->take($limite)
                ->map(static fn (Gasto $gasto): FilaDeGasto => FilaDeGasto::de($gasto, $plazo))
                ->values()
                ->all(),
            'hayMas' => $gastos->count() > $limite,
        ];
    }

    /**
     * Un gasto por su uuid, o nulo si no existe o no es de este taller.
     */
    public function fila(string $uuid, PlazoDeEntrega $plazo): ?FilaDeGasto
    {
        $gasto = Str::isUuid($uuid) ? Gasto::query()->where('uuid', $uuid)->first() : null;

        return $gasto === null ? null : FilaDeGasto::de($gasto, $plazo);
    }

    /**
     * Los gastos cuya fecha cae en el rango.
     *
     * @return Builder<Gasto>
     */
    private function enRango(RangoDeCobros $rango, PlazoDeEntrega $plazo): Builder
    {
        $consulta = Gasto::query();
        $limites = $rango->limites($plazo->hoy());

        return $limites === null ? $consulta : $consulta->whereBetween('fecha', $limites);
    }

    /**
     * Texto del concepto o del proveedor.
     *
     * @param  Builder<Gasto>  $consulta
     */
    private function buscar(Builder $consulta, string $busqueda): void
    {
        $texto = trim($busqueda);

        if ($texto === '') {
            return;
        }

        $patron = '%'.addcslashes($texto, '\\%_').'%';

        $consulta->where(static function (Builder $coincide) use ($patron): void {
            $coincide->where('concepto', 'ilike', $patron)->orWhere('proveedor', 'ilike', $patron);
        });
    }
}
