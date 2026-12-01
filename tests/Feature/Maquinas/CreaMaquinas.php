<?php

namespace Tests\Feature\Maquinas;

use App\Enums\EstadoPedido;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;

/**
 * Datos de prueba de Máquinas y capacidad: las seis técnicas con máquinas,
 * máquinas de un taller y pedidos programados para medir la capacidad real.
 */
trait CreaMaquinas
{
    private int $numeroDePedido = 1001;

    private function tecnica(string $clave): Tecnica
    {
        $nombres = [
            'serigrafia' => 'Serigrafía', 'bordado' => 'Bordado', 'dtf' => 'Transfer DTF',
            'sublimacion' => 'Sublimación', 'vinil' => 'Vinil textil', 'laser' => 'Grabado láser',
        ];

        return Tecnica::query()->firstOrCreate(
            ['clave' => $clave],
            ['nombre' => $nombres[$clave] ?? ucfirst($clave), 'orden' => array_search($clave, array_keys($nombres), true) ?: 0, 'activa' => true],
        );
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function maquina(Taller $taller, string $tecnica = 'serigrafia', array $atributos = []): Maquina
    {
        return Maquina::query()->create([
            'taller_id' => $taller->getKey(),
            'tecnica_id' => $this->tecnica($tecnica)->getKey(),
            'nombre' => 'Pulpo automático',
            'tipo' => 'Pulpo automático',
            'cantidad' => 1,
            'piezas_por_hora' => 100,
            'horas_por_semana' => 40,
            'especificaciones' => [['Estaciones', '8'], ['Colores por pasada', '8'], ['Área de impresión', '35 × 45 cm'], ['Marcos disponibles', '24']],
            ...$atributos,
        ])->refresh();
    }

    /**
     * Un pedido con `$piezas` piezas y un trabajo en la máquina.
     */
    private function trabajo(Taller $taller, Maquina $maquina, string $fecha, string $estado, int $piezas = 100): Programacion
    {
        $pedido = new Pedido([
            'taller_id' => $taller->getKey(),
            'numero' => $this->numeroDePedido++,
            'cliente_id' => Cliente::query()->create(['taller_id' => $taller->getKey(), 'nombre' => 'Cliente '.$this->numeroDePedido, 'telefono' => '5550 1001'])->getKey(),
            'fecha_entrega' => $fecha,
        ]);
        $pedido->forceFill(['estado' => EstadoPedido::EnProduccion])->save();

        PedidoItem::query()->create([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'descripcion' => 'Piezas',
            'cantidad' => $piezas,
            'precio_unitario_centavos' => 4_500,
        ]);

        $trabajo = new Programacion([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'maquina_id' => $maquina->getKey(),
            'fecha' => $fecha,
            'horas' => 4,
        ]);
        $trabajo->forceFill(['estado' => $estado])->save();

        return $trabajo;
    }
}
