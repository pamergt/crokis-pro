<?php

namespace App\Services\Clientes;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Cómo se dice la fecha de entrega de un pedido: «Hoy», «Mañana», «Viernes 11»
 * o «5 sep». Un pedido abierto (todavía sin entregar) se dice en relación con
 * hoy; uno cerrado, con su fecha.
 */
final class EtiquetasDeEntrega
{
    /** Hasta cuántos días adelante se dice el nombre del día («Viernes 11»). */
    private const DIAS_CON_NOMBRE = 6;

    /** Meses abreviados como los dibuja el diseño, sin el punto que agrega la configuración regional. */
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private readonly CarbonImmutable $hoy;

    /**
     * @param  CarbonInterface  $ahora  la hora del taller; solo cuenta el día
     */
    public function __construct(CarbonInterface $ahora)
    {
        $this->hoy = CarbonImmutable::instance($ahora)->startOfDay();
    }

    /**
     * Para la columna «Último pedido»: Hoy, Mañana, Atrasado, Viernes 11, 5 sep.
     */
    public function corta(CarbonInterface $entrega, bool $abierto): string
    {
        if (! $abierto) {
            return $this->fecha($entrega);
        }

        $dias = $this->dias($entrega);

        return match (true) {
            $dias < 0 => 'Atrasado',
            $dias === 0 => 'Hoy',
            $dias === 1 => 'Mañana',
            $dias <= self::DIAS_CON_NOMBRE => ucfirst($entrega->translatedFormat('l j')),
            default => $this->fecha($entrega),
        };
    }

    /**
     * Para el historial de pedidos: Entrega hoy, Entrega mañana, Venció el 8 sep, 16 sep.
     */
    public function larga(CarbonInterface $entrega, bool $abierto): string
    {
        if (! $abierto) {
            return $this->fecha($entrega);
        }

        $dias = $this->dias($entrega);

        return match (true) {
            $dias < 0 => 'Venció el '.$this->fecha($entrega),
            $dias === 0 => 'Entrega hoy',
            $dias === 1 => 'Entrega mañana',
            default => $this->fecha($entrega),
        };
    }

    /**
     * Día y mes abreviado; con el año si no es este.
     */
    public function fecha(CarbonInterface $fecha): string
    {
        return $fecha->day.' '.self::MESES[$fecha->month - 1].($fecha->year === $this->hoy->year ? '' : ' '.$fecha->year);
    }

    /**
     * Días desde hoy hasta la fecha: negativo si ya pasó.
     */
    private function dias(CarbonInterface $fecha): int
    {
        return (int) $this->hoy->diffInDays(CarbonImmutable::instance($fecha)->startOfDay(), false);
    }
}
