<?php

namespace Tests\Feature\Taller;

use Tests\TestCase;

class LogoEnElMenuTest extends TestCase
{
    public function test_el_menu_muestra_el_logo_del_taller_cuando_lo_tiene(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding', 'logo_ruta' => 'talleres/mono/logo.png']);

        $this->entrarComo($this->duenoDe($taller), $taller)
            ->get(route('taller.inicio'))
            ->assertOk()
            ->assertSee('storage/talleres/mono/logo.png', false);
    }

    public function test_sin_logo_el_menu_muestra_las_iniciales(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);

        $this->entrarComo($this->duenoDe($taller), $taller)
            ->get(route('taller.inicio'))
            ->assertOk()
            ->assertDontSee('storage/talleres', false)
            ->assertSee($taller->iniciales());
    }
}
