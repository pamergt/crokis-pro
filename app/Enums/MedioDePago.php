<?php

namespace App\Enums;

/**
 * Con qué pagó el cliente un cobro. Los valores son los que acepta la
 * columna `forma` de `finanzas.pagos`. (Cómo acordó pagar un cliente es
 * otra cosa: `FormaDePago`.)
 */
enum MedioDePago: string
{
    case Efectivo = 'efectivo';
    case Transferencia = 'transferencia';
    case Cheque = 'cheque';
    case Tarjeta = 'tarjeta';

    /** Lo que viene elegido al registrar un pago. */
    public const PREDETERMINADO = self::Transferencia;

    public function etiqueta(): string
    {
        return match ($this) {
            self::Efectivo => 'Efectivo',
            self::Transferencia => 'Transferencia',
            self::Cheque => 'Cheque',
            self::Tarjeta => 'Tarjeta',
        };
    }

    /**
     * Qué se anota en la referencia: en efectivo, quién recibió el dinero.
     */
    public function ayudaDeReferencia(): string
    {
        return $this === self::Efectivo ? 'Quién recibió el efectivo' : 'N° de boleta, cheque o transferencia';
    }

    /**
     * La referencia como se lee en el historial: «Ref. 88412» en una
     * transferencia o tarjeta; en cheque o efectivo, tal cual.
     */
    public function textoDeReferencia(string $referencia): string
    {
        return in_array($this, [self::Transferencia, self::Tarjeta], true) ? 'Ref. '.$referencia : $referencia;
    }
}
