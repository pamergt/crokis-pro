<?php

namespace Tests\Feature\Inventario;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Models\Inventario\Insumo;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;

/**
 * Datos de prueba de Inventario: insumos de un taller, personas con cada rol y
 * pedidos entre los que se elige un consumo.
 */
trait CreaInventario
{
    private Taller $taller;

    private function prepararTaller(): void
    {
        $this->taller = $this->crearTaller();
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function insumo(?Taller $taller = null, string $nombre = 'Tinta blanca plastisol', float $existencia = 10, float $reorden = 5, array $atributos = []): Insumo
    {
        return Insumo::query()->create([
            'taller_id' => ($taller ?? $this->taller)->getKey(),
            'nombre' => $nombre,
            'categoria' => 'tintas',
            'unidad' => 'galones',
            'existencia' => $existencia,
            'punto_reorden' => $reorden,
            'costo_unitario_centavos' => 38_500,
            'proveedor' => 'Insumos Serigráficos',
            ...$atributos,
        ])->refresh();
    }

    private function pedido(Taller $taller, int $numero, string $cliente, EstadoPedido $estado = EstadoPedido::EnProduccion): Pedido
    {
        $pedido = new Pedido([
            'taller_id' => $taller->getKey(),
            'numero' => $numero,
            'cliente_id' => Cliente::query()->create(['taller_id' => $taller->getKey(), 'nombre' => $cliente, 'telefono' => '5550 1001'])->getKey(),
            'fecha_entrega' => now()->addWeek()->toDateString(),
        ]);
        $pedido->forceFill(['estado' => $estado])->save();

        return $pedido->refresh();
    }

    private function miembro(ClaveRol $rol, ?Taller $taller = null): Usuario
    {
        $taller ??= $this->taller;

        return $rol === ClaveRol::Dueno ? $this->duenoDe($taller) : $this->crearMiembro($taller, $rol);
    }
}
