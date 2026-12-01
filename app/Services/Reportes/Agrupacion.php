<?php

namespace App\Services\Reportes;

/**
 * Cada cuánto se corta la gráfica de ventas y cómo se rotula cada corte.
 */
enum Agrupacion
{
    /** Por día, rotulado con su nombre: «Vie». */
    case DiaDeLaSemana;

    /** Por día, rotulado con su fecha: «1 sep». */
    case DiaDelMes;

    /** Por semana de calendario, rotulada con su número: «Sem 32». */
    case Semana;

    /** Por mes de calendario: «Jul». */
    case Mes;
}
