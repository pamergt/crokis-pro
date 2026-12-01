<?php

namespace App\Services\Finanzas;

use App\Services\Pedidos\PlazoDeEntrega;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Una fecha (sin hora) como la muestra el diseño: «15 sep». Se arma con el
 * día que dice la fecha, sin moverla por zona horaria.
 */
final class FechaCorta
{
    public static function de(CarbonInterface $fecha, PlazoDeEntrega $plazo): string
    {
        return $plazo->fechaCorta(CarbonImmutable::parse($fecha->toDateString(), $plazo->hoy()->getTimezone()));
    }
}
