<?php

namespace App\Services\Reportes;

/**
 * Las coordenadas de la gráfica de líneas de «Ventas en el tiempo», en el
 * lienzo de 620 × 200 del diseño: la línea del periodo, la del anterior
 * (punteada), el área bajo la primera, los puntos y la rejilla.
 */
final readonly class TrazadoDeLinea
{
    public const ANCHO = 620;

    public const ALTO = 200;

    /**
     * @param  list<array{x: int, y: int}>  $puntos
     * @param  list<int>  $rejilla  Altura (y) de cada línea horizontal.
     */
    public function __construct(
        public string $linea,
        public string $anterior,
        public string $area,
        public array $puntos,
        public array $rejilla,
    ) {}

    /**
     * @param  list<int>  $actual
     * @param  list<int>  $anterior  Mismo largo que `$actual`.
     */
    public static function de(array $actual, array $anterior): self
    {
        // La escala deja un 12 % de aire sobre el valor más alto; sin ventas queda en 1 para no dividir entre cero.
        $maximo = max([...$actual, ...$anterior]) * 1.12 ?: 1;
        $cantidad = count($actual);

        $x = static fn (int $posicion): int => (int) round($cantidad === 1 ? self::ANCHO / 2 : $posicion * self::ANCHO / ($cantidad - 1));
        $y = static fn (int $valor): int => (int) round(self::ALTO - $valor / $maximo * (self::ALTO - 12) - 6);

        $puntos = [];
        $pares = [];
        $paresAnteriores = [];

        foreach ($actual as $posicion => $valor) {
            $puntos[] = ['x' => $x($posicion), 'y' => $y($valor)];
            $pares[] = $x($posicion).','.$y($valor);
            $paresAnteriores[] = $x($posicion).','.$y($anterior[$posicion]);
        }

        return new self(
            linea: implode(' ', $pares),
            anterior: implode(' ', $paresAnteriores),
            area: implode(' ', $pares).' '.$x($cantidad - 1).','.self::ALTO.' 0,'.self::ALTO,
            puntos: $puntos,
            rejilla: array_map(static fn (float $fraccion): int => (int) round(self::ALTO - (self::ALTO - 12) * $fraccion - 6), [0.25, 0.5, 0.75, 1]),
        );
    }
}
