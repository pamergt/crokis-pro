<?php

namespace Tests\Feature\Reportes;

use App\Services\Reportes\TrazadoDeLinea;
use Tests\TestCase;

/**
 * Las coordenadas de la gráfica de líneas, con las cuentas del diseño: lienzo
 * de 620 × 200, 12 % de aire sobre el valor más alto y márgenes de 6 px.
 */
class TrazadoDeLineaTest extends TestCase
{
    public function test_calcula_la_linea_el_area_los_puntos_y_la_rejilla(): void
    {
        $trazado = TrazadoDeLinea::de([0, 50, 100], [100, 50, 0]);

        // Máximo 100 × 1.12 = 112; y = 200 − v/112 × 188 − 6.
        $this->assertSame('0,194 310,110 620,26', $trazado->linea);
        $this->assertSame('0,26 310,110 620,194', $trazado->anterior);
        $this->assertSame('0,194 310,110 620,26 620,200 0,200', $trazado->area);
        $this->assertSame([['x' => 0, 'y' => 194], ['x' => 310, 'y' => 110], ['x' => 620, 'y' => 26]], $trazado->puntos);
        $this->assertSame([147, 100, 53, 6], $trazado->rejilla);
    }

    public function test_un_solo_punto_va_al_centro_y_sin_ventas_no_divide_entre_cero(): void
    {
        $uno = TrazadoDeLinea::de([0], [0]);

        $this->assertSame([['x' => 310, 'y' => 194]], $uno->puntos);
        $this->assertSame('310,194 310,200 0,200', $uno->area);
    }
}
