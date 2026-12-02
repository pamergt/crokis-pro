<?php

namespace Tests\Feature\Onboarding;

use App\Enums\ClaveRol;
use App\Models\Plataforma\Taller;
use App\Services\Acceso\ServicioIngreso;
use App\Services\Plataforma\Configuracion\FeatureFlags;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use Illuminate\Support\Facades\DB;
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

    public function test_el_equipo_de_crokis_puede_apagar_la_guia_con_la_funcion_onboarding_guiado(): void
    {
        $taller = $this->tallerRecienCreado();
        $dueno = $this->duenoDe($taller);

        // Sin la función registrada, la guía va activa.
        $this->entrarComo($dueno, $taller)->get(route('taller.inicio'))->assertRedirect();

        $this->funcion(encendido: false);
        $this->entrarComo($dueno, $taller)->get(route('taller.inicio'))->assertOk();

        $this->funcion(encendido: true, alcance: 'todos');
        $this->entrarComo($dueno, $taller)->get(route('taller.inicio'))->assertRedirect();
    }

    public function test_con_alcance_nuevos_un_taller_viejo_con_el_alta_a_medias_ya_no_se_desvia(): void
    {
        $this->funcion(encendido: true, alcance: 'nuevos');
        $viejo = $this->crearTaller(['onboarding_completado_at' => null]);
        $viejo->forceFill(['created_at' => now()->subDays(90)])->save();
        $nuevo = $this->tallerRecienCreado();

        $this->entrarComo($this->duenoDe($viejo), $viejo)->get(route('taller.inicio'))->assertOk();
        $this->entrarComo($this->duenoDe($nuevo), $nuevo)->get(route('taller.inicio'))->assertRedirect();
    }

    private function funcion(bool $encendido, string $alcance = 'todos'): void
    {
        DB::table('plataforma.feature_flags')->updateOrInsert(
            ['clave' => 'onboarding.guiado'],
            ['etiqueta' => 'Onboarding guiado', 'descripcion' => 'Asistente de alta', 'encendido' => $encendido, 'alcance' => $alcance, 'alcance_descripcion' => '', 'created_at' => now(), 'updated_at' => now()],
        );
        FeatureFlags::olvidar();
        $this->app['auth']->forgetGuards();
    }
}
