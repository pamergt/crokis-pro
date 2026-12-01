<?php

namespace App\Livewire\Admin\Planes\Concerns;

use Illuminate\Support\Carbon;

trait ConFormatoDeFechas
{
    /**
     * «14 jul 2026» o, sin año, «14 jul»: el mes abreviado sin el punto que agrega la traducción.
     */
    private static function fechaCorta(Carbon $fecha, bool $conAnio = true): string
    {
        return str_replace('.', '', $fecha->translatedFormat($conAnio ? 'j M Y' : 'j M'));
    }
}
