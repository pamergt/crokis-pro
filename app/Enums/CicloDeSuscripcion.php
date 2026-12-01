<?php

namespace App\Enums;

use App\Models\Plataforma\Suscripcion;

/**
 * Cada cuánto cobra una suscripción. `prueba` son los primeros 30 días sin
 * cobro y `sin_cobro` es el plan gratuito (o una cortesía del equipo).
 */
enum CicloDeSuscripcion: string
{
    case Mensual = 'mensual';
    case Anual = 'anual';
    case Prueba = 'prueba';
    case SinCobro = 'sin_cobro';

    /** Días que dura la prueba antes del primer cobro. */
    public const DIAS_DE_PRUEBA = 30;

    public function etiqueta(): string
    {
        return Suscripcion::CICLOS[$this->value];
    }
}
