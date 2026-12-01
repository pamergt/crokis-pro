<?php

namespace Tests\Feature\Onboarding;

use App\Livewire\Taller\Onboarding\Datos;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Taller;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Asistente de alta → «Datos del taller».
 */
class OnboardingDatosTest extends TestCase
{
    use PreparaAsistente;

    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taller = $this->tallerNuevo();
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));
    }

    private function paso(): Testable
    {
        return Livewire::test(Datos::class);
    }

    public function test_arranca_con_el_nombre_del_taller_y_el_resto_vacio(): void
    {
        $this->paso()
            ->assertSet('nombre', 'Textiles Mixco')
            ->assertSet('direccion', '')
            ->assertSet('cobertura', '')
            ->assertSet('telefono', '')
            ->assertSee('Contanos de tu taller')
            ->assertSee('Ubicación sin fijar');
    }

    public function test_muestra_lo_que_el_taller_ya_tiene_guardado(): void
    {
        $this->conDatos($this->taller);
        $this->taller->forceFill(['horario_texto' => 'Lunes a viernes, 8:00 a 17:00'])->save();

        $this->paso()
            ->assertSet('direccion', '4a calle 8-32, zona 1, Mixco')
            ->assertSet('cobertura', '15')
            ->assertSet('telefono', '5512 8890')
            ->assertSet('horario', 'Lunes a viernes, 8:00 a 17:00');
    }

    public function test_continuar_guarda_los_datos_sigue_a_tecnicas_y_deja_bitacora(): void
    {
        $this->paso()
            ->set('nombre', '  Textiles Mixco S. A.  ')
            ->set('direccion', '4a calle 8-32, zona 1, Mixco')
            ->set('cobertura', 'ciudad')
            ->set('telefono', '+502 5512-8890')
            ->set('horario', 'Lunes a viernes, 8:00 a 17:00')
            ->call('continuar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.onboarding', 'tecnicas'));

        $taller = $this->taller->refresh();

        $this->assertSame('Textiles Mixco S. A.', $taller->nombre);
        $this->assertSame('4a calle 8-32, zona 1, Mixco', $taller->direccion);
        $this->assertSame('ciudad', $taller->radio_entrega);
        $this->assertSame('5512 8890', $taller->telefono);
        $this->assertSame('Lunes a viernes, 8:00 a 17:00', $taller->horario_texto);
        $this->assertSame('tecnicas', $taller->onboarding_paso);
        $this->assertTrue(AsistenteDeAlta::pendiente($taller));

        $registro = RegistroAuditoria::query()->where('evento', 'taller.perfil_actualizado')->firstOrFail();
        $this->assertSame($taller->getKey(), $registro->taller_id);
    }

    public function test_cobertura_y_horario_son_opcionales(): void
    {
        $this->paso()
            ->set('direccion', 'Zona 1, Mixco')
            ->set('telefono', '55128890')
            ->call('continuar')
            ->assertHasNoErrors();

        $taller = $this->taller->refresh();

        $this->assertNull($taller->radio_entrega);
        $this->assertNull($taller->horario_texto);
    }

    public function test_pide_el_nombre_la_direccion_y_un_telefono_de_ocho_digitos(): void
    {
        $this->paso()
            ->set('nombre', '')
            ->set('direccion', '   ')
            ->set('telefono', '5555')
            ->call('continuar')
            ->assertHasErrors(['nombre', 'direccion', 'telefono'])
            ->assertSee('Necesitamos la dirección para ubicar tu taller.')
            ->assertSee('El teléfono debe tener 8 dígitos.')
            ->assertNoRedirect();

        $this->assertNull($this->taller->refresh()->onboarding_paso);
    }

    public function test_la_cobertura_tiene_que_ser_una_de_la_lista(): void
    {
        $this->paso()
            ->set('direccion', 'Zona 1')
            ->set('telefono', '5512 8890')
            ->set('cobertura', '999')
            ->call('continuar')
            ->assertHasErrors(['cobertura']);
    }

    public function test_conserva_como_opcion_un_radio_que_puso_el_equipo_de_crokis(): void
    {
        $this->conDatos($this->taller);
        $this->taller->forceFill(['radio_entrega' => '25'])->save();

        $this->paso()->assertSet('cobertura', '25')->assertSeeHtml('<option value="25">');
    }

    public function test_el_logo_va_al_disco_publico_en_la_carpeta_del_taller_y_reemplaza_al_anterior(): void
    {
        Storage::fake('public');
        $anterior = UploadedFile::fake()->image('viejo.png')->store("talleres/{$this->taller->uuid}", 'public');
        $this->taller->forceFill(['logo_ruta' => $anterior])->save();

        $this->paso()
            ->set('direccion', 'Zona 1, Mixco')
            ->set('telefono', '5512 8890')
            ->set('logo', UploadedFile::fake()->image('logo-mixco.png', 300, 300))
            ->call('continuar')
            ->assertHasNoErrors();

        $nuevo = $this->taller->refresh()->logo_ruta;

        $this->assertStringStartsWith("talleres/{$this->taller->uuid}/", $nuevo);
        Storage::disk('public')->assertExists($nuevo);
        Storage::disk('public')->assertMissing($anterior);
    }

    public function test_un_logo_que_no_es_png_ni_jpg_o_pesa_mas_de_5_mb_se_descarta(): void
    {
        Storage::fake('public');

        foreach ([
            UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
            UploadedFile::fake()->image('grande.png')->size(5121),
        ] as $archivo) {
            $this->paso()
                ->set('logo', $archivo)
                ->assertHasErrors(['logo'])
                ->assertSet('logo', null);
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_guardar_y_salir_guarda_lo_que_esta_bien_deja_lo_demas_y_vuelve_al_workspace(): void
    {
        $this->taller->forceFill(['direccion' => 'Dirección vieja'])->save();

        $this->paso()
            ->set('nombre', 'Textiles Mixco S. A.')
            ->set('direccion', '')
            ->set('telefono', '5555')
            ->set('horario', 'Lunes a viernes')
            ->dispatch('onboarding-guardar-y-salir')
            ->assertRedirect(route('taller.inicio'));

        $taller = $this->taller->refresh();

        $this->assertSame('Textiles Mixco S. A.', $taller->nombre);
        $this->assertSame('Dirección vieja', $taller->direccion);
        $this->assertNull($taller->telefono);
        $this->assertSame('Lunes a viernes', $taller->horario_texto);
        $this->assertTrue(AsistenteDeAlta::estaPospuesto($taller));
        $this->assertTrue(AsistenteDeAlta::pendiente($taller));
    }

    public function test_atras_vuelve_a_la_bienvenida(): void
    {
        $this->paso()->call('atras')->assertRedirect(route('taller.onboarding'));
    }

    public function test_no_se_puede_omitir_un_paso_obligatorio(): void
    {
        $this->paso()->call('omitir')->assertForbidden();
    }
}
