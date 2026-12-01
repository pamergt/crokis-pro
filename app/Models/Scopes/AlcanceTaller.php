<?php

namespace App\Models\Scopes;

use App\Support\Tenencia\ContextoTaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limita toda consulta al taller del contexto. Sin contexto no devuelve
 * filas: es preferible una pantalla vacía a mostrar datos de otro taller.
 */
final class AlcanceTaller implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $contexto = app(ContextoTaller::class);

        if ($contexto->esPlataforma()) {
            return;
        }

        if ($contexto->tieneTaller()) {
            $builder->where($model->qualifyColumn('taller_id'), $contexto->tallerId());

            return;
        }

        $builder->whereRaw('1 = 0');
    }
}
