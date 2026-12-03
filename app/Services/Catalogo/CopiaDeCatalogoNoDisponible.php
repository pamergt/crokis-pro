<?php

namespace App\Services\Catalogo;

use RuntimeException;

/**
 * La copia no se puede hacer con esa sucursal de origen: no es de la persona,
 * ya no tiene acceso a su catálogo o está suspendida. El mensaje se muestra tal cual.
 */
final class CopiaDeCatalogoNoDisponible extends RuntimeException {}
