<?php

namespace App\Services\Catalogo;

/**
 * Qué características pide una categoría nueva según su técnica. Después el
 * taller marca o desmarca las que quiera; esto es solo el punto de partida.
 */
final class CaracteristicasPorDefecto
{
    /** Técnica (clave) → claves de las características, en el orden en que se piden. */
    private const POR_TECNICA = [
        'serigrafia' => ['tintas', 'ubicacion'],
        'bordado' => ['hilos', 'posicion', 'puntadas'],
        'dtf' => ['tamano', 'ubicacion'],
        'sublimacion' => ['area', 'color_base'],
        'vinil' => ['vinil', 'nombres'],
        'laser' => ['material', 'profundidad'],
        'offset' => ['medida', 'papel', 'tintas', 'acabado'],
        'digital' => ['medida', 'papel', 'caras', 'acabado'],
        'gran_formato' => ['medida', 'material', 'acabado'],
        'acabados' => ['medida', 'acabado'],
    ];

    /** Para una categoría sin técnica propia. */
    private const GENERICAS = ['medida', 'acabado'];

    /**
     * @return list<string>
     */
    public static function para(?string $claveDeTecnica): array
    {
        return self::POR_TECNICA[$claveDeTecnica] ?? self::GENERICAS;
    }
}
