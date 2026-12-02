<?php

namespace App\Services\Finanzas;

use App\Enums\CategoriaDeGasto;

/**
 * Las cifras de la vista «Gastos» para un rango de fechas: lo gastado, lo
 * cobrado en el mismo rango, el resultado y cuántos gastos hay en cada
 * categoría (el conteo de los filtros). Los gastos anulados no cuentan.
 */
final readonly class ResumenDeGastos
{
    /**
     * @param  int  $gastos  Gastos vigentes del rango.
     * @param  int  $gastadoCentavos  Suma de esos gastos.
     * @param  int  $cobradoCentavos  Pagos vigentes con fecha en el rango.
     * @param  array<string, int>  $porCategoria  Valor de CategoriaDeGasto → gastos.
     */
    public function __construct(
        public int $gastos,
        public int $gastadoCentavos,
        public int $cobradoCentavos,
        public array $porCategoria,
    ) {}

    public function conteo(?CategoriaDeGasto $categoria): int
    {
        return $categoria === null ? $this->gastos : ($this->porCategoria[$categoria->value] ?? 0);
    }

    /**
     * Lo cobrado menos lo gastado: negativo si se gastó más de lo que entró.
     */
    public function resultadoCentavos(): int
    {
        return $this->cobradoCentavos - $this->gastadoCentavos;
    }

    /**
     * De 0 a 100: cuánto de lo cobrado se fue en gastos (100 si no se cobró nada pero sí se gastó).
     */
    public function porcentajeGastado(): int
    {
        return $this->porcentajeDeLoCobrado($this->gastadoCentavos);
    }

    /**
     * De 0 a 100: cuánto de lo cobrado quedó después de los gastos.
     */
    public function porcentajeQueQueda(): int
    {
        return $this->porcentajeDeLoCobrado(max(0, $this->resultadoCentavos()));
    }

    private function porcentajeDeLoCobrado(int $centavos): int
    {
        if ($this->cobradoCentavos <= 0) {
            return $centavos > 0 ? 100 : 0;
        }

        return min(100, (int) round($centavos / $this->cobradoCentavos * 100));
    }
}
