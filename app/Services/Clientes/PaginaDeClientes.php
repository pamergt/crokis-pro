<?php

namespace App\Services\Clientes;

/**
 * Los clientes que caben en pantalla y si quedan más por mostrar.
 */
final readonly class PaginaDeClientes
{
    /**
     * @param  list<ResumenDeCliente>  $clientes
     */
    public function __construct(
        public array $clientes,
        public bool $hayMas,
    ) {}
}
