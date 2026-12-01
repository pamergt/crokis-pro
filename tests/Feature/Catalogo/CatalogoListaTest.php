<?php

namespace Tests\Feature\Catalogo;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Catalogo;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Catálogo → lista: agrupada por categoría, con chips, búsqueda, rango de
 * precios e interruptor de activo/pausado.
 */
class CatalogoListaTest extends TestCase
{
    use PreparaCatalogo;

    private Taller $taller;

    private Taller $ajeno;

    private Categoria $serigrafia;

    private Categoria $bordado;

    private Servicio $playera;

    private Servicio $gorra;

    private Servicio $servicioAjeno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearListasGlobales();

        $this->taller = $this->crearTaller();
        $this->ajeno = $this->crearTaller();

        $this->serigrafia = $this->crearCategoria($this->taller, 'Serigrafía');
        $this->bordado = $this->crearCategoria($this->taller, 'Bordado', 'bordado');
        $this->crearCategoria($this->taller, 'Sublimación', 'sublimacion');

        $this->playera = $this->crearServicio($this->serigrafia, 'Playera serigrafía 1 color', [
            'sustrato' => 'Playera algodón 100%', 'dias_produccion' => 3, 'cantidad_minima' => 12,
        ], [[1, 49, 4_500], [50, 99, 3_800], [100, 249, 3_200], [250, null, 2_800]]);
        $this->crearServicio($this->serigrafia, 'Bolsa de manta', ['sustrato' => 'Manta cruda', 'dias_produccion' => 1, 'activo' => false], [[1, null, 3_500]]);
        $this->gorra = $this->crearServicio($this->bordado, 'Gorra bordada', ['sustrato' => 'Gabardina', 'activo' => false], [[1, 35, 6_500], [36, null, 5_800]]);
        $this->crearServicio($this->bordado, 'Delantal bordado', ['sustrato' => 'Lona', 'activo' => false], [[1, null, 8_800]]);

        $this->servicioAjeno = $this->crearServicio($this->crearCategoria($this->ajeno, 'Serigrafía'), 'Servicio de otro taller', [], [[1, null, 100]]);
    }

    public function test_agrupa_por_categoria_con_conteos_rango_y_escalas(): void
    {
        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('Serigrafía')
            ->assertSee('2 servicios · 1 activos')
            ->assertSee('2 servicios · todos pausados')
            ->assertSee('Playera serigrafía 1 color')
            ->assertSee('Q 28.00 – Q 45.00')
            ->assertSee('4 escalas · mín. 12')
            ->assertSee('3 días')
            ->assertSee('1 día')
            ->assertSee('Q 35.00')
            ->assertSee('1 escala · mín. 1')
            ->assertDontSee('Sublimación · ')
            ->assertDontSee('Servicio de otro taller');
    }

    public function test_los_chips_cuentan_todo_el_catalogo_aunque_se_busque(): void
    {
        $lista = $this->pantalla($this->duenoDe($this->taller))->set('busqueda', 'gorra')->viewData('chips');

        $this->assertSame(
            [['uuid' => '', 'etiqueta' => 'Todas', 'cuenta' => 4], ['uuid' => $this->serigrafia->uuid, 'etiqueta' => 'Serigrafía', 'cuenta' => 2], ['uuid' => $this->bordado->uuid, 'etiqueta' => 'Bordado', 'cuenta' => 2], ['uuid' => Categoria::query()->where('nombre', 'Sublimación')->value('uuid'), 'etiqueta' => 'Sublimación', 'cuenta' => 0]],
            $lista,
        );
    }

    public function test_elegir_un_chip_filtra_por_categoria(): void
    {
        $this->pantalla($this->duenoDe($this->taller))
            ->call('$set', 'categoria', $this->bordado->uuid)
            ->assertSee('Gorra bordada')
            ->assertDontSee('Playera serigrafía 1 color')
            ->call('$set', 'categoria', '')
            ->assertSee('Playera serigrafía 1 color');
    }

    public function test_una_categoria_que_no_existe_se_ignora(): void
    {
        $this->pantalla($this->duenoDe($this->taller))
            ->set('categoria', 'no-existe')
            ->assertSee('Playera serigrafía 1 color')
            ->assertSee('Gorra bordada');
    }

    public function test_busca_por_nombre_sustrato_y_categoria_sin_distinguir_mayusculas_ni_tildes(): void
    {
        $this->pantalla($this->duenoDe($this->taller))
            ->set('busqueda', 'GORRA')->assertSee('Gorra bordada')->assertDontSee('Bolsa de manta')
            ->set('busqueda', 'gabardina')->assertSee('Gorra bordada')->assertDontSee('Delantal bordado')
            ->set('busqueda', 'serigrafia')->assertSee('Bolsa de manta')->assertSee('Playera serigrafía 1 color')->assertDontSee('Gorra bordada');
    }

    public function test_una_busqueda_sin_coincidencias_avisa_y_no_es_el_estado_vacio(): void
    {
        $this->pantalla($this->duenoDe($this->taller))
            ->set('busqueda', 'zzz')
            ->assertSee('Ningún servicio coincide')
            ->assertDontSee('Tu catálogo está vacío');
    }

    public function test_un_taller_sin_servicios_ve_el_estado_vacio(): void
    {
        $vacio = $this->crearTaller();

        $this->pantalla($this->duenoDe($vacio), $vacio)
            ->assertSee('Tu catálogo está vacío')
            ->assertSee('Agregá tu primer servicio')
            ->assertDontSee('Buscá por servicio o sustrato');
    }

    public function test_ventas_ve_la_lista_sin_interruptores_ni_boton_de_agregar(): void
    {
        $this->pantalla($this->crearMiembro($this->taller, ClaveRol::Ventas))
            ->assertSee('Playera serigrafía 1 color')
            ->assertDontSee('Agregar servicio')
            ->assertDontSee('role="switch"', false);
    }

    public function test_pausar_y_activar_cambia_el_estado_y_deja_bitacora(): void
    {
        $gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);

        $lista = $this->pantalla($gerente);

        $lista->call('alternarActivo', $this->playera->uuid);
        $this->assertFalse($this->playera->refresh()->activo);

        $registro = RegistroAuditoria::query()->where('evento', 'catalogo.servicio_pausado')->sole();
        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($this->taller->id, $registro->taller_id);
        $this->assertSame($gerente->id, $registro->usuario_id);
        $this->assertSame($this->playera->id, $registro->sujeto_id);

        $lista->call('alternarActivo', $this->gorra->uuid);
        $this->assertTrue($this->gorra->refresh()->activo);
        $this->assertTrue(RegistroAuditoria::query()->where('evento', 'catalogo.servicio_activado')->exists());
    }

    public function test_quien_solo_ve_no_puede_pausar_un_servicio(): void
    {
        $ventas = $this->crearMiembro($this->taller, ClaveRol::Ventas);

        $this->pantalla($ventas)->call('alternarActivo', $this->playera->uuid)->assertForbidden();

        $this->assertTrue($this->playera->refresh()->activo);
    }

    public function test_no_se_puede_pausar_el_servicio_de_otro_taller(): void
    {
        $this->pantalla($this->duenoDe($this->taller))->call('alternarActivo', $this->servicioAjeno->uuid)->assertNotFound();

        $this->contexto()->usarPlataforma();
        $this->assertTrue($this->servicioAjeno->refresh()->activo);
    }

    public function test_un_texto_que_no_es_uuid_es_404_y_no_llega_a_la_base(): void
    {
        $lista = $this->pantalla($this->duenoDe($this->taller));

        $lista->call('alternarActivo', (string) $this->playera->id)->assertNotFound();
        $this->assertTrue($this->playera->refresh()->activo);
    }

    public function test_el_aviso_de_guardado_llega_por_la_sesion_y_se_muestra_una_vez(): void
    {
        session()->put('catalogo.aviso', 'Guardaste los cambios de «Gorra bordada».');

        $this->pantalla($this->duenoDe($this->taller))->assertSee('Guardaste los cambios de «Gorra bordada».');

        $this->pantalla($this->duenoDe($this->taller))->assertDontSee('Guardaste los cambios');
    }

    private function pantalla(Usuario $usuario, ?Taller $taller = null): Testable
    {
        $this->trabajarEn($taller ?? $this->taller, $usuario);

        return Livewire::withoutLazyLoading()->test(Catalogo::class);
    }
}
