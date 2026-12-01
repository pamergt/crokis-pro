<?php

namespace App\Enums;

/**
 * El énfasis de una cifra, un chip o un ícono en el dashboard del panel
 * admin. La vista traduce cada tono a sus colores del diseño.
 */
enum TonoDelPanel: string
{
    case Neutro = 'neutro';
    case Primario = 'primario';
    case Exito = 'exito';
    case Ambar = 'ambar';
    case Coral = 'coral';
}
