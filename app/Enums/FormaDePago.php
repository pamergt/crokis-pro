<?php

namespace App\Enums;

/**
 * Cómo acordó pagar un cliente. Los valores son los que aceptan las
 * columnas `forma_pago` de `ventas.clientes` y `ventas.pedidos`.
 */
enum FormaDePago: string
{
    case Contado = 'contado';
    case Anticipo50 = 'anticipo_50';
    case Anticipo70 = 'anticipo_70';
    case Credito30 = 'credito_30';
    case Credito60 = 'credito_60';

    /** Lo que se asume cuando no se elige nada. */
    public const PREDETERMINADA = self::Anticipo50;

    public function etiqueta(): string
    {
        return match ($this) {
            self::Contado => 'Contado',
            self::Anticipo50 => '50% de anticipo',
            self::Anticipo70 => 'Anticipo 70%',
            self::Credito30 => 'Crédito 30 días',
            self::Credito60 => 'Crédito 60 días',
        };
    }

    /**
     * Valor guardado → texto de pantalla, en el orden del selector.
     *
     * @return array<string, string>
     */
    public static function opciones(): array
    {
        $opciones = [];

        foreach (self::cases() as $forma) {
            $opciones[$forma->value] = $forma->etiqueta();
        }

        return $opciones;
    }
}
