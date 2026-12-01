<?php

namespace Tests\Feature\Onboarding;

use App\Enums\ClaveRol;
use App\Models\Plataforma\Taller;
use App\Services\Acceso\ServicioIngreso;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use Tests\TestCase;

class OnboardingRedireccionTest extends TestCase
{
    private function tallerRecienCreado(): Taller
    {
        return $this->crearTaller(['onboarding_completado_at' => null]);
    }

    public function test_el_dueno_de_un_taller_recien_activado_entra_al_asistente(): void
    {
        $taller = $this->tallerRecienCreado();

        $this->entrarComo($this->duenoDe($taller), $taller)
            ->get(route('taller.inicio'))
            ->assertRedirect(AsistenteDeAlta::urlDelPaso($taller));
    }

    public function test_terminar_despues_lo_deja_trabajar_durante_la_sesion(): void
    {
        $taller = $this->tallerRecienCreado();

        $this->entrarComo($this->duenoDe($taller), $taller)
            ->withSession([ServicioIngreso::SESION_TALLER => $taller->getKey(), 'onboarding.pospuesto' => $taller->getKey()])
            ->get(route('taller.inicio'))
            ->assertOk();
    }

    public function test_quien_no_puede_completar_el_alta_no_se_desvia(): void
    {
        $taller = $this->tallerRecienCreado();
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);

        $this->entrarComo($gerente, $taller)->get(route('taller.inicio'))->assertOk();
    }

    public function test_un_taller_con_el_alta_terminada_va_directo_al_inicio(): void
    {
        $taller = $this->crearTaller();

        $this->entrarComo($this->duenoDe($taller), $taller)->get(route('taller.inicio'))->assertOk();
    }
}
