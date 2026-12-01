<?php

namespace App\Services\Catalogo;

use App\Models\Catalogo\EscalaPrecio;
use Illuminate\Support\Collection;

/**
 * Reglas de las escalas de precio de un servicio y cómo se escriben en
 * pantalla. Todo en centavos; una escala sin tope tiene `hasta` nulo.
 */
final class EscalasDeServicio
{
    /** Escalas que caben en un servicio. */
    public const MAXIMO = 20;

    /**
     * Qué `desde` propone «Agregar escala»: una pieza después de donde
     * termina la última (o, si no tiene tope, de donde empieza).
     *
     * @param  list<array{desde: mixed, hasta: mixed}>  $filas  lo que hay en el formulario, tal cual se escribió
     */
    public function siguienteDesde(array $filas): int
    {
        $ultima = end($filas);

        if ($ultima === false) {
            return 1;
        }

        return (self::entero($ultima['hasta']) ?? self::entero($ultima['desde']) ?? 0) + 1;
    }

    /**
     * Problemas de un juego de escalas: ninguna se cruza con otra ni
     * termina antes de empezar. Dejar huecos sí se permite (la cantidad
     * que cae en un hueco simplemente no tiene precio).
     *
     * @param  list<array{desde: int, hasta: int|null, precio: int}>  $escalas
     * @return array<string, string> campo («escalas.1.desde») → mensaje
     */
    public function errores(array $escalas): array
    {
        $errores = [];

        foreach ($escalas as $indice => $escala) {
            if ($escala['hasta'] !== null && $escala['hasta'] < $escala['desde']) {
                $errores["escalas.{$indice}.hasta"] = 'El «hasta» no puede ser menor que el «desde».';
            }
        }

        $porDesde = $escalas;
        uasort($porDesde, static fn (array $a, array $b): int => $a['desde'] <=> $b['desde']);

        // Hasta dónde llegan las escalas ya revisadas (sin tope = el entero más grande).
        $alcance = null;

        foreach ($porDesde as $indice => $escala) {
            if ($alcance !== null && $escala['desde'] <= $alcance) {
                $errores["escalas.{$indice}.desde"] = 'Esta escala se cruza con otra. Cada una tiene que empezar después de donde termina la anterior.';
            }

            $alcance = max($alcance ?? 0, $escala['hasta'] ?? PHP_INT_MAX);
        }

        return $errores;
    }

    /**
     * La escala que cubre esa cantidad: la primera por `desde`.
     *
     * @param  Collection<int, EscalaPrecio>  $escalas
     */
    public function que(Collection $escalas, int $cantidad): ?EscalaPrecio
    {
        return $escalas->sortBy('desde')->first(static fn (EscalaPrecio $escala): bool => $escala->cubre($cantidad));
    }

    /**
     * «1–49 pzas» o «250+ pzas».
     */
    public function etiqueta(EscalaPrecio $escala): string
    {
        return $escala->desde.($escala->hasta === null ? '+' : '–'.$escala->hasta).' pzas';
    }

    /**
     * «Q 28.00 – Q 45.00», «Q 45.00» si todas valen igual o «Sin precio».
     *
     * @param  Collection<int, EscalaPrecio>  $escalas
     */
    public function rango(Collection $escalas): string
    {
        $precios = $escalas->pluck('precio_centavos')->filter(static fn (int $precio): bool => $precio > 0);

        if ($precios->isEmpty()) {
            return 'Sin precio';
        }

        $menor = (int) $precios->min();
        $mayor = (int) $precios->max();

        return $menor === $mayor ? self::quetzales($menor) : self::quetzales($menor).' – '.self::quetzales($mayor);
    }

    /**
     * «Q 1,250.00».
     */
    public static function quetzales(int $centavos): string
    {
        return 'Q '.number_format($centavos / 100, 2);
    }

    /**
     * El número entero de lo que se escribió, o nulo si está vacío o no es un número.
     */
    public static function entero(mixed $valor): ?int
    {
        $texto = trim((string) $valor);

        return preg_match('/^\d{1,9}$/', $texto) === 1 ? (int) $texto : null;
    }
}
