<?php

namespace App\Enums;

/**
 * Estado derivado de un cupón; no se guarda. Se decide en este orden:
 * vencido (la vigencia ya pasó), agotado (llegó a su límite de usos) y, si no,
 * activo o pausado según el interruptor del equipo.
 */
enum EstadoDeCupon: string
{
    case Activo = 'activo';
    case Pausado = 'pausado';
    case Agotado = 'agotado';
    case Vencido = 'vencido';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Activo => 'Activo',
            self::Pausado => 'Pausado',
            self::Agotado => 'Agotado',
            self::Vencido => 'Vencido',
        };
    }

    /**
     * Colores de la píldora del diseño.
     *
     * @return array{bg: string, fg: string, punto: string}
     */
    public function colores(): array
    {
        return match ($this) {
            self::Activo => ['bg' => '#EEF9F3', 'fg' => '#2E9E6B', 'punto' => '#2E9E6B'],
            self::Agotado => ['bg' => '#FEF7EA', 'fg' => '#A5690A', 'punto' => '#F3A712'],
            self::Pausado, self::Vencido => ['bg' => '#F4F8F8', 'fg' => '#3F5B60', 'punto' => '#8FA3A6'],
        };
    }

    /**
     * Un cupón vencido o agotado ya no se puede pausar ni activar: se extiende o se le sube el límite.
     */
    public function estaCerrado(): bool
    {
        return $this === self::Agotado || $this === self::Vencido;
    }
}
