<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Configuracion\Perfil;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Models\Seguridad\Rol;
use App\Services\Auditoria\Bitacora;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Configuración → Perfil del taller.
 */
class ConfiguracionPerfilTest extends TestCase
{
    public function test_muestra_los_datos_del_taller_en_solo_lectura(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding', 'direccion' => '5a avenida 12-40', 'radio_entrega' => '15', 'zonas_entrega' => ['Zona 9']]);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(Perfil::class)
            ->assertSet('editando', false)
            ->assertSet('nombre', 'Mono Branding')
            ->assertSet('direccion', '5a avenida 12-40')
            ->assertSet('radioEntrega', '15')
            ->assertSet('zonas', ['Zona 9'])
            ->assertSee('Solo el dueño y los administradores pueden editar esta configuración.')
            ->assertDontSee('Guardar cambios');
    }

    public function test_guardar_persiste_el_perfil_los_horarios_y_deja_bitacora(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Taller Viejo']);
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);

        $this->trabajarEn($taller, $gerente);

        $this->perfilEnEdicion()
            ->set('nombre', '  Taller Nuevo  ')
            ->set('descripcion', 'Serigrafía y bordado.')
            ->set('direccion', '5a avenida 12-40, zona 9')
            ->set('radioEntrega', 'pais')
            ->set('zonas', ['Zona 4', 'Mixco'])
            ->set('telefono', '+502 2245-8890')
            ->set('whatsapp', '55482210')
            ->set('correo', 'Hola@TallerNuevo.gt')
            ->set('horarios.1', ['abierto' => true, 'desde' => '08:00', 'hasta' => '17:30'])
            ->set('horarios.6', ['abierto' => true, 'desde' => '08:00', 'hasta' => '12:00'])
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.configuracion'));

        $taller->refresh();

        $this->assertSame('Taller Nuevo', $taller->nombre);
        $this->assertSame('Serigrafía y bordado.', $taller->descripcion);
        $this->assertSame('pais', $taller->radio_entrega);
        $this->assertSame(['Zona 4', 'Mixco'], $taller->zonas_entrega);
        $this->assertSame('2245 8890', $taller->telefono);
        $this->assertSame('5548 2210', $taller->whatsapp);
        $this->assertSame('hola@tallernuevo.gt', $taller->correo);

        $horarios = $taller->horarios()->get()->keyBy('dia_semana');

        $this->assertCount(7, $horarios);
        $this->assertTrue($horarios[1]->abierto);
        $this->assertSame('17:30:00', $horarios[1]->hasta);
        $this->assertSame('12:00:00', $horarios[6]->hasta);
        $this->assertFalse($horarios[7]->abierto);
        $this->assertNull($horarios[7]->desde);

        $registro = RegistroAuditoria::query()->where('evento', 'taller.perfil_actualizado')->sole();

        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($taller->id, $registro->taller_id);
        $this->assertSame($gerente->id, $registro->usuario_id);
        $this->assertSame(['antes' => 'Taller Viejo', 'despues' => 'Taller Nuevo'], $registro->datos['nombre']);
        $this->assertStringContainsString('horarios', $registro->detalle);
    }

    public function test_guardar_sin_cambios_no_deja_bitacora_y_vuelve_a_solo_lectura(): void
    {
        $taller = $this->crearTaller();

        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->perfilEnEdicion()->call('guardar')->assertHasNoErrors()->assertSet('editando', false);
        $this->perfilEnEdicion()->call('guardar')->assertHasNoErrors();

        // La primera vez crea los siete días (todos cerrados); la segunda ya no cambia nada.
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'taller.perfil_actualizado')->count());
    }

    public function test_guardar_valida_y_no_persiste_lo_que_esta_mal(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Taller Intacto', 'telefono' => '2245 8890']);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->perfilEnEdicion()
            ->set('nombre', '   ')
            ->set('descripcion', str_repeat('a', 181))
            ->set('radioEntrega', '40')
            ->set('zonas', ['Zona inventada'])
            ->set('telefono', '2245')
            ->set('whatsapp', 'no tengo')
            ->set('correo', 'no-es-correo')
            ->set('horarios.1', ['abierto' => true, 'desde' => '', 'hasta' => ''])
            ->set('horarios.2', ['abierto' => true, 'desde' => '17:00', 'hasta' => '08:00'])
            ->call('guardar')
            ->assertHasErrors(['nombre', 'descripcion', 'radioEntrega', 'zonas.0', 'telefono', 'whatsapp', 'correo', 'horarios.1.desde', 'horarios.1.hasta', 'horarios.2.hasta'])
            ->assertSet('editando', true)
            ->assertSee('El nombre del taller no puede quedar vacío.')
            ->assertSee('Poné un teléfono de 8 dígitos.')
            ->assertSee('Revisá los campos marcados: hay datos que no podemos guardar así.')
            ->assertSee('Corregí lo marcado en rojo y volvé a guardar.');

        $this->assertSame('Taller Intacto', $taller->refresh()->nombre);
        $this->assertSame('2245 8890', $taller->telefono);
        $this->assertSame(0, $taller->horarios()->count());
        $this->assertSame(0, RegistroAuditoria::query()->where('categoria', Bitacora::CATEGORIA_TALLER)->count());
    }

    public function test_un_dia_cerrado_no_exige_ni_guarda_horas(): void
    {
        $taller = $this->crearTaller();

        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->perfilEnEdicion()
            ->set('horarios.3', ['abierto' => false, 'desde' => '25:99', 'hasta' => ''])
            ->call('guardar')
            ->assertHasNoErrors();

        $miercoles = $taller->horarios()->where('dia_semana', 3)->sole();

        $this->assertFalse($miercoles->abierto);
        $this->assertNull($miercoles->desde);
    }

    public function test_cancelar_descarta_los_cambios(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Taller Intacto']);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->perfilEnEdicion()
            ->set('nombre', 'Otro nombre')
            ->call('cancelar')
            ->assertSet('editando', false)
            ->assertSet('nombre', 'Taller Intacto');

        $this->assertSame('Taller Intacto', $taller->refresh()->nombre);
    }

    public function test_el_logo_se_guarda_en_la_carpeta_del_taller_y_reemplaza_al_anterior(): void
    {
        Storage::fake('public');
        $taller = $this->crearTaller();
        $anterior = "talleres/{$taller->uuid}/viejo.png";
        Storage::disk('public')->put($anterior, 'viejo');
        $taller->update(['logo_ruta' => $anterior]);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->perfilEnEdicion()
            ->set('logo', UploadedFile::fake()->image('logo.png', 300, 300))
            ->assertHasNoErrors()
            ->call('guardar')
            ->assertHasNoErrors();

        $ruta = $taller->refresh()->logo_ruta;

        $this->assertNotSame($anterior, $ruta);
        $this->assertStringStartsWith("talleres/{$taller->uuid}/", $ruta);
        $this->assertStringEndsWith('.png', $ruta);
        Storage::disk('public')->assertExists($ruta);
        Storage::disk('public')->assertMissing($anterior);
        $this->assertTrue(RegistroAuditoria::query()->where('evento', 'taller.perfil_actualizado')->where('detalle', 'like', '%logo%')->exists());
    }

    public function test_un_logo_que_no_es_imagen_o_pesa_demasiado_se_rechaza_al_subirlo(): void
    {
        Storage::fake('public');
        $taller = $this->crearTaller();

        $this->trabajarEn($taller, $this->duenoDe($taller));

        $archivos = [
            UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
            UploadedFile::fake()->image('logo.png')->size(5121),
        ];

        foreach ($archivos as $archivo) {
            $this->perfilEnEdicion()
                ->set('logo', $archivo)
                ->assertHasErrors('logo')
                ->assertSet('logo', null)
                ->call('guardar');
        }

        $this->assertNull($taller->refresh()->logo_ruta);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_quien_ve_la_configuracion_sin_permiso_de_editar_no_puede_editar_ni_guardar(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Taller Intacto']);
        $this->quitarPermiso(ClaveRol::Gerente, 'taller.editar');

        $this->trabajarEn($taller, $this->crearMiembro($taller, ClaveRol::Gerente));

        Livewire::test(Perfil::class)
            ->assertOk()
            ->assertDontSeeHtml('wire:click="editar"')
            ->call('editar')
            ->assertForbidden();

        Livewire::test(Perfil::class)->set('nombre', 'Hackeado')->call('guardar')->assertForbidden();
        Livewire::test(Perfil::class)->set('logo', UploadedFile::fake()->image('logo.png'))->assertForbidden();

        $this->assertSame('Taller Intacto', $taller->refresh()->nombre);
    }

    public function test_el_navegador_no_puede_activar_el_modo_edicion_ni_guardar_fuera_de_el(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Taller Intacto']);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(Perfil::class)->set('nombre', 'Sin editar')->call('guardar')->assertHasNoErrors();

        $this->assertSame('Taller Intacto', $taller->refresh()->nombre);
    }

    public function test_guardar_no_toca_a_otro_taller(): void
    {
        $propio = $this->crearTaller(['nombre' => 'Taller Propio']);
        $ajeno = $this->crearTaller(['nombre' => 'Taller Ajeno', 'telefono' => '2222 2222']);
        TallerHorario::query()->create(['taller_id' => $ajeno->id, 'dia_semana' => 1, 'abierto' => true, 'desde' => '09:00', 'hasta' => '18:00']);

        $this->trabajarEn($propio, $this->duenoDe($propio));

        $this->perfilEnEdicion()
            ->set('nombre', 'Taller Propio Renombrado')
            ->set('telefono', '5555 5555')
            ->set('horarios.1', ['abierto' => true, 'desde' => '07:00', 'hasta' => '15:00'])
            ->call('guardar')
            ->assertHasNoErrors();

        $this->contexto()->usarPlataforma();

        $this->assertSame('Taller Ajeno', $ajeno->refresh()->nombre);
        $this->assertSame('2222 2222', $ajeno->telefono);
        $this->assertSame('09:00:00', TallerHorario::query()->where('taller_id', $ajeno->id)->sole()->desde);
        $this->assertSame(0, RegistroAuditoria::query()->where('taller_id', $ajeno->id)->count());
        $this->assertSame('07:00:00', TallerHorario::query()->where('taller_id', $propio->id)->where('dia_semana', 1)->sole()->desde);
    }

    // --- Ayudas -------------------------------------------------------------

    /**
     * Como en una petición real, el taller llega leído de la base, con sus valores por defecto.
     */
    protected function crearTaller(array $atributos = [], ?Plan $plan = null): Taller
    {
        return parent::crearTaller($atributos, $plan)->refresh();
    }

    private function perfilEnEdicion(): Testable
    {
        return Livewire::test(Perfil::class)->call('editar')->assertSet('editando', true);
    }

    private function quitarPermiso(ClaveRol $clave, string $permiso): void
    {
        $rol = Rol::porClave($clave);

        $rol->sincronizarPermisos($rol->permisos()->where('clave', '!=', $permiso)->pluck('seguridad.permisos.id')->all());
    }
}
