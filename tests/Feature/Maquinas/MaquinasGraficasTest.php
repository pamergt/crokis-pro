<?php

namespace Tests\Feature\Maquinas;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Maquinas as PantallaDeMaquinas;
use App\Livewire\Taller\Maquinas\Editor;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Models\Seguridad\Usuario;
use App\Services\Produccion\CapacidadDeMaquinas;
use App\Services\Produccion\GestionDeMaquinas;
use App\Services\Produccion\TiposDeMaquina;
use Database\Seeders\CatalogosSeeder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Máquinas y capacidad con las técnicas de impresión (litografía offset,
 * impresión digital, gran formato y acabados) junto a las textiles.
 */
class MaquinasGraficasTest extends TestCase
{
    use CreaMaquinas;

    private Taller $taller;

    private Usuario $gerente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');

        // Las técnicas reales de la plataforma, con su nombre y su orden.
        $this->seed(CatalogosSeeder::class);

        $this->taller = $this->crearTaller();
        $this->gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);
    }

    // --- Tipos y especificaciones -------------------------------------------------

    public function test_las_tecnicas_graficas_ofrecen_sus_tipos_y_todos_terminan_en_otra(): void
    {
        $esperados = [
            'offset' => ['Prensa offset de 4 colores', 'Prensa offset de 2 colores', 'Procesadora de planchas (CTP)', 'Otra'],
            'digital' => ['Impresora digital de producción', 'Impresora láser a color', 'Fotocopiadora de producción', 'Otra'],
            'gran_formato' => ['Plotter de impresión', 'Impresora UV de cama plana', 'Plotter de corte', 'Otra'],
            'acabados' => ['Guillotina', 'Laminadora', 'Troqueladora', 'Máquina de foil', 'Plegadora', 'Encuadernadora', 'Otra'],
        ];

        foreach ($esperados as $clave => $tipos) {
            $this->assertSame($tipos, TiposDeMaquina::tiposDe($clave));
        }
    }

    public function test_cada_tecnica_grafica_anota_cuatro_especificaciones_sea_cual_sea_el_tipo(): void
    {
        $esperadas = [
            'offset' => ['Formato máximo', 'Colores por pasada', 'Velocidad', 'Gramaje máximo'],
            'digital' => ['Formato máximo', 'Resolución', 'Velocidad (pág/min)', 'Gramaje máximo'],
            'gran_formato' => ['Ancho de impresión', 'Colores', 'Resolución', 'Materiales'],
            'acabados' => ['Ancho o formato de trabajo', 'Capacidad', 'Velocidad', 'Operarios'],
        ];

        foreach ($esperadas as $clave => $etiquetas) {
            foreach (TiposDeMaquina::tiposDe($clave) as $tipo) {
                $this->assertSame($etiquetas, TiposDeMaquina::etiquetasDeEspecificacion($clave, $tipo), "{$clave} · {$tipo}");
            }
        }
    }

    public function test_el_plotter_de_corte_de_gran_formato_no_toma_las_especificaciones_del_de_vinil(): void
    {
        $this->assertSame(['Ancho de corte', 'Fuerza de corte', 'Colores por diseño', 'Sensor de registro'], TiposDeMaquina::etiquetasDeEspecificacion('vinil', 'Plotter de corte'));
        $this->assertSame(['Ancho de impresión', 'Colores', 'Resolución', 'Materiales'], TiposDeMaquina::etiquetasDeEspecificacion('gran_formato', 'Plotter de corte'));
    }

    public function test_las_tecnicas_con_maquinas_suman_las_graficas_despues_de_las_textiles_y_siguen_el_orden_del_catalogo(): void
    {
        $this->assertSame(
            ['serigrafia', 'bordado', 'dtf', 'sublimacion', 'vinil', 'laser', 'offset', 'digital', 'gran_formato', 'acabados'],
            TiposDeMaquina::tecnicas(),
        );

        $this->assertSame(
            ['serigrafia', 'bordado', 'dtf', 'sublimacion', 'vinil', 'laser', 'offset', 'digital', 'gran_formato', 'acabados'],
            TiposDeMaquina::tecnicasDisponibles()->pluck('clave')->all(),
            'sin «dtg», «confeccion» ni «otra», que no llevan máquinas',
        );
    }

    public function test_un_tipo_que_no_es_de_la_lista_de_su_tecnica_grafica_es_un_nombre_libre(): void
    {
        $this->assertFalse(TiposDeMaquina::esLibre('acabados', 'Guillotina'));
        $this->assertTrue(TiposDeMaquina::esLibre('acabados', 'Hendedora de lomos'));
        $this->assertTrue(TiposDeMaquina::esLibre('offset', 'Guillotina'), 'cada técnica tiene su propia lista');
    }

    // --- Editor ---------------------------------------------------------------------

    public function test_el_area_ofrece_las_tecnicas_de_impresion_por_su_nombre(): void
    {
        $this->nueva()
            ->assertSeeInOrder(['Serigrafía', 'Grabado láser', 'Litografía offset', 'Impresión digital', 'Gran formato', 'Corte, laminado y acabados'])
            ->assertDontSee('Otra técnica');
    }

    public function test_elegir_una_tecnica_de_impresion_cambia_la_lista_de_maquinas_y_las_especificaciones(): void
    {
        $this->nueva()
            ->set('tecnica', 'offset')
            ->assertSet('tipo', 'Prensa offset de 4 colores')
            ->assertSet('etiquetas', ['Formato máximo', 'Colores por pasada', 'Velocidad', 'Gramaje máximo'])
            ->assertSee('Procesadora de planchas (CTP)')
            ->assertDontSee('Pulpo manual')
            ->assertDispatched('subtitulo', texto: 'Litografía offset')
            ->set('tecnica', 'acabados')
            ->assertSet('tipo', 'Guillotina')
            ->assertSet('etiquetas', ['Ancho o formato de trabajo', 'Capacidad', 'Velocidad', 'Operarios'])
            ->assertSee('Encuadernadora')
            ->assertDispatched('subtitulo', texto: 'Corte, laminado y acabados');
    }

    public function test_agrega_una_prensa_offset_con_su_capacidad_y_lo_que_habilita(): void
    {
        $this->nueva()
            ->set('tecnica', 'offset')
            ->set('piezas', '1500')
            ->set('horas', '40')
            ->set('valores.0', '70 × 100 cm')
            ->set('valores.1', '4')
            ->assertSee('60,000 pzas / semana')
            ->assertSee('Técnica de litografía offset disponible en tu catálogo y en tus cotizaciones.')
            ->assertSee('Diseños de hasta 4 en esta técnica.')
            ->assertSee('Arte de hasta 70 × 100 cm por pieza.')
            ->assertSee('Suma 60,000 piezas a tu capacidad semanal declarada de litografía offset.')
            ->call('guardar')
            ->assertHasNoErrors();

        $maquina = Maquina::query()->with('tecnica')->sole();

        $this->assertSame('offset', $maquina->tecnica->clave);
        $this->assertSame('Prensa offset de 4 colores', $maquina->nombre);
        $this->assertSame(
            [['Formato máximo', '70 × 100 cm'], ['Colores por pasada', '4'], ['Velocidad', ''], ['Gramaje máximo', '']],
            $maquina->especificaciones,
        );
        $this->assertSame(60_000, CapacidadTecnica::query()->sole()->declarada_piezas_semana);
    }

    public function test_agrega_una_maquina_de_acabados_y_otra_pide_un_nombre_libre(): void
    {
        $this->nueva()
            ->set('tecnica', 'acabados')
            ->set('tipo', 'Máquina de foil')
            ->set('piezas', '300')
            ->set('horas', '20')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->nueva()
            ->set('tecnica', 'acabados')
            ->set('tipo', 'Otra')
            ->set('piezas', '100')
            ->set('horas', '10')
            ->call('guardar')
            ->assertHasErrors(['otra' => 'required'])
            ->set('otra', 'Hendedora de lomos')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(
            ['Máquina de foil', 'Hendedora de lomos'],
            Maquina::query()->whereHas('tecnica', fn ($consulta) => $consulta->where('clave', 'acabados'))->pluck('nombre')->all(),
        );
    }

    public function test_editar_una_maquina_de_gran_formato_la_abre_con_su_tipo_y_sus_etiquetas(): void
    {
        $maquina = $this->maquina($this->taller, 'gran_formato', [
            'nombre' => 'Plotter de corte',
            'tipo' => 'Plotter de corte',
            'especificaciones' => [['Ancho de impresión', '160 cm'], ['Colores', '—'], ['Resolución', '—'], ['Materiales', 'Lona, vinil']],
        ]);

        $this->editando($maquina)
            ->assertSet('tecnica', 'gran_formato')
            ->assertSet('tipo', 'Plotter de corte')
            ->assertSet('etiquetas', ['Ancho de impresión', 'Colores', 'Resolución', 'Materiales'])
            ->assertSet('valores', ['160 cm', '—', '—', 'Lona, vinil']);
    }

    // --- Capacidad y cabecera --------------------------------------------------------------

    public function test_la_capacidad_de_una_tecnica_grafica_sale_en_el_panel_con_su_nombre(): void
    {
        $this->maquina($this->taller, 'digital', ['nombre' => 'Impresora digital de producción', 'tipo' => 'Impresora digital de producción', 'piezas_por_hora' => 600]);
        $this->maquina($this->taller, 'serigrafia');

        $panel = $this->app->make(CapacidadDeMaquinas::class)->panel($this->taller);

        $this->assertSame(['Serigrafía', 'Impresión digital'], array_map(fn ($capacidad) => $capacidad->tecnica, $panel->tecnicas));
        $this->assertSame(24_000, $panel->tecnicas[1]->declarada);
        $this->assertSame(['serigrafia' => 4_000, 'digital' => 24_000], $this->app->make(CapacidadDeMaquinas::class)->vigentePorTecnica($this->taller));
    }

    public function test_la_capacidad_declarada_de_una_tecnica_grafica_se_ajusta_de_a_cincuenta(): void
    {
        $this->maquina($this->taller, 'acabados', ['nombre' => 'Guillotina', 'tipo' => 'Guillotina', 'piezas_por_hora' => 1, 'horas_por_semana' => 40]);

        $gestion = $this->app->make(GestionDeMaquinas::class);
        $capacidad = $gestion->ajustarCapacidad($this->taller, 'acabados', 1, $this->gerente);

        $this->assertSame(100, $capacidad->declarada_piezas_semana, '40 piezas por semana suben a 50 y un paso de 50 más');
    }

    public function test_un_taller_grafico_cuenta_sus_tecnicas_entre_las_graficas(): void
    {
        $this->maquina($this->taller, 'offset', ['nombre' => 'Prensa offset de 4 colores', 'tipo' => 'Prensa offset de 4 colores']);
        $this->maquina($this->taller, 'digital', ['nombre' => 'Impresora láser a color', 'tipo' => 'Impresora láser a color', 'cantidad' => 2]);
        $this->maquina($this->taller, 'acabados', ['nombre' => 'Guillotina', 'tipo' => 'Guillotina', 'activa' => false]);

        $resumen = $this->app->make(CapacidadDeMaquinas::class)->resumen($this->taller);

        $this->assertSame(3, $resumen->maquinas);
        $this->assertSame(2, $resumen->tecnicasActivas);
        $this->assertSame(4, $resumen->tecnicasTotales, 'de las cuatro técnicas de impresión, no de las diez');
        $this->assertSame('3 máquinas · 4 unidades · 2 de 4 técnicas activas', PantallaDeMaquinas::subtitulo($resumen));
    }

    public function test_un_taller_textil_sigue_contando_sus_seis_tecnicas_y_uno_mixto_las_diez(): void
    {
        $textil = $this->crearTaller();
        $this->maquina($textil, 'serigrafia');

        $mixto = $this->crearTaller();
        $this->maquina($mixto, 'serigrafia');
        $this->maquina($mixto, 'offset');

        $capacidad = $this->app->make(CapacidadDeMaquinas::class);

        $this->assertSame(6, $capacidad->resumen($textil)->tecnicasTotales);
        $this->assertSame(10, $capacidad->resumen($mixto)->tecnicasTotales);
    }

    public function test_el_total_de_la_linea_cuenta_las_tecnicas_de_las_que_tiene_maquinas(): void
    {
        $this->assertSame(6, TiposDeMaquina::totalDeLaLinea(['bordado', 'laser']));
        $this->assertSame(4, TiposDeMaquina::totalDeLaLinea(['gran_formato']));
        $this->assertSame(10, TiposDeMaquina::totalDeLaLinea(['bordado', 'acabados']));
        $this->assertSame(10, TiposDeMaquina::totalDeLaLinea([]), 'sin máquinas la cabecera ni se muestra');
    }

    private function nueva(): Testable
    {
        $this->trabajarEn($this->taller, $this->gerente);

        return Livewire::test(Editor::class);
    }

    private function editando(Maquina $maquina): Testable
    {
        $this->trabajarEn($this->taller, $this->gerente);

        return Livewire::test(Editor::class, ['maquina' => $maquina]);
    }
}
