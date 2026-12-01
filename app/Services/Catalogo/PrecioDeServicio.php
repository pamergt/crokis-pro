<?php

namespace App\Services\Catalogo;

use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\PrecioCliente;

/**
 * Cuánto cuesta cada pieza de un servicio. Es el contrato que comparten
 * Catálogo (donde se editan las escalas) y Pedidos (donde se cotiza).
 *
 * Todo en centavos. Nulo significa «no hay precio»: la cantidad no cae en
 * ninguna escala y el cliente no tiene precio especial.
 */
final class PrecioDeServicio
{
    /**
     * Precio de catálogo por pieza para esa cantidad: la primera escala que
     * la cubre (`desde` ≤ cantidad ≤ `hasta`, sin tope si `hasta` es nulo).
     */
    public function deCatalogo(Servicio $servicio, int $cantidad): ?int
    {
        if ($cantidad < 1) {
            return null;
        }

        $escalas = $servicio->relationLoaded('escalas')
            ? $servicio->escalas
            : $servicio->escalas()->get();

        return $escalas->sortBy('desde')->first(fn (EscalaPrecio $escala): bool => $escala->cubre($cantidad))?->precio_centavos;
    }

    /**
     * Precio especial del cliente para ese servicio, si lo tiene.
     */
    public function especialDelCliente(Servicio $servicio, ?Cliente $cliente): ?int
    {
        if ($cliente === null) {
            return null;
        }

        return PrecioCliente::query()
            ->where('cliente_id', $cliente->getKey())
            ->where('servicio_id', $servicio->getKey())
            ->value('precio_centavos');
    }

    /**
     * Lo que se cobra por pieza: el precio especial del cliente si lo tiene,
     * y si no, el de catálogo para esa cantidad.
     */
    public function paraCliente(Servicio $servicio, int $cantidad, ?Cliente $cliente = null): ?int
    {
        return $this->especialDelCliente($servicio, $cliente) ?? $this->deCatalogo($servicio, $cantidad);
    }

    /**
     * Total del renglón: cantidad × precio por pieza.
     */
    public function total(int $cantidad, int $precioCentavos): int
    {
        return $cantidad * $precioCentavos;
    }

    /**
     * Variación en porcentaje del precio aplicado contra el de catálogo,
     * redondeada: negativa es descuento, positiva es aumento.
     */
    public function variacionContraCatalogo(int $catalogoCentavos, int $aplicadoCentavos): int
    {
        if ($catalogoCentavos === 0) {
            return 0;
        }

        return (int) round(($aplicadoCentavos - $catalogoCentavos) / $catalogoCentavos * 100);
    }
}
