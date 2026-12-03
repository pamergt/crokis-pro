<?php

namespace Database\Seeders\VisionDigital;

/**
 * Números «al azar» que se repiten: con la misma semilla salen siempre los
 * mismos. Así la demostración de Visión Digital queda igual en cada máquina y
 * no se mueve el estado global de `mt_rand()`.
 */
final class Azar
{
    private int $estado;

    public function __construct(string|int $semilla)
    {
        $this->estado = (crc32((string) $semilla) & 0xFFFFFFFF) ?: 2_463_534_242;

        // Las primeras salidas de una semilla parecida a otra se parecen: se descartan.
        for ($i = 0; $i < 4; $i++) {
            $this->decimal();
        }
    }

    /** Un decimal en [0, 1). */
    public function decimal(): float
    {
        $x = $this->estado;
        $x ^= ($x << 13) & 0xFFFFFFFF;
        $x ^= $x >> 17;
        $x ^= ($x << 5) & 0xFFFFFFFF;
        $this->estado = $x;

        return $x / 4_294_967_296;
    }

    /** Un entero entre `$minimo` y `$maximo`, ambos incluidos. */
    public function entre(int $minimo, int $maximo): int
    {
        return $minimo + (int) floor($this->decimal() * ($maximo - $minimo + 1));
    }

    public function chance(float $probabilidad): bool
    {
        return $this->decimal() < $probabilidad;
    }

    /**
     * @template T
     *
     * @param  non-empty-list<T>  $opciones
     * @return T
     */
    public function uno(array $opciones): mixed
    {
        return $opciones[$this->entre(0, count($opciones) - 1)];
    }

    /**
     * La clave de una opción, elegida según su peso.
     *
     * @param  non-empty-array<string|int, int|float>  $pesos
     */
    public function ponderado(array $pesos): string|int
    {
        $punto = $this->decimal() * array_sum($pesos);

        foreach ($pesos as $clave => $peso) {
            $punto -= $peso;

            if ($punto < 0) {
                return $clave;
            }
        }

        return array_key_last($pesos);
    }

    /**
     * Una de las opciones, con más probabilidad las primeras de la lista.
     *
     * @template T
     *
     * @param  non-empty-list<T>  $opciones
     * @return T
     */
    public function enDeclive(array $opciones, float $caida = 0.7): mixed
    {
        $pesos = [];

        foreach (array_keys($opciones) as $posicion) {
            $pesos[$posicion] = 1 / (($posicion + 1) ** $caida);
        }

        return $opciones[$this->ponderado($pesos)];
    }

    /**
     * @template T
     *
     * @param  list<T>  $lista
     * @return list<T>
     */
    public function mezclar(array $lista): array
    {
        for ($i = count($lista) - 1; $i > 0; $i--) {
            $j = $this->entre(0, $i);
            [$lista[$i], $lista[$j]] = [$lista[$j], $lista[$i]];
        }

        return $lista;
    }

    /** Un teléfono de Guatemala inventado: «5xxx xxxx» (celular) o «2xxx xxxx» (fijo). */
    public function telefono(bool $celular): string
    {
        return ($celular ? '5' : '2').$this->entre(100, 999).' '.$this->entre(1000, 9999);
    }
}
