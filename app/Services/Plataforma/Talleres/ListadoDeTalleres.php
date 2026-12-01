<?php

namespace App\Services\Plataforma\Talleres;

/**
 * Una página de la lista de talleres.
 */
final readonly class ListadoDeTalleres
{
    /**
     * @param  list<FilaDeTaller>  $filas
     * @param  bool  $hayMas  quedan talleres más allá de los que se muestran
     */
    public function __construct(
        public array $filas,
        public bool $hayMas,
    ) {}
}
