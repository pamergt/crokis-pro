<?php

namespace Tests\Feature\Onboarding;

use App\Models\Auditoria\RegistroAuditoria;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Las reglas del asistente de alta: orden de los pasos, a cuáles se puede
 * entrar, dónde se retoma y cuándo termina.
 */
class AsistenteDeAltaTest extends TestCase
{
    use PreparaAsistente;

    private AsistenteDeAlta $asistente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->asistente = app(AsistenteDeAlta::class);
    }

    public function test_un_taller_nuevo_tiene_el_alta_pendiente_y_arranca_en_la_bienvenida(): void
    {
        $taller = $this->tallerNuevo();

        $this->assertTrue(AsistenteDeAlta::pendiente($taller));
        $this->assertNull($this->asistente->pasoGuardado($taller));
        $this->assertSame(route('taller.onboarding'), AsistenteDeAlta::urlDelPaso($taller));
    }

    public function test_sin_los_obligatorios_solo_se_puede_entrar_hasta_el_primero_que_falta(): void
    {
        $taller = $this->tallerNuevo();

        $this->assertSame(['datos'], $this->asistente->alcanzables($taller));

        $this->conDatos($taller);
        $this->assertSame(['datos', 'tecnicas'], $this->asistente->alcanzables($taller));

        $this->conTecnicas($taller);
        $this->assertSame(['datos', 'tecnicas', 'capacidad'], $this->asistente->alcanzables($taller));

        $this->conCapacidad($taller);
        $this->assertSame(['datos', 'tecnicas', 'capacidad', 'maquinas', 'equipo', 'verificacion'], $this->asistente->alcanzables($taller));
    }

    public function test_los_datos_exigen_nombre_direccion_y_telefono_de_ocho_digitos(): void
    {
        $taller = $this->tallerNuevo(['direccion' => 'Zona 1', 'telefono' => '5555']);

        $this->assertSame('datos', $this->asistente->primerObligatorioPendiente($taller));

        $taller->forceFill(['telefono' => '5555 1234'])->save();

        $this->assertSame('tecnicas', $this->asistente->primerObligatorioPendiente($taller));
    }

    public function test_la_capacidad_exige_una_fila_declarada_por_cada_tecnica_elegida(): void
    {
        $taller = $this->conTecnicas($this->conDatos($this->tallerNuevo()), ['serigrafia', 'bordado']);

        $this->assertSame('capacidad', $this->asistente->primerObligatorioPendiente($taller));

        $this->conCapacidad($taller);

        $this->assertNull($this->asistente->primerObligatorioPendiente($taller));

        // Una técnica nueva sin capacidad vuelve a dejar el paso pendiente.
        $this->conTecnicas($taller, ['serigrafia', 'bordado', 'laser']);

        $this->assertSame('capacidad', $this->asistente->primerObligatorioPendiente($taller));
    }

    public function test_el_paso_guardado_solo_avanza_nunca_retrocede(): void
    {
        $taller = $this->tallerHastaCapacidad();

        $this->asistente->llegoA($taller, 'equipo');
        $this->asistente->llegoA($taller, 'datos');

        $this->assertSame('equipo', $taller->refresh()->onboarding_paso);
        $this->assertSame(route('taller.onboarding', 'equipo'), AsistenteDeAlta::urlDelPaso($taller));
    }

    public function test_si_ya_no_puede_entrar_al_paso_guardado_lo_lleva_al_primero_que_falta(): void
    {
        $taller = $this->tallerNuevo();
        $taller->forceFill(['onboarding_paso' => 'equipo'])->save();

        $this->assertSame(route('taller.onboarding', 'datos'), AsistenteDeAlta::urlDelPaso($taller));
    }

    public function test_terminar_fija_la_fecha_registra_en_bitacora_y_no_se_repite(): void
    {
        $taller = $this->tallerHastaCapacidad();
        $duenio = $this->duenoDe($taller);

        $this->asistente->terminar($taller, $duenio);

        $taller->refresh();

        $this->assertFalse(AsistenteDeAlta::pendiente($taller));
        $this->assertSame('listo', $taller->onboarding_paso);
        $this->assertContains('listo', $this->asistente->alcanzables($taller));

        $fecha = $taller->onboarding_completado_at;
        $this->asistente->terminar($taller, $duenio);

        $this->assertEquals($fecha, $taller->refresh()->onboarding_completado_at);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'taller.onboarding_completado')->count());
    }

    public function test_no_se_puede_terminar_si_falta_un_paso_obligatorio(): void
    {
        $taller = $this->conDatos($this->tallerNuevo());

        $this->expectException(ValidationException::class);

        $this->asistente->terminar($taller, $this->duenoDe($taller));
    }

    public function test_terminar_despues_se_recuerda_en_la_sesion_sin_marcar_el_alta_como_hecha(): void
    {
        $taller = $this->tallerNuevo();

        $this->assertFalse(AsistenteDeAlta::estaPospuesto($taller));

        AsistenteDeAlta::posponer($taller);

        $this->assertTrue(AsistenteDeAlta::estaPospuesto($taller));
        $this->assertTrue(AsistenteDeAlta::pendiente($taller));
    }
}
