<?php

namespace App\Enums;

/**
 * Quién escribió un mensaje del hilo de un ticket: la persona del taller o
 * el equipo de Crokis.
 */
enum OrigenDeMensaje: string
{
    case Taller = 'taller';
    case Crokis = 'crokis';
}
