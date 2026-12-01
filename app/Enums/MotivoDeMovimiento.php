<?php

namespace App\Enums;

/**
 * Por qué se movió el inventario. Los valores son los que acepta la columna
 * `motivo` de `inventario.movimientos`; qué motivos admite cada tipo de
 * movimiento lo dice `TipoDeMovimiento::motivos()`.
 */
enum MotivoDeMovimiento: string
{
    case Compra = 'compra';
    case DevolucionProduccion = 'devolucion_produccion';
    case ConteoFisico = 'conteo_fisico';
    case ConsumoPedido = 'consumo_pedido';
    case Merma = 'merma';
    case Muestra = 'muestra';
    case CorreccionCaptura = 'correccion_captura';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Compra => 'Compra a proveedor',
            self::DevolucionProduccion => 'Devolución de producción',
            self::ConteoFisico => 'Conteo físico',
            self::ConsumoPedido => 'Consumo en pedido',
            self::Merma => 'Merma o desperdicio',
            self::Muestra => 'Muestra o mockup',
            self::CorreccionCaptura => 'Corrección de captura',
            self::Otro => 'Otro',
        };
    }
}
