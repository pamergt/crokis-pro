<?php

namespace App\Enums;

/**
 * Cómo descuenta un cupón. El `valor` del cupón se lee según el tipo:
 * porcentaje (1 a 100), centavos o cantidad de meses.
 */
enum TipoDeCupon: string
{
    case Porcentaje = 'porcentaje';
    case MontoFijo = 'monto_fijo';
    case MesesGratis = 'meses_gratis';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Porcentaje => 'Porcentaje',
            self::MontoFijo => 'Monto fijo',
            self::MesesGratis => 'Meses gratis',
        };
    }
}
