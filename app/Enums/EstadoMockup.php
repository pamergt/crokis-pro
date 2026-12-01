<?php

namespace App\Enums;

/**
 * Respuesta del cliente a una versión del mockup.
 */
enum EstadoMockup: string
{
    case EsperandoAprobacion = 'esperando_aprobacion';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';
}
