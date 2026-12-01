<?php

namespace App\Enums;

/**
 * Estado de un pedido, en el orden del flujo. `rechazado` cierra el pedido
 * sin entregarlo y `borrador` todavía no cuenta como pedido registrado.
 */
enum EstadoPedido: string
{
    case Borrador = 'borrador';
    case Recibido = 'recibido';
    case Aprobado = 'aprobado';
    case EnProduccion = 'en_produccion';
    case Listo = 'listo';
    case ListoParaEntregar = 'listo_para_entregar';
    case EntregadoEnTaller = 'entregado_en_taller';
    case Rechazado = 'rechazado';

    /**
     * Estados de un pedido en curso: ya se registró y todavía no se cierra.
     *
     * @return list<self>
     */
    public static function enCurso(): array
    {
        return [self::Recibido, self::Aprobado, self::EnProduccion, self::Listo, self::ListoParaEntregar];
    }

    /**
     * Estados que no cuentan como pedido del taller: sin registrar o descartado.
     *
     * @return list<self>
     */
    public static function descartados(): array
    {
        return [self::Borrador, self::Rechazado];
    }
}
