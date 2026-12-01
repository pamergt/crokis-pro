<?php

namespace App\Enums;

/**
 * Los dos mundos del producto. Un usuario pertenece a uno solo y nunca ve el otro.
 */
enum TipoUsuario: string
{
    case Taller = 'taller';
    case Interno = 'interno';
}
