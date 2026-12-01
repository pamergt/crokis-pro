<?php

namespace Tests\Feature\Inventario;

use App\Enums\ClaveRol;
use App\Livewire\Taller\InventarioNuevo;
use App\Models\Inventario\Insumo;
use App\Models\Seguridad\Usuario;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Agregar insumo: lo que muestra la pantalla mientras se escribe y lo que
 * pasa al guardar.
 */
class InventarioNuevoTest extends TestCase
{
    use CreaInventario;

    private Usuario $gerente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTaller();
        $this->gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);
    }

    private function nuevo(): Testable
    {
        $this->trabajarEn($this->taller, $this->gerente);

        return Livewire::test(InventarioNuevo::class);
    }

    public function test_arranca_con_prendas_unidades_y_el_aviso_encendido(): void
    {
        $this->nuevo()
            ->assertSet('categoria', 'prendas')
            ->assertSet('unidad', 'unidades')
            ->assertSet('avisar_reorden', true)
            ->assertSet('costo_unitario_centavos', 0)
            ->assertSee('Agregar insumo')
            ->assertSee('Datos del insumo')
            ->assertSee('Incluí talla, color o medida para no confundirlo con otro.')
            ->assertSee('Cuando el stock llegue acá, te avisamos.')
            ->assertSee('Te llega la alerta acá y en Inicio.')
            ->assertSee('Poné stock y costo por unidad')
            ->assertSee('Q —');
    }

    public function test_las_listas_traen_las_categorias_y_unidades_del_diseno(): void
    {
        $this->nuevo()
            ->assertSeeInOrder(['Prendas', 'Tintas', 'Hilos', 'Films y transfers', 'Vinil', 'Consumibles'])
            ->assertSeeInOrder(['unidades', 'galones', 'litros', 'conos', 'rollos', 'kilos', 'metros']);
    }

    public function test_el_valor_del_insumo_se_calcula_con_la_existencia_y_el_costo(): void
    {
        $this->nuevo()
            ->set('existencia', '240')
            ->set('unidad', 'unidades')
            ->set('costo_unitario_centavos', 2_250)
            ->assertSee('240 unidades × Q 22.50')
            ->assertSee('Q 5,400.00')
            ->set('existencia', '2.5')
            ->set('unidad', 'galones')
            ->set('costo_unitario_centavos', 38_500)
            ->assertSee('2.5 galones × Q 385.00')
            ->assertSee('Q 962.50')
            ->set('existencia', 'no es un número')
            ->assertSee('Poné stock y costo por unidad');
    }

    public function test_guardar_crea_el_insumo_y_vuelve_a_la_lista_con_un_aviso(): void
    {
        $this->nuevo()
            ->set('nombre', 'Playera blanca algodón talla M')
            ->set('categoria', 'prendas')
            ->set('unidad', 'unidades')
            ->set('existencia', '240')
            ->set('punto_reorden', '100')
            ->set('costo_unitario_centavos', 2_250)
            ->set('proveedor', 'Textiles del Sur')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.inventario'));

        $insumo = Insumo::query()->sole();

        $this->assertSame($this->taller->id, $insumo->taller_id);
        $this->assertSame(240.0, $insumo->existencia);
        $this->assertSame(100.0, $insumo->punto_reorden);
        $this->assertSame(2_250, $insumo->costo_unitario_centavos);
        $this->assertSame('Agregaste «Playera blanca algodón talla M» a tu inventario.', session('inventario.aviso'));
    }

    public function test_apagar_el_aviso_se_guarda(): void
    {
        $this->nuevo()
            ->set('nombre', 'Hilo')
            ->toggle('avisar_reorden')
            ->assertSet('avisar_reorden', false)
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertFalse(Insumo::query()->sole()->avisar_reorden);
    }

    public function test_muestra_los_errores_en_su_campo_y_no_guarda(): void
    {
        $this->nuevo()
            ->set('nombre', '')
            ->set('existencia', 'mucha')
            ->set('categoria', 'muebles')
            ->call('guardar')
            ->assertHasErrors(['nombre', 'existencia', 'categoria'])
            ->assertSee('Poné el nombre del insumo.')
            ->assertSee('Poné un número, por ejemplo 12 o 2.5')
            ->assertSee('Elegí una categoría de la lista.')
            ->assertNoRedirect();

        $this->assertSame(0, Insumo::query()->count());
    }

    public function test_un_nombre_repetido_se_senala_en_el_campo(): void
    {
        $this->insumo(nombre: 'Hilo negro');

        $this->nuevo()
            ->set('nombre', 'hilo negro')
            ->call('guardar')
            ->assertHasErrors(['nombre'])
            ->assertSee('Ya tenés un insumo con ese nombre.');
    }

    public function test_el_costo_no_puede_pasar_del_maximo_de_la_mascara(): void
    {
        $this->nuevo()
            ->set('nombre', 'Algo caro')
            ->set('costo_unitario_centavos', 100_000_000)
            ->call('guardar')
            ->assertHasErrors(['costo_unitario_centavos']);
    }

    public function test_quien_no_gestiona_el_inventario_recibe_403_y_no_crea_nada(): void
    {
        $operario = $this->crearMiembro($this->taller, ClaveRol::Operario);
        $this->trabajarEn($this->taller, $operario);

        Livewire::test(InventarioNuevo::class)->assertForbidden();

        $this->assertSame(0, Insumo::query()->count());
    }
}
