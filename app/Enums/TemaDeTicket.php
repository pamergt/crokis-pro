<?php

namespace App\Enums;

/**
 * Sobre qué es un ticket, tal como se elige en «Escribir a soporte». Los
 * valores son los de la columna `tema`; el orden es el de las opciones.
 */
enum TemaDeTicket: string
{
    case Pedidos = 'pedidos';
    case Catalogo = 'catalogo';
    case Produccion = 'produccion';
    case Cobros = 'cobros';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pedidos => 'Pedidos y entregas',
            self::Catalogo => 'Catálogo y precios',
            self::Produccion => 'Producción',
            self::Cobros => 'Cobros',
            self::Otro => 'Otra cosa',
        };
    }
}
