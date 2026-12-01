<?php

namespace App\Services\Clientes;

use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lo que ofrece el catálogo del taller para armar un pedido desde un cliente:
 * las categorías que tienen servicios activos (un servicio pausado no se
 * cotiza), cada una con sus servicios, escalas de precio y características.
 * Es de solo lectura.
 */
final class OpcionesDePedido
{
    /**
     * @return Collection<int, Categoria>
     */
    public function categorias(): Collection
    {
        return Categoria::query()
            ->whereHas('servicios', static fn (Builder $servicios) => $servicios->where('activo', true))
            ->with([
                'tecnica',
                'caracteristicas',
                'servicios' => static fn ($servicios) => $servicios->where('activo', true)->with('escalas')->orderBy('nombre'),
            ])
            ->orderBy('orden')->orderBy('nombre')
            ->get();
    }

    /**
     * La entrega que se sugiere al cotizar: hoy más los días hábiles de
     * producción del servicio (sin sábados ni domingos).
     */
    public function entregaSugerida(Servicio $servicio, CarbonImmutable $hoy): CarbonImmutable
    {
        return $hoy->startOfDay()->addWeekdays($servicio->dias_produccion);
    }
}
