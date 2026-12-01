<?php

namespace App\Services\Clientes;

use App\Models\Ventas\Cliente;

/**
 * Todo lo que enseña el detalle de un cliente, ya calculado.
 */
final readonly class FichaDelCliente
{
    /**
     * @param  list<PedidoDelHistorial>  $historial  los más recientes
     * @param  list<string>  $loQueMasPide  los servicios con más piezas pedidas
     * @param  list<NotaDeLaFicha>  $notas  de la más reciente a la más antigua
     */
    public function __construct(
        public ResumenDeCliente $resumen,
        public array $historial,
        public array $loQueMasPide,
        public array $notas,
    ) {}

    public function cliente(): Cliente
    {
        return $this->resumen->cliente;
    }
}
