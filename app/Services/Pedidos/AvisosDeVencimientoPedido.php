<?php

namespace App\Services\Pedidos;

use App\Enums\TipoDeVencimiento;

/**
 * Un pedido del que toca avisar hoy, con lo justo para el aviso: se arma una
 * vez por pedido y se reparte entre las personas a quienes les corresponde.
 */
final readonly class AvisosDeVencimientoPedido
{
    /**
     * @param  string  $entrega  fecha de entrega, `AAAA-MM-DD`
     * @param  string  $fecha  la misma fecha en el formato que eligió el taller
     * @param  int  $dias  días que faltan (por vencer) o de atraso (atrasado)
     * @param  int  $recordatorio  0 = primer aviso de un atraso; 1, 2… = recordatorios
     * @param  list<int>  $responsables  quienes tienen un trabajo suyo sin terminar en Producción
     */
    public function __construct(
        public int $id,
        public string $uuid,
        public string $etiqueta,
        public string $cliente,
        public string $entrega,
        public string $fecha,
        public TipoDeVencimiento $tipo,
        public int $dias,
        public int $recordatorio,
        public array $responsables,
    ) {}
}
