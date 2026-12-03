<?php

namespace Tests\Feature\Onboarding;

use App\Livewire\Taller\Onboarding;
use App\Livewire\Taller\Onboarding\Capacidad;
use App\Livewire\Taller\Onboarding\Maquinas;
use App\Livewire\Taller\Onboarding\Tecnicas;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Services\Taller\Onboarding\CapacidadDelAsistente;
use App\Services\Taller\Onboarding\MaquinasDelAsistente;
use App\Services\Taller\Onboarding\ResumenDeAlta;
use App\Services\Taller\Onboarding\TecnicasDelAsistente;
use Database\Seeders\CatalogosSeeder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Asistente de alta de un taller de impresión: las técnicas gráficas
 * (litografía offset, impresión digital, gran formato y acabados) se eligen,
 * se les declara capacidad y sus equipos se anotan como máquinas.
 */
class OnboardingImprentaTest extends TestCase
{
    use PreparaAsistente;

    private const GRAFICAS = ['offset', 'digital', 'gran_formato', 'acabados'];

    protected function setUp(): void
    {
        parent::setUp();

        // El catálogo real de la plataforma, con las trece técnicas.
        $this->seed(CatalogosSeeder::class);
    }

    /**
     * Un taller de impresión con sus datos y las técnicas que se pasen ya elegidas y con capacidad.
     *
     * @param  list<string>  $tecnicas
     */
    private function imprenta(array $tecnicas = self::GRAFICAS): Taller
    {
        $taller = $this->conCapacidad($this->conTecnicas($this->conDatos($this->tallerNuevo(['nombre' => 'Visión Gráfica'])), $tecnicas));

        $this->trabajarEn($taller, $this->duenoDe($taller));

        return $taller;
    }

    private function paso(): Testable
    {
        return Livewire::test(Maquinas::class);
    }

    private function ultima(): Maquina
    {
        return Maquina::query()->with('tecnica')->latest('id')->firstOrFail();
    }

    // --- Técnicas ---------------------------------------------------------------------

    public function test_ofrece_las_tecnicas_de_impresion_con_su_nombre_y_antes_de_otra_tecnica(): void
    {
        $this->imprenta();

        Livewire::test(Tecnicas::class)
            ->assertSee('Litografía offset')
            ->assertSee('Impresión digital')
            ->assertSee('Gran formato')
            ->assertSee('Corte, laminado y acabados')
            ->assertSee('Otra técnica');

        $this->assertSame(
            ['serigrafia', 'dtf', 'dtg', 'sublimacion', 'bordado', 'vinil', 'laser', 'confeccion', 'offset', 'digital', 'gran_formato', 'acabados', 'otra'],
            array_keys($this->app->make(TecnicasDelAsistente::class)->disponibles()),
        );
    }

    public function test_una_tecnica_de_impresion_desactivada_en_el_catalogo_no_se_ofrece(): void
    {
        $this->imprenta();
        Tecnica::query()->where('clave', 'gran_formato')->update(['activa' => false]);

        Livewire::test(Tecnicas::class)
            ->assertDontSee('Gran formato')
            ->call('alternar', 'gran_formato')
            ->assertSet('elegidas', ['offset', 'digital', 'acabados']);
    }

    public function test_marcarlas_y_continuar_las_guarda_en_el_orden_del_diseno(): void
    {
        $taller = $this->imprenta([]);

        Livewire::test(Tecnicas::class)
            ->call('alternar', 'acabados')
            ->call('alternar', 'digital')
            ->call('alternar', 'serigrafia')
            ->call('continuar')
            ->assertRedirect(route('taller.onboarding', 'capacidad'));

        $taller->refresh()->mergeCasts(['onboarding_tecnicas' => 'array']);

        $this->assertSame(['serigrafia', 'digital', 'acabados'], $taller->onboarding_tecnicas);
    }

    public function test_el_resumen_nombra_las_tecnicas_elegidas(): void
    {
        $taller = $this->imprenta(['offset', 'digital']);

        $tecnicas = collect($this->app->make(ResumenDeAlta::class)->de($taller)['configurado'])->firstWhere('etiqueta', 'Técnicas');

        $this->assertSame('Litografía offset y impresión digital', $tecnicas['valor']);
    }

    // --- Capacidad ----------------------------------------------------------------------

    public function test_pide_la_capacidad_de_cada_tecnica_de_impresion_con_sus_limites(): void
    {
        $this->imprenta();

        Livewire::test(Capacidad::class)
            ->assertSee('Formato máximo de pliego')
            ->assertSee('Máximo de colores')
            ->assertSee('Ancho máximo de impresión')
            ->assertSee('Formato máximo de trabajo')
            ->assertDontSee('Área máxima de bordado')
            ->assertSet('capacidades.offset.limites', ['', ''])
            ->assertSet('capacidades.digital.limites', [''])
            ->assertSet('capacidades.gran_formato.limites', [''])
            ->assertSet('capacidades.acabados.limites', ['']);
    }

    public function test_continuar_crea_la_capacidad_de_cada_tecnica_de_impresion_con_sus_limites(): void
    {
        $taller = $this->conDatos($this->tallerNuevo());
        $this->conTecnicas($taller, self::GRAFICAS);
        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(Capacidad::class)
            ->set('capacidades.offset.piezas', '20,000')
            ->set('capacidades.offset.limites.0', '70 x 100')
            ->set('capacidades.offset.limites.1', '4')
            ->set('capacidades.digital.piezas', '8000')
            ->set('capacidades.digital.limites.0', '32 x 45 cm')
            ->set('capacidades.gran_formato.piezas', '300')
            ->set('capacidades.gran_formato.limites.0', '160')
            ->set('capacidades.acabados.piezas', '5000')
            ->call('continuar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.onboarding', 'maquinas'));

        $capacidades = CapacidadTecnica::query()->with('tecnica')->get()->keyBy(fn (CapacidadTecnica $capacidad): string => $capacidad->tecnica->clave);

        $this->assertEqualsCanonicalizing(self::GRAFICAS, $capacidades->keys()->all());
        $this->assertSame(20_000, $capacidades['offset']->declarada_piezas_semana);
        $this->assertSame([['Formato máx.', '70 x 100 cm'], ['Máx. colores', '4']], $capacidades['offset']->limites);
        $this->assertSame([['Formato máx.', '32 x 45 cm']], $capacidades['digital']->limites);
        $this->assertSame([['Ancho máx.', '160 cm']], $capacidades['gran_formato']->limites);
        $this->assertSame([], $capacidades['acabados']->limites);
        $this->assertSame(33_300, $this->app->make(CapacidadDelAsistente::class)->totalDeclarado($taller));
    }

    // --- Máquinas -----------------------------------------------------------------------

    public function test_el_formulario_de_maquinas_ofrece_un_grupo_por_cada_tecnica_de_impresion(): void
    {
        $this->imprenta();

        $this->paso()->call('abrir')
            ->assertSeeHtml('<optgroup label="Litografía offset">')
            ->assertSeeHtml('<optgroup label="Impresión digital">')
            ->assertSeeHtml('<optgroup label="Gran formato">')
            ->assertSeeHtml('<optgroup label="Corte, laminado y acabados">')
            ->assertSeeHtml('<option value="Procesadora de planchas (CTP)">')
            ->assertSeeHtml('<option value="Encuadernadora">');
    }

    public function test_cada_tipo_de_impresion_se_guarda_con_su_tecnica_y_su_tipo_del_modulo(): void
    {
        $this->imprenta();

        $esperados = [
            'Prensa offset de 4 colores' => 'offset',
            'Prensa offset de 2 colores' => 'offset',
            'Procesadora de planchas (CTP)' => 'offset',
            'Impresora digital de producción' => 'digital',
            'Impresora láser a color' => 'digital',
            'Fotocopiadora de producción' => 'digital',
            'Plotter de impresión' => 'gran_formato',
            'Impresora UV de cama plana' => 'gran_formato',
            'Plotter de corte' => 'gran_formato',
            'Guillotina' => 'acabados',
            'Laminadora' => 'acabados',
            'Troqueladora' => 'acabados',
            'Máquina de foil' => 'acabados',
            'Plegadora' => 'acabados',
            'Encuadernadora' => 'acabados',
        ];

        foreach ($esperados as $tipo => $tecnica) {
            $this->paso()->call('abrir')->set('tipo', $tipo)->call('guardar')->assertHasNoErrors();

            $maquina = $this->ultima();

            $this->assertSame($tecnica, $maquina->tecnica->clave, $tipo);
            $this->assertSame($tipo, $maquina->tipo, $tipo);
            $this->assertSame($tipo, $maquina->nombre, $tipo);
        }

        $this->assertSame(15, Maquina::query()->count());
    }

    public function test_cada_tecnica_de_impresion_arranca_con_su_rendimiento_y_sus_horas(): void
    {
        $this->imprenta();

        foreach (['Prensa offset de 4 colores' => [1500, 40], 'Impresora digital de producción' => [600, 40], 'Plotter de impresión' => [20, 40], 'Guillotina' => [500, 40]] as $tipo => [$piezas, $horas]) {
            $this->paso()->call('abrir')->set('tipo', $tipo)->call('guardar')->assertHasNoErrors();

            $this->assertSame($piezas, $this->ultima()->piezas_por_hora, $tipo);
            $this->assertSame($horas, $this->ultima()->horas_por_semana, $tipo);
        }
    }

    public function test_un_equipo_de_apoyo_o_otra_se_anota_en_la_primera_tecnica_de_impresion_que_eligio(): void
    {
        $this->imprenta(['digital', 'acabados']);

        $this->paso()->call('abrir')->set('tipo', 'Compresor de aire')->call('guardar')->assertHasNoErrors();

        $this->assertSame('digital', $this->ultima()->tecnica->clave);
        $this->assertSame('Compresor de aire', $this->ultima()->tipo);
        $this->assertSame(600, $this->ultima()->piezas_por_hora);

        $this->paso()->call('abrir')->set('tipo', 'Otra')->set('otra', 'Cortadora de lomos')->call('guardar')->assertHasNoErrors();

        $this->assertSame('digital', $this->ultima()->tecnica->clave);
        $this->assertSame('Cortadora de lomos', $this->ultima()->tipo);
    }

    public function test_agregar_una_maquina_de_impresion_le_da_su_capacidad_a_la_tecnica(): void
    {
        $this->imprenta(['digital']);
        CapacidadTecnica::query()->delete();

        $this->paso()->call('abrir')->set('tipo', 'Impresora láser a color')->set('cantidad', '2')->call('guardar')->assertHasNoErrors();

        $capacidad = CapacidadTecnica::query()->with('tecnica')->sole();

        $this->assertSame('digital', $capacidad->tecnica->clave);
        $this->assertSame(48_000, $capacidad->declarada_piezas_semana, '600 piezas por hora, 40 horas y 2 unidades');
    }

    public function test_editar_una_maquina_de_impresion_vuelve_a_su_tipo_del_asistente(): void
    {
        $this->imprenta();

        $this->paso()->call('abrir')->set('tipo', 'Plotter de corte')->call('guardar')->assertHasNoErrors();
        $plotter = $this->ultima();

        $this->paso()->call('abrir')->set('tipo', 'Guillotina')->set('marca', 'Polar')->call('guardar')->assertHasNoErrors();
        $guillotina = $this->ultima();

        $this->paso()->call('editar', $plotter->uuid)->assertSet('tipo', 'Plotter de corte');
        $this->paso()->call('editar', $guillotina->uuid)->assertSet('tipo', 'Guillotina')->assertSet('marca', 'Polar');
    }

    public function test_el_plotter_de_corte_de_vinil_y_el_de_gran_formato_no_se_confunden(): void
    {
        $this->imprenta(['vinil', 'gran_formato']);

        $this->paso()->call('abrir')->set('tipo', 'Plotter de corte de vinil')->call('guardar')->assertHasNoErrors();
        $vinil = $this->ultima();
        $this->paso()->call('abrir')->set('tipo', 'Plotter de corte')->call('guardar')->assertHasNoErrors();
        $grande = $this->ultima();

        $this->assertSame('vinil', $vinil->tecnica->clave);
        $this->assertSame('gran_formato', $grande->tecnica->clave);
        $this->assertSame('Plotter de corte', $vinil->tipo);
        $this->assertSame('Plotter de corte', $grande->tipo);
        $this->assertSame('Plotter de corte 2', $grande->nombre, 'mismo tipo del módulo en otra técnica: el nombre se numera por taller');

        $this->paso()->call('editar', $vinil->uuid)->assertSet('tipo', 'Plotter de corte de vinil');
        $this->paso()->call('editar', $grande->uuid)->assertSet('tipo', 'Plotter de corte');
    }

    public function test_la_pista_de_detalles_sugiere_lo_que_se_anota_de_una_maquina_de_impresion(): void
    {
        $this->assertSame('Por ejemplo: pliego 70 x 100 cm, 4 colores', MaquinasDelAsistente::pista('Prensa offset de 4 colores'));
        $this->assertSame('Por ejemplo: corte de 90 cm', MaquinasDelAsistente::pista('Guillotina'));
        $this->assertSame('Por ejemplo: ancho máximo, colores, cabezas', MaquinasDelAsistente::pista('Laminadora'));
    }

    // --- Bienvenida -----------------------------------------------------------------------

    public function test_la_bienvenida_no_habla_solo_de_tecnicas_textiles(): void
    {
        $taller = $this->tallerNuevo();
        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(Onboarding::class)
            ->assertSee('Serigrafía, bordado, litografía offset, impresión digital… lo que ofrezcás.')
            ->assertDontSee('vinil textil');
    }
}
