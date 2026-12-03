<?php

namespace Tests\Feature\Catalogo;

use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Services\Catalogo\CaracteristicasPorDefecto;
use App\Services\Catalogo\CatalogoDelTaller;
use App\Services\Catalogo\GestorDeCategorias;
use Database\Seeders\CatalogosSeeder;
use Tests\TestCase;

/**
 * Qué características pide una categoría nueva según su técnica, textil o de
 * impresión, contra las características que siembra CatalogosSeeder.
 */
class CaracteristicasPorDefectoTest extends TestCase
{
    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosSeeder::class);

        $this->taller = $this->crearTaller();
    }

    public function test_las_tecnicas_de_impresion_piden_sus_caracteristicas_en_orden(): void
    {
        $this->assertSame(['medida', 'papel', 'tintas', 'acabado'], CaracteristicasPorDefecto::para('offset'));
        $this->assertSame(['medida', 'papel', 'caras', 'acabado'], CaracteristicasPorDefecto::para('digital'));
        $this->assertSame(['medida', 'material', 'acabado'], CaracteristicasPorDefecto::para('gran_formato'));
        $this->assertSame(['medida', 'acabado'], CaracteristicasPorDefecto::para('acabados'));
    }

    public function test_las_tecnicas_textiles_y_las_categorias_sin_tecnica_propia_piden_lo_de_siempre(): void
    {
        $this->assertSame(['tintas', 'ubicacion'], CaracteristicasPorDefecto::para('serigrafia'));
        $this->assertSame(['hilos', 'posicion', 'puntadas'], CaracteristicasPorDefecto::para('bordado'));
        $this->assertSame(['tamano', 'ubicacion'], CaracteristicasPorDefecto::para('dtf'));
        $this->assertSame(['area', 'color_base'], CaracteristicasPorDefecto::para('sublimacion'));
        $this->assertSame(['vinil', 'nombres'], CaracteristicasPorDefecto::para('vinil'));
        $this->assertSame(['material', 'profundidad'], CaracteristicasPorDefecto::para('laser'));

        foreach (['dtg', 'confeccion', 'otra', 'inexistente', null] as $sinLista) {
            $this->assertSame(['medida', 'acabado'], CaracteristicasPorDefecto::para($sinLista), (string) $sinLista);
        }
    }

    public function test_toda_caracteristica_por_defecto_de_toda_tecnica_sembrada_esta_en_la_lista_sembrada(): void
    {
        $sembradas = Caracteristica::query()->pluck('etiqueta', 'clave');

        foreach (Tecnica::query()->pluck('clave') as $clave) {
            foreach (CaracteristicasPorDefecto::para($clave) as $caracteristica) {
                $this->assertTrue($sembradas->has($caracteristica), "«{$caracteristica}» de «{$clave}» no está sembrada");
            }
        }

        $this->assertSame('Papel y gramaje', $sembradas['papel']);
        $this->assertSame('Impresión a una o dos caras', $sembradas['caras']);
    }

    public function test_las_caracteristicas_de_impresion_traen_su_ejemplo_para_el_formulario(): void
    {
        $this->assertSame('Couché 150 g', Caracteristica::query()->where('clave', 'papel')->sole()->ejemploParaCampo());
        $this->assertSame('Tiro y retiro', Caracteristica::query()->where('clave', 'caras')->sole()->ejemploParaCampo());
    }

    public function test_una_categoria_nueva_con_el_nombre_de_una_tecnica_de_impresion_toma_su_tecnica_y_sus_caracteristicas(): void
    {
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));
        $gestor = $this->app->make(GestorDeCategorias::class);

        $esperadas = [
            'Litografía offset' => ['offset', ['medida', 'papel', 'tintas', 'acabado']],
            'Impresión digital' => ['digital', ['medida', 'papel', 'caras', 'acabado']],
            'Gran formato' => ['gran_formato', ['medida', 'material', 'acabado']],
            'Corte, laminado y acabados' => ['acabados', ['medida', 'acabado']],
        ];

        foreach ($esperadas as $nombre => [$tecnica, $caracteristicas]) {
            $categoria = Categoria::query()->with(['tecnica', 'caracteristicas'])->findOrFail($gestor->crear($nombre)->getKey());

            $this->assertSame($tecnica, $categoria->tecnica->clave, $nombre);
            $this->assertSame($caracteristicas, $categoria->caracteristicas->pluck('clave')->all(), $nombre);
        }
    }

    public function test_una_tecnica_de_impresion_sin_categoria_ofrece_sus_caracteristicas_en_el_formulario_del_servicio(): void
    {
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));
        $catalogo = $this->app->make(CatalogoDelTaller::class);

        $this->assertContains(
            ['valor' => 't:offset', 'etiqueta' => 'Litografía offset'],
            $catalogo->opcionesDeCategoria(),
        );
        $this->assertSame(
            ['Medida de la pieza', 'Papel y gramaje', 'Impresión a una o dos caras', 'Acabado'],
            $catalogo->caracteristicasDe('t:digital')->pluck('etiqueta')->all(),
        );
    }
}
