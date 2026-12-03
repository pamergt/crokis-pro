<?php

namespace App\Services\Sucursales;

/**
 * Cómo llega una sucursal a la pantalla: con sus cifras, pausada (el taller
 * está suspendido y no se lee) o con un error al leerla.
 */
enum EstadoDeSucursal
{
    case Normal;
    case Pausada;
    case ConError;
}
