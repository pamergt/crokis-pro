<?php

namespace Tests\Feature\Onboarding;

use App\Livewire\Taller\Onboarding\Maquinas;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Services\Taller\Onboarding\MaquinasDelAsistente;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Asistente de alta → «Máquinas»: el catálogo del asistente traducido a lo
 * que guarda el módulo Máquinas y capacidad.
 */
class OnboardingMaquinasTest extends TestCase
{
    use PreparaAsistente;

    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taller = $this->tallerHastaCapacidad();
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));
    }

    private function paso(): Testable
    {
        return Livewire::test(Maquinas::class);
    }

    /**
     * Agrega una máquina por el formulario.
     *
     * @param  array<string, mixed>  $campos
     */
    private function agregar(Testable $paso, string $tipo, array $campos = []): Testable
    {
        $paso->call('abrir')->set('tipo', $tipo);

        foreach ($campos as $campo => $valor) {
            $paso->set($campo, $valor);
        }

        return $paso->call('guardar')->assertHasNoErrors();
    }

    private function ultima(): Maquina
    {
        return Maquina::query()->with('tecnica')->latest('id')->firstOrFail();
    }

    // --- Pantalla ----------------------------------------------------------------

    public function test_sin_maquinas_ofrece_agregar_una(): void
    {
        $this->paso()
            ->assertSee('Agregá tus máquinas (opcional)')
            ->assertSee('Agregar máquina')
            ->assertSet('formularioAbierto', false)
            ->assertDontSee('Nueva máquina');
    }

    public function test_el_catalogo_tiene_once_grupos_y_cincuenta_y_seis_tipos(): void
    {
        // Los siete de siempre (textiles y de apoyo) y uno por cada técnica de impresión.
        $this->assertCount(11, MaquinasDelAsistente::grupos());
        $this->assertCount(56, MaquinasDelAsistente::tipos());

        $this->paso()->call('abrir')
            ->assertSee('Nueva máquina')
            ->assertSeeHtml('<optgroup label="Planchas y prensas">')
            ->assertSee('Otra — la escribo yo');
    }

    public function test_el_formulario_sugiere_detalles_segun_el_tipo(): void
    {
        $this->paso()->call('abrir')
            ->assertSeeHtml('placeholder="Por ejemplo: ancho máximo, colores, cabezas"')
            ->set('tipo', 'Pulpo manual de serigrafía')
            ->assertSeeHtml('placeholder="Por ejemplo: 6 colores, 4 estaciones"');
    }

    // --- Alta ---------------------------------------------------------------------

    public function test_un_tipo_del_modulo_se_guarda_con_su_tecnica_y_tipo(): void
    {
        $this->agregar($this->paso(), 'Pulpo manual de serigrafía', ['marca' => 'Hix', 'detalles' => '6 colores, 4 estaciones']);

        $maquina = $this->ultima();

        $this->assertSame('serigrafia', $maquina->tecnica->clave);
        $this->assertSame('Pulpo manual', $maquina->tipo);
        $this->assertSame('Pulpo manual', $maquina->nombre);
        $this->assertSame(1, $maquina->cantidad);
        $this->assertTrue($maquina->activa);
        $this->assertSame([['Marca y modelo', 'Hix'], ['Detalles', '6 colores, 4 estaciones']], $maquina->especificaciones);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'maquina.creada')->count());
    }

    public function test_arranca_con_rendimiento_y_horas_razonables_de_su_tecnica(): void
    {
        $this->agregar($this->paso(), 'Bordadora de varias cabezas', ['cantidad' => '2']);

        $maquina = $this->ultima();

        $this->assertSame('bordado', $maquina->tecnica->clave);
        $this->assertSame('Bordadora industrial', $maquina->tipo);
        $this->assertSame(2, $maquina->cantidad);
        $this->assertSame(30, $maquina->piezas_por_hora);
        $this->assertSame(40, $maquina->horas_por_semana);
    }

    public function test_un_tipo_que_el_modulo_no_tiene_se_guarda_con_su_nombre_libre_en_la_tecnica_del_grupo(): void
    {
        $this->agregar($this->paso(), 'Horno de secado (túnel)');

        $maquina = $this->ultima();

        $this->assertSame('serigrafia', $maquina->tecnica->clave);
        $this->assertSame('Horno de secado (túnel)', $maquina->tipo);
    }

    public function test_otra_exige_el_nombre_y_lo_guarda_como_tipo_libre(): void
    {
        $this->paso()->call('abrir')->set('tipo', 'Otra')->call('guardar')
            ->assertHasErrors(['otra'])
            ->assertSee('Escribí el nombre de la máquina.')
            ->set('otra', 'Otra')
            ->call('guardar')
            ->assertHasErrors(['otra'])
            ->set('otra', 'Prensa de tampografía')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('formularioAbierto', false);

        $this->assertSame('Prensa de tampografía', $this->ultima()->tipo);
    }

    public function test_un_equipo_de_apoyo_se_anota_en_la_primera_tecnica_con_maquinas_que_eligio(): void
    {
        $this->agregar($this->paso(), 'Compresor de aire');

        $this->assertSame('serigrafia', $this->ultima()->tecnica->clave);
        $this->assertSame('Compresor de aire', $this->ultima()->tipo);
    }

    public function test_si_ninguna_de_sus_tecnicas_lleva_maquinas_un_equipo_de_apoyo_no_se_puede_anotar(): void
    {
        $this->contexto()->usarPlataforma();
        $taller = $this->conCapacidad($this->conTecnicas($this->conDatos($this->tallerNuevo()), ['confeccion']));
        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->paso()->call('abrir')->set('tipo', 'Máquina plana')->call('guardar')
            ->assertHasErrors(['tipo'])
            ->assertSee('todavía no llevan máquinas en Crokis');

        $this->assertSame(0, Maquina::query()->count());
    }

    public function test_el_tipo_tiene_que_ser_uno_de_la_lista(): void
    {
        $this->paso()->call('abrir')->set('tipo', '')->call('guardar')
            ->assertHasErrors(['tipo'])
            ->assertSee('Elegí el tipo de máquina.')
            ->set('tipo', 'Teletransportador')
            ->call('guardar')
            ->assertHasErrors(['tipo']);

        $this->assertSame(0, Maquina::query()->count());
    }

    public function test_la_cantidad_va_de_uno_a_noventa_y_nueve(): void
    {
        foreach (['0', '100', 'dos', '-1'] as $cantidad) {
            $this->paso()->call('abrir')->set('tipo', 'Mesa de impresión plana')->set('cantidad', $cantidad)
                ->call('guardar')->assertHasErrors(['cantidad']);
        }

        $this->assertSame(0, Maquina::query()->count());
    }

    public function test_el_plan_limita_las_unidades_y_se_muestra_su_mensaje(): void
    {
        $plan = Plan::query()->create(['clave' => 'chico', 'nombre' => 'Plan chico', 'precio_mensual_centavos' => 0, 'precio_anual_centavos' => 0, 'limite_maquinas' => 2]);
        $this->contexto()->usarPlataforma();
        $taller = $this->conCapacidad($this->conTecnicas($this->conDatos($this->tallerNuevo()), ['serigrafia']));
        $taller->suscripcionVigente()->update(['plan_id' => $plan->getKey()]);
        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->paso()->call('abrir')->set('tipo', 'Pulpo manual de serigrafía')->set('cantidad', '3')->call('guardar')
            ->assertHasErrors(['cantidad'])
            ->assertSee('Tu plan permite hasta 2 máquinas. Mejorá tu plan para agregar más.');

        $this->assertSame(0, Maquina::query()->count());
    }

    public function test_agregar_una_maquina_de_una_tecnica_nueva_le_da_su_capacidad(): void
    {
        $this->agregar($this->paso(), 'Grabadora láser de CO2');

        $this->assertTrue(CapacidadTecnica::query()->whereHas('tecnica', fn ($consulta) => $consulta->where('clave', 'laser'))->exists());
    }

    // --- Lista, edición y baja -------------------------------------------------------

    public function test_la_lista_muestra_cada_maquina_con_sus_unidades_y_detalles(): void
    {
        $this->agregar($this->paso(), 'Pulpo manual de serigrafía', ['detalles' => '6 colores']);
        $this->agregar($this->paso(), 'Bordadora de una cabeza', ['cantidad' => '2', 'marca' => 'Tajima']);

        $this->paso()
            ->assertSee('Pulpo manual')
            ->assertSee('1 unidad · 6 colores')
            ->assertSee('Bordadora industrial')
            ->assertSee('2 unidades · Tajima');
    }

    public function test_editar_muestra_lo_guardado_y_conserva_el_rendimiento_y_las_demas_especificaciones(): void
    {
        $this->agregar($this->paso(), 'Pulpo manual de serigrafía', ['marca' => 'Hix']);
        $maquina = $this->ultima();
        $maquina->forceFill([
            'piezas_por_hora' => 90,
            'especificaciones' => [['Estaciones', '6'], ['Marca y modelo', 'Hix']],
        ])->save();

        $this->paso()
            ->call('editar', $maquina->uuid)
            ->assertSet('editando', $maquina->uuid)
            ->assertSet('tipo', 'Pulpo manual de serigrafía')
            ->assertSet('cantidad', '1')
            ->assertSet('marca', 'Hix')
            ->assertSee('Editar máquina')
            ->set('cantidad', '2')
            ->set('marca', 'Hix 2000')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', null)
            ->assertSet('formularioAbierto', false);

        $maquina->refresh();

        $this->assertSame(2, $maquina->cantidad);
        $this->assertSame(90, $maquina->piezas_por_hora);
        $this->assertSame([['Estaciones', '6'], ['Marca y modelo', 'Hix 2000']], $maquina->especificaciones);
        $this->assertSame(1, Maquina::query()->count());
    }

    public function test_editar_una_maquina_de_otro_modulo_con_tipo_libre_no_le_cambia_la_tecnica(): void
    {
        $this->agregar($this->paso(), 'Plotter de corte de vinil');
        $maquina = $this->ultima();
        $maquina->forceFill(['tipo' => 'Plotter de 1,6 m', 'nombre' => 'Plotter de 1,6 m'])->save();

        $this->paso()
            ->call('editar', $maquina->uuid)
            ->assertSet('tipo', 'Otra')
            ->assertSet('otra', 'Plotter de 1,6 m')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame('vinil', $maquina->refresh()->tecnica->clave);
    }

    public function test_el_uuid_de_la_maquina_que_se_edita_no_lo_cambia_el_navegador(): void
    {
        $this->agregar($this->paso(), 'Mesa de impresión plana');

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->paso()->set('editando', $this->ultima()->uuid);
    }

    public function test_eliminar_da_de_baja_la_maquina(): void
    {
        $this->agregar($this->paso(), 'Mesa de impresión plana');
        $maquina = $this->ultima();

        $this->paso()->call('eliminar', $maquina->uuid)->assertHasNoErrors()->assertDontSee('Mesa de impresión plana');

        $this->assertSoftDeleted($maquina);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'maquina.eliminada')->count());
    }

    // --- Navegación ------------------------------------------------------------------

    public function test_continuar_y_omitir_siguen_a_equipo_sin_exigir_maquinas(): void
    {
        $this->paso()->call('continuar')->assertRedirect(route('taller.onboarding', 'equipo'));
        $this->paso()->call('omitir')->assertRedirect(route('taller.onboarding', 'equipo'));

        $this->assertSame('equipo', $this->taller->refresh()->onboarding_paso);
        $this->assertSame(0, Maquina::query()->count());
    }

    public function test_atras_vuelve_a_capacidad_y_guardar_y_salir_deja_el_alta_pendiente(): void
    {
        $this->paso()->call('atras')->assertRedirect(route('taller.onboarding', 'capacidad'));
        $this->paso()->dispatch('onboarding-guardar-y-salir')->assertRedirect(route('taller.inicio'));
    }
}
