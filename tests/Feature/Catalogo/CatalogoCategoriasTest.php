<?php

namespace Tests\Feature\Catalogo;

use App\Enums\ClaveRol;
use App\Livewire\Taller\CatalogoServicio;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Catalogo\CatalogoDelTaller;
use App\Services\Catalogo\GestorDeCategorias;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Categorías del catálogo: la ventana «Nueva categoría» y la de
 * «Características de …», con lo que heredan los servicios.
 */
class CatalogoCategoriasTest extends TestCase
{
    use PreparaCatalogo;

    private Taller $taller;

    private Taller $ajeno;

    private Categoria $serigrafia;

    private Servicio $playera;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearListasGlobales();

        $this->taller = $this->crearTaller();
        $this->ajeno = $this->crearTaller();

        $this->serigrafia = $this->crearCategoria($this->taller, 'Serigrafía');
        $this->playera = $this->crearServicio($this->serigrafia, 'Playera serigrafía 1 color', ['valores_caracteristicas' => ['tintas' => '1 tinta']]);
        $this->crearServicio($this->serigrafia, 'Bolsa de manta');
        $this->crearCategoria($this->ajeno, 'Impresión directa a prenda', 'dtg');
    }

    // --- Nueva categoría ---------------------------------------------------------

    public function test_el_selector_ofrece_las_categorias_del_taller_las_tecnicas_sin_categoria_y_crear_una_nueva(): void
    {
        $opciones = $this->editor()->viewData('opcionesDeCategoria');

        $this->assertSame(['c:'.$this->serigrafia->uuid, 't:bordado', 't:dtf', 't:sublimacion', 't:vinil', 't:laser', 't:dtg', 't:otra'], array_column($opciones, 'valor'));
        $this->assertSame(['Serigrafía', 'Bordado', 'Transfer DTF', 'Sublimación', 'Vinil textil', 'Grabado láser', 'Impresión directa a la prenda', 'Otra técnica'], array_column($opciones, 'etiqueta'));

        $this->editor()->assertSee('+ Crear categoría nueva…');
    }

    public function test_elegir_crear_categoria_nueva_abre_la_ventana_y_deja_la_seleccion_donde_estaba(): void
    {
        $this->editor()
            ->set('categoria', 'nueva')
            ->assertSet('categoria', 'c:'.$this->serigrafia->uuid)
            ->assertSet('creandoCategoria', true)
            ->assertSee('Nueva categoría')
            ->assertSee('Agrupá acá los servicios que se hacen con la misma técnica.')
            ->call('cerrarVentana')
            ->assertSet('creandoCategoria', false)
            ->assertDontSee('Agrupá acá los servicios');
    }

    public function test_crea_la_categoria_con_las_caracteristicas_por_defecto_y_la_deja_elegida(): void
    {
        $gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);

        $this->editor(usuario: $gerente)
            ->set('categoria', 'nueva')
            ->set('nuevaCategoria', '  Estampado   metálico ')
            ->call('crearCategoria')
            ->assertHasNoErrors()
            ->assertSet('creandoCategoria', false)
            ->assertSet('nuevaCategoria', '');

        $categoria = Categoria::query()->where('nombre', 'Estampado metálico')->with(['caracteristicas', 'tecnica'])->sole();

        $this->assertSame(['medida', 'acabado'], $categoria->caracteristicas->pluck('clave')->all());
        $this->assertSame('otra', $categoria->tecnica->clave, 'sin técnica que se llame igual queda como «Otra técnica»');
        $this->assertSame($this->taller->id, $categoria->taller_id);
        $this->assertSame(1, $categoria->orden);

        $registro = RegistroAuditoria::query()->where('evento', 'catalogo.categoria_creada')->sole();
        $this->assertSame($gerente->id, $registro->usuario_id);
        $this->assertSame($categoria->id, $registro->sujeto_id);
    }

    public function test_la_categoria_nueva_queda_elegida_en_el_formulario(): void
    {
        $componente = $this->editor()->set('nuevaCategoria', 'Estampado metálico')->call('crearCategoria');

        $uuid = Categoria::query()->where('nombre', 'Estampado metálico')->value('uuid');

        $componente->assertSet('categoria', 'c:'.$uuid)->assertSee('Estas son las características de Estampado metálico')->assertSee('Medida de la pieza');
    }

    public function test_un_nombre_que_coincide_con_una_tecnica_toma_esa_tecnica_y_sus_caracteristicas(): void
    {
        $this->editor()->set('nuevaCategoria', 'bordado')->call('crearCategoria')->assertHasNoErrors();

        $categoria = Categoria::query()->where('nombre', 'bordado')->with(['caracteristicas', 'tecnica'])->sole();

        $this->assertSame('bordado', $categoria->tecnica->clave);
        $this->assertSame(['hilos', 'posicion', 'puntadas'], $categoria->caracteristicas->pluck('clave')->all());
    }

    public function test_si_la_categoria_ya_existe_se_reutiliza_sin_distinguir_mayusculas_ni_tildes(): void
    {
        $componente = $this->editor()->set('categoria', 't:bordado');

        foreach (['serigrafía', 'SERIGRAFIA', ' Serigrafia '] as $nombre) {
            $componente->set('nuevaCategoria', $nombre)->call('crearCategoria')->assertHasNoErrors()->assertSet('categoria', 'c:'.$this->serigrafia->uuid);
        }

        $this->assertSame(1, Categoria::query()->where('taller_id', $this->taller->id)->count());
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'catalogo.categoria_creada')->count());
    }

    public function test_el_nombre_de_otro_taller_no_cuenta_como_existente(): void
    {
        $this->editor()->set('nuevaCategoria', 'Impresión directa a prenda')->call('crearCategoria')->assertHasNoErrors();

        $this->assertSame(1, Categoria::query()->where('nombre', 'Impresión directa a prenda')->count());
    }

    public function test_el_nombre_de_la_categoria_pide_dos_letras_y_no_pasa_de_80(): void
    {
        $ventana = fn (): Testable => $this->editor()->set('categoria', 'nueva');

        $ventana()->set('nuevaCategoria', '')->call('crearCategoria')->assertHasErrors(['nuevaCategoria' => 'required'])->assertSee('Escribí el nombre de la categoría.');
        $ventana()->set('nuevaCategoria', 'A')->call('crearCategoria')->assertHasErrors(['nuevaCategoria' => 'min'])->assertSee('al menos 2 letras');
        $ventana()->set('nuevaCategoria', str_repeat('a', 81))->call('crearCategoria')->assertHasErrors(['nuevaCategoria' => 'max']);

        $this->assertSame(1, Categoria::query()->count());
    }

    public function test_quien_solo_ve_no_crea_categorias(): void
    {
        $this->editor($this->playera, $this->crearMiembro($this->taller, ClaveRol::Ventas))
            ->set('nuevaCategoria', 'Estampado')
            ->call('crearCategoria')
            ->assertForbidden();

        $this->assertSame(1, Categoria::query()->count());
    }

    // --- Características -------------------------------------------------------

    public function test_el_formulario_pide_las_caracteristicas_de_la_categoria_con_su_ejemplo(): void
    {
        $this->editor($this->playera)
            ->assertSee('Estas son las características de Serigrafía: las comparten todos sus servicios y se piden al crear cada pedido.')
            ->assertSeeHtml('placeholder="Hasta 4 tintas"')
            ->assertSeeHtml('placeholder="Pecho izquierdo"')
            ->assertSet('valores.tintas', '1 tinta');
    }

    public function test_la_ventana_de_caracteristicas_lista_las_marcadas_primero_y_dice_a_cuantos_servicios_aplica(): void
    {
        $componente = $this->editor($this->playera)->call('configurarCaracteristicas')->assertSet('configurandoCaracteristicas', true);

        $this->assertSame(['tintas', 'ubicacion', 'acabado', 'ancho'], array_slice(array_column($componente->viewData('opcionesDeCaracteristicas'), 'clave'), 0, 4));
        $this->assertCount(15, $componente->viewData('opcionesDeCaracteristicas'));

        $componente
            ->assertSee('Características de Serigrafía')
            ->assertSee('Marcá lo que hay que definir en cada trabajo de esta categoría. Aplica a 2 servicios de esta categoría.');
    }

    public function test_marcar_y_desmarcar_aplica_a_la_categoria_y_deja_bitacora(): void
    {
        $dueno = $this->duenoDe($this->taller);

        $componente = $this->editor($this->playera, $dueno)->call('configurarCaracteristicas');

        $componente->call('alternarCaracteristica', 'acabado');
        $this->assertSame(['tintas', 'ubicacion', 'acabado'], $this->serigrafia->caracteristicas()->pluck('clave')->all());

        $componente->call('alternarCaracteristica', 'tintas');
        $this->assertSame(['ubicacion', 'acabado'], $this->serigrafia->caracteristicas()->pluck('clave')->all());

        $registros = RegistroAuditoria::query()->where('evento', 'catalogo.caracteristicas_actualizadas')->orderBy('id')->get();
        $this->assertCount(2, $registros);
        $this->assertSame($dueno->id, $registros[0]->usuario_id);
        $this->assertSame(['antes' => ['tintas', 'ubicacion'], 'despues' => ['tintas', 'ubicacion', 'acabado']], $registros[0]->datos['caracteristicas']);

        // Los otros servicios de la categoría la heredan, y el valor ya escrito se conserva por si la vuelven a marcar.
        $this->assertSame(['tintas' => '1 tinta'], $this->playera->refresh()->valores_caracteristicas);
        $this->editor($this->playera)->assertDontSee('Colores de tinta')->assertSee('Acabado');
    }

    public function test_el_valor_de_una_caracteristica_desmarcada_no_se_guarda_en_el_servicio(): void
    {
        $this->editor($this->playera)->call('configurarCaracteristicas')->call('alternarCaracteristica', 'tintas');

        $this->editor($this->playera)->set('valores.ubicacion', 'Espalda')->call('guardar')->assertHasNoErrors();

        $this->assertSame(['ubicacion' => 'Espalda'], $this->playera->refresh()->valores_caracteristicas);
    }

    public function test_configurar_una_tecnica_sin_categoria_la_crea_en_ese_momento(): void
    {
        $this->editor()
            ->set('categoria', 't:laser')
            ->call('configurarCaracteristicas')
            ->assertSet('configurandoCaracteristicas', true)
            ->call('alternarCaracteristica', 'acabado');

        $categoria = Categoria::query()->where('nombre', 'Grabado láser')->with('caracteristicas')->sole();

        $this->assertSame(['material', 'profundidad', 'acabado'], $categoria->caracteristicas->pluck('clave')->all());
    }

    public function test_una_caracteristica_que_no_existe_se_rechaza(): void
    {
        $this->editor($this->playera)->call('configurarCaracteristicas')->call('alternarCaracteristica', 'inventada')->assertHasErrors('caracteristica');

        $this->assertSame(2, $this->serigrafia->caracteristicas()->count());
    }

    public function test_quien_solo_ve_no_cambia_las_caracteristicas(): void
    {
        $this->editor($this->playera, $this->crearMiembro($this->taller, ClaveRol::Ventas))
            ->call('alternarCaracteristica', 'acabado')
            ->assertForbidden();

        $this->assertSame(2, $this->serigrafia->caracteristicas()->count());
    }

    public function test_una_categoria_de_otro_taller_no_se_resuelve_desde_este_taller(): void
    {
        $this->contexto()->usarPlataforma();
        $ajena = Categoria::query()->where('taller_id', $this->ajeno->id)->sole();

        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        $this->assertNull(app(CatalogoDelTaller::class)->categoriaDe(GestorDeCategorias::CATEGORIA.$ajena->uuid));
        $this->assertNotNull(app(CatalogoDelTaller::class)->categoriaDe(GestorDeCategorias::CATEGORIA.$this->serigrafia->uuid));
    }

    private function editor(?Servicio $servicio = null, ?Usuario $usuario = null): Testable
    {
        $this->trabajarEn($this->taller, $usuario ?? $this->duenoDe($this->taller));

        return Livewire::test(CatalogoServicio::class, $servicio === null ? [] : ['servicio' => $servicio]);
    }
}
