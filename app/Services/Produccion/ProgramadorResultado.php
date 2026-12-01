<?php

namespace App\Services\Produccion;

/**
 * Lo que dejó una acción del programador: cuántos trabajos cambió y los
 * avisos que la persona tiene que leer (se pasó de capacidad, quedaron
 * trabajos sin acomodar).
 */
final readonly class ProgramadorResultado
{
    /**
     * @param  list<string>  $avisos
     */
    public function __construct(public int $trabajos, public array $avisos = []) {}

    public function mensaje(): string
    {
        return implode(' ', $this->avisos);
    }
}
