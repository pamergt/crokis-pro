<?php

namespace App\Enums;

/**
 * Cómo va el cobro de un pedido: sin abonos, con anticipo o saldado.
 */
enum EstadoDeCobro: string
{
    case Pendiente = 'pendiente';
    case Anticipo = 'anticipo';
    case Pagado = 'pagado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Anticipo => 'Anticipo pagado',
            self::Pagado => 'Pagado',
        };
    }

    /**
     * Colores de la píldora del diseño: fondo, texto y punto (que también
     * es el color de la barra de avance).
     *
     * @return array{bg: string, fg: string, punto: string}
     */
    public function colores(): array
    {
        [$bg, $fg, $punto] = match ($this) {
            self::Pendiente => ['#FFF0EC', '#C4462A', '#FF5A3C'],
            self::Anticipo => ['#FEF7EA', '#A5690A', '#F3A712'],
            self::Pagado => ['#EEF9F3', '#2E9E6B', '#2E9E6B'],
        };

        return ['bg' => $bg, 'fg' => $fg, 'punto' => $punto];
    }
}
