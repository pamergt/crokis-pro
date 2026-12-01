<?php

namespace Tests\Feature\Onboarding;

use App\Livewire\Taller\Onboarding\Verificacion;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Taller;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Asistente de alta → «Verificación»: el documento va al disco privado y el
 * paso cierra el asistente.
 */
class OnboardingVerificacionTest extends TestCase
{
    use PreparaAsistente;

    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->taller = $this->tallerHastaCapacidad();
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));
    }

    private function paso(): Testable
    {
        return Livewire::test(Verificacion::class);
    }

    private function subir(Testable $paso, ?UploadedFile $archivo = null): Testable
    {
        return $paso->set('documento', $archivo ?? UploadedFile::fake()->create('patente-comercio.pdf', 1800, 'application/pdf'));
    }

    public function test_sin_documento_muestra_donde_subirlo_y_lo_que_gana_el_taller(): void
    {
        $this->paso()
            ->assertSee('Subí tu patente de comercio o RTU')
            ->assertSee('PDF o imagen, hasta 10 MB')
            ->assertSee('Qué gana tu taller');
    }

    public function test_el_documento_va_al_disco_privado_en_la_carpeta_del_taller_y_queda_pendiente(): void
    {
        $this->subir($this->paso())
            ->assertHasNoErrors()
            ->assertSet('documento', null)
            ->assertSee('patente-comercio.pdf')
            ->assertSee('listo para revisión');

        $taller = $this->taller->refresh();

        $this->assertSame('pendiente', $taller->verificacion_estado);
        $this->assertSame('patente-comercio.pdf', $taller->verificacion_documento_nombre);
        $this->assertNotNull($taller->verificacion_enviada_at);
        $this->assertStringStartsWith("talleres/{$taller->uuid}/verificacion/", $taller->verificacion_documento_ruta);
        Storage::disk('local')->assertExists($taller->verificacion_documento_ruta);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'taller.verificacion_enviada')->count());
    }

    public function test_acepta_pdf_png_y_jpg_de_hasta_10_mb(): void
    {
        foreach ([
            UploadedFile::fake()->create('rtu.pdf', 10240, 'application/pdf'),
            UploadedFile::fake()->image('rtu.png'),
            UploadedFile::fake()->image('rtu.jpg'),
        ] as $archivo) {
            $this->subir($this->paso(), $archivo)->assertHasNoErrors();
        }
    }

    public function test_un_archivo_de_mas_de_10_mb_o_de_otro_tipo_se_rechaza_sin_guardarlo(): void
    {
        foreach ([
            UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf'),
            UploadedFile::fake()->create('documento.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            UploadedFile::fake()->create('script.php', 10, 'text/x-php'),
        ] as $archivo) {
            $this->subir($this->paso(), $archivo)->assertHasErrors(['documento'])->assertSet('documento', null);
        }

        $this->subir($this->paso(), UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf'))
            ->assertSee('Ese archivo pesa más de 10 MB. Probá con un PDF más liviano.');

        $this->assertNull($this->taller->refresh()->verificacion_documento_ruta);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_subir_otro_reemplaza_al_anterior(): void
    {
        $paso = $this->subir($this->paso());
        $primero = $this->taller->refresh()->verificacion_documento_ruta;

        $this->subir($paso, UploadedFile::fake()->image('rtu.png'));

        $segundo = $this->taller->refresh()->verificacion_documento_ruta;

        $this->assertNotSame($primero, $segundo);
        Storage::disk('local')->assertMissing($primero);
        Storage::disk('local')->assertExists($segundo);
    }

    public function test_quitar_borra_el_archivo_mientras_este_pendiente(): void
    {
        $paso = $this->subir($this->paso());
        $ruta = $this->taller->refresh()->verificacion_documento_ruta;

        $paso->call('quitar')->assertHasNoErrors()->assertSee('Subí tu patente de comercio o RTU');

        $taller = $this->taller->refresh();

        $this->assertNull($taller->verificacion_documento_ruta);
        $this->assertNull($taller->verificacion_estado);
        Storage::disk('local')->assertMissing($ruta);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'taller.verificacion_retirada')->count());
    }

    public function test_un_documento_que_ya_esta_en_revision_no_se_puede_quitar_ni_cambiar(): void
    {
        $paso = $this->subir($this->paso());
        $ruta = $this->taller->refresh()->verificacion_documento_ruta;
        $this->taller->forceFill(['verificacion_estado' => 'en_revision'])->save();

        $paso->call('quitar')->assertHasErrors(['documento']);
        $this->subir($paso, UploadedFile::fake()->image('otro.png'))->assertHasErrors(['documento']);

        $this->assertSame($ruta, $this->taller->refresh()->verificacion_documento_ruta);
        Storage::disk('local')->assertExists($ruta);
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->paso()->assertSee('en revisión');
    }

    public function test_continuar_cierra_el_asistente_y_lleva_al_resumen(): void
    {
        $this->paso()->call('continuar')->assertRedirect(route('taller.onboarding', 'listo'));

        $taller = $this->taller->refresh();

        $this->assertFalse(AsistenteDeAlta::pendiente($taller));
        $this->assertSame('listo', $taller->onboarding_paso);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'taller.onboarding_completado')->count());
    }

    public function test_omitir_tambien_cierra_el_asistente_sin_documento(): void
    {
        $this->paso()->call('omitir')->assertRedirect(route('taller.onboarding', 'listo'));

        $this->assertFalse(AsistenteDeAlta::pendiente($this->taller->refresh()));
        $this->assertNull($this->taller->verificacion_documento_ruta);
    }

    public function test_atras_vuelve_a_equipo(): void
    {
        $this->paso()->call('atras')->assertRedirect(route('taller.onboarding', 'equipo'));
    }
}
