<?php

namespace Tests\Feature\Catalogo;

use App\Enums\CategoriaDeInsumo;
use App\Enums\TipoProducto;
use App\Livewire\Taller\CatalogoServicio;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lo que una imprenta necesita en el catálogo y el inventario: el tipo «material impreso» (sin tallas)
 * que un servicio de imprenta nuevo trae de entrada, y el insumo «papel y cartulina».
 */
class TiposParaImprentaTest extends TestCase
{
    use PreparaCatalogo;

    private Taller $taller;

    private Categoria $serigrafia;

    private Categoria $tarjetas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearListasGlobales();

        // Las listas de prueba son las textiles de siempre: las de imprenta se suman aquí.
        foreach (['offset' => 'Offset', 'digital' => 'Impresión digital', 'gran_formato' => 'Gran formato', 'acabados' => 'Acabados'] as $clave => $nombre) {
            Tecnica::query()->create(['clave' => $clave, 'nombre' => $nombre, 'orden' => 20, 'activa' => true]);
        }

        $this->taller = $this->crearTaller();
        $this->serigrafia = $this->crearCategoria($this->taller, 'Serigrafía');
        $this->tarjetas = $this->crearCategoria($this->taller, 'Tarjetas de presentación', 'digital');
    }

    public function test_el_material_impreso_no_lleva_tallas_y_se_llama_asi(): void
    {
        $this->assertSame('Material impreso', TipoProducto::Impreso->etiqueta());
        $this->assertFalse(TipoProducto::Impreso->llevaTallas());
        $this->assertNull(TipoProducto::Impreso->etiquetaDeTallas());
    }

    public function test_solo_las_tecnicas_de_imprenta_sugieren_material_impreso(): void
    {
        foreach (['offset', 'digital', 'gran_formato', 'acabados'] as $clave) {
            $this->assertSame(TipoProducto::Impreso, TipoProducto::sugeridoPara($clave), $clave);
        }

        foreach (['serigrafia', 'bordado', 'dtf', 'sublimacion', 'vinil', 'laser', 'otra', null] as $clave) {
            $this->assertNull(TipoProducto::sugeridoPara($clave), (string) $clave);
        }
    }

    public function test_el_papel_es_una_categoria_de_insumo_y_queda_al_final_del_selector(): void
    {
        $opciones = CategoriaDeInsumo::opciones();

        $this->assertSame('Papel y cartulina', $opciones['papel']);
        $this->assertSame('papel', array_key_last($opciones));
        $this->assertSame(CategoriaDeInsumo::Prendas, CategoriaDeInsumo::PREDETERMINADA);
    }

    public function test_la_base_acepta_los_valores_nuevos_y_sigue_rechazando_los_que_no_son(): void
    {
        $this->assertStringContainsString("'papel'", $this->definicionDeLaRestriccion('inventario_insumos_categoria_valores'));
        $this->assertStringContainsString("'impreso'", $this->definicionDeLaRestriccion('catalogo_servicios_tipo_producto_valores'));
        $this->assertStringNotContainsString("'cartulina'", $this->definicionDeLaRestriccion('inventario_insumos_categoria_valores'));
    }

    public function test_un_servicio_nuevo_de_una_categoria_de_imprenta_arranca_como_material_impreso(): void
    {
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        // Las categorías salen por orden de creación: la primera es la de serigrafía (playera, como siempre).
        Livewire::test(CatalogoServicio::class)
            ->assertSet('categoria', 'c:'.$this->serigrafia->uuid)
            ->assertSet('tipo', 'playera');

        $this->editor()
            ->set('categoria', 'c:'.$this->tarjetas->uuid)
            ->assertSet('tipo', 'impreso')
            ->assertSet('tallas', [])
            ->set('categoria', 'c:'.$this->serigrafia->uuid)
            ->assertSet('tipo', 'playera')
            ->set('categoria', 't:offset')
            ->assertSet('tipo', 'impreso');
    }

    public function test_un_servicio_que_ya_existe_conserva_su_tipo_al_abrirlo_o_cambiarle_la_categoria(): void
    {
        $servicio = $this->crearServicio($this->serigrafia, 'Playera serigrafía', [
            'tipo_producto' => 'playera',
            'tallas' => ['S', 'M'],
        ], [[1, null, 4_500]]);

        $this->editor($servicio)
            ->assertSet('tipo', 'playera')
            ->set('categoria', 'c:'.$this->tarjetas->uuid)
            ->assertSet('tipo', 'playera')
            ->assertSet('tallas', ['S', 'M']);
    }

    private function editor(?object $servicio = null): Testable
    {
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        return Livewire::test(CatalogoServicio::class, $servicio === null ? [] : ['servicio' => $servicio]);
    }

    private function definicionDeLaRestriccion(string $nombre): string
    {
        return (string) DB::scalar('SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = ?', [$nombre]);
    }
}
