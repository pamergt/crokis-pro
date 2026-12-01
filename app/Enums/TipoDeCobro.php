<?php

namespace App\Enums;

/**
 * Qué se está cobrando de un pedido. Los valores son los que acepta la
 * columna `tipo` de `finanzas.pagos`.
 */
enum TipoDeCobro: string
{
    case Anticipo = 'anticipo';
    case Saldo = 'saldo';
    case Parcial = 'parcial';

    /** Lo que se elige al abrir el panel «Registrar pago». */
    public const PREDETERMINADO = self::Saldo;

    /** Qué parte del total se sugiere como anticipo. */
    public const PORCION_DEL_ANTICIPO = 0.5;

    public function etiqueta(): string
    {
        return match ($this) {
            self::Anticipo => 'Anticipo 50%',
            self::Saldo => 'Saldo pendiente',
            self::Parcial => 'Abono parcial',
        };
    }

    /**
     * El monto que el panel sugiere al elegir este tipo; 0 cuando lo pone la persona.
     */
    public function sugerido(int $totalCentavos, int $saldoCentavos): int
    {
        return match ($this) {
            self::Anticipo => (int) round($totalCentavos * self::PORCION_DEL_ANTICIPO),
            self::Saldo => max(0, $saldoCentavos),
            self::Parcial => 0,
        };
    }
}
