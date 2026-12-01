<?php

namespace Tests\Feature\Finanzas;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Finanzas;
use App\Livewire\Taller\FinanzasPago;
use App\Models\Seguridad\Usuario;
use App\Services\Finanzas\RangoDeCobros;
use App\Services\Finanzas\ConsultaDeCobros;
use Illuminate\Database\QueryException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * La pantalla de Finanzas: sus estados (cargando, con datos, vacío, error),
 * las cifras, los filtros y quién ve el botón «Registrar pago».
 */
class FinanzasPaginaTest extends TestCase
{
    use PruebaDeFinanzas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararFinanzas();
    }

    private function pagina(?Usuario $persona = null): Testable
    {
        $this->trabajarEn($this->taller, $persona ?? $this->dueno);

        return Livewire::withoutLazyLoading()->test(Finanzas::class);
    }

    /**
     * Tres pedidos de diciembre: uno pendiente, uno con anticipo y uno pagado.
     */
    private function escenario(): void
    {
        $pendiente = $this->pedido(['cliente' => $this->cliente(null, 'Municipalidad de Mixco'), 'producto' => 'Chalecos reflectivos', 'cantidad' => 150, 'total' => 225_000, 'entrega' => '2026-12-09']);
        $anticipo = $this->pedido(['cliente' => $this->cliente(null, 'Colegio Belén'), 'producto' => 'Camisas cuello redondo', 'cantidad' => 120, 'total' => 140_000, 'entrega' => '2026-12-05']);
        $pagado = $this->pedido(['cliente' => $this->cliente(null, 'Cervecería Zona 4'), 'producto' => 'Gorras bordadas', 'cantidad' => 60, 'total' => 39_000, 'entrega' => '2026-12-02']);
        $this->pago($anticipo, 70_000, ['referencia' => '88412']);
        $this->pago($pagado, 39_000);
        $this->assertNotNull($pendiente);
    }

    public function test_muestra_el_skeleton_mientras_llegan_las_cifras(): void
    {
        $this->escenario();
        $this->entrarComo($this->dueno, $this->taller);

        $this->get(route('taller.finanzas'))->assertOk()->assertSee('Cargando los cobros');

        $this->trabajarEn($this->taller, $this->dueno);
        Livewire::test(Finanzas::class)->assertSee('Cargando los cobros')->assertDontSee('Colegio Belén');
    }

    public function test_con_datos_muestra_las_tres_cifras_los_filtros_y_la_tabla(): void
    {
        $this->escenario();

        $this->pagina()
            ->assertViewHas('pantalla', 'datos')
            ->assertSee('Ingresos del mes')
            ->assertSee('Q 4,040')
            ->assertSee('3 pedidos facturados en este mes')
            ->assertSee('Cobrado este mes')
            ->assertSee('Q 1,090')
            ->assertSee('27% de lo facturado ya entró a caja')
            ->assertSee('Por cobrar')
            ->assertSee('Q 2,950')
            ->assertSee('2 pedidos con saldo, todos dentro de fecha')
            ->assertSee('Buscá por pedido o cliente', false)
            ->assertSee('Registrar pago')
            ->assertSeeInOrder(['Todos', '3', 'Pendiente', '1', 'Anticipo pagado', '1', 'Pagado', '1'])
            ->assertSeeInOrder(['Municipalidad de Mixco', '150 chalecos reflectivos', 'PD-1001'])
            ->assertSee('Q 2,250.00')
            ->assertSee('Sin abonos')
            ->assertSee('1 abono')
            ->assertSee('Anticipo pagado')
            ->assertSee('Abonar')
            ->assertSee('9 dic')
            ->assertDispatched('subtitulo', texto: 'Q 1,090 cobrado · Q 2,950 por cobrar en este mes');
    }

    public function test_el_pedido_pagado_no_ofrece_abonar_y_el_atrasado_se_marca(): void
    {
        $this->escenario();
        $atrasado = $this->pedido(['entrega' => '2026-11-20', 'total' => 100_000]);

        $prueba = $this->pagina()->set('rango', 'todo');

        $prueba->assertSee('3 pedidos con saldo · Q 1,000 ya pasó su fecha de entrega');
        $filas = $prueba->viewData('filas');
        $this->assertCount(4, $filas);
        $this->assertSame([false, false, false, true], array_map(static fn ($fila) => $fila->atrasado, $filas));
        $prueba->assertSee('bg-[#FFFAF8]', false);
        $this->assertSame('PD-1004', $filas[3]->numero);
        $this->assertNotNull($atrasado);
    }

    public function test_filtra_por_estado_con_los_conteos_de_cada_chip(): void
    {
        $this->escenario();

        $this->pagina()
            ->set('estado', 'pagado')
            ->assertSee('Cervecería Zona 4')
            ->assertDontSee('Colegio Belén')
            ->assertDontSee('Municipalidad de Mixco')
            ->assertSeeInOrder(['Pagado', '1'])
            ->set('estado', 'anticipo')
            ->assertSee('Colegio Belén')
            ->assertDontSee('Cervecería Zona 4')
            ->set('estado', 'todos')
            ->assertSee('Cervecería Zona 4')
            ->assertSee('Colegio Belén');
    }

    public function test_busca_por_numero_cliente_o_producto_y_avisa_cuando_nada_coincide(): void
    {
        $this->escenario();

        $this->pagina()
            ->set('busqueda', 'belén')->assertSee('Colegio Belén')->assertDontSee('Cervecería Zona 4')
            ->set('busqueda', 'gorras')->assertSee('Cervecería Zona 4')->assertDontSee('Colegio Belén')
            ->set('busqueda', 'PD-1001')->assertSee('Municipalidad de Mixco')->assertDontSee('Colegio Belén')
            ->set('busqueda', 'nadie se llama así')
            ->assertSee('Ningún pago coincide')
            ->assertSee('Probá con otro estado o rango de fechas.');
    }

    public function test_el_rango_de_fechas_cambia_las_cifras_y_el_subtitulo(): void
    {
        $this->escenario();
        $this->pago($this->pedido(['entrega' => '2026-11-10', 'total' => 500_000]), 500_000);

        $this->pagina()
            ->assertSee('3 pedidos facturados en este mes')
            ->set('rango', 'mes-pasado')
            ->assertSee('1 pedido facturado en mes pasado')
            ->assertSee('Q 5,000')
            ->assertDispatched('subtitulo', texto: 'Q 5,000 cobrado · Q 0 por cobrar en mes pasado')
            ->set('rango', 'todo')
            ->assertSee('4 pedidos facturados en todo el historial')
            ->assertSee('Todo el historial');
    }

    public function test_un_filtro_inventado_en_la_url_vuelve_a_los_valores_de_siempre(): void
    {
        $this->escenario();

        $this->pagina()
            ->set('rango', 'cualquier-cosa')
            ->set('estado', 'otra-cosa')
            ->assertViewHas('rangoElegido', RangoDeCobros::Mes)
            ->assertViewHas('estadoElegido', null)
            ->assertSee('3 pedidos facturados en este mes');
    }

    public function test_pide_las_filas_de_a_treinta_y_ofrece_mostrar_mas(): void
    {
        foreach (range(1, 31) as $i) {
            $this->pedido(['entrega' => '2026-12-15']);
        }
        $this->pago($this->pedido(['entrega' => '2026-10-15']), 10_000); // un cobro, para que la pantalla no sea la vacía

        $prueba = $this->pagina()->assertSee('Mostrar más pedidos');
        $this->assertCount(30, $prueba->viewData('filas'));

        $prueba->call('mostrarMas')->assertDontSee('Mostrar más pedidos');
        $this->assertCount(31, $prueba->viewData('filas'));
    }

    // --- Vacío y error -------------------------------------------------------------

    public function test_sin_ningun_cobro_registrado_muestra_el_estado_vacio_con_su_boton(): void
    {
        $this->pedido();

        $this->pagina($this->gerente)
            ->assertViewHas('pantalla', 'vacio')
            ->assertSee('Todavía no registrás cobros')
            ->assertSee('Cuando anotés el anticipo o el pago de un pedido')
            ->assertSee('Registrar el primer pago')
            ->assertDontSee('Ingresos del mes')
            ->assertDispatched('subtitulo', texto: 'Cobros de los pedidos del taller');
    }

    public function test_un_taller_sin_pedidos_tambien_ve_el_estado_vacio(): void
    {
        $this->pagina()->assertViewHas('pantalla', 'vacio')->assertSee('Registrar el primer pago');
    }

    public function test_un_pago_anulado_no_saca_a_la_pantalla_del_estado_vacio(): void
    {
        $this->pago($this->pedido(), 10_000, ['anulado' => true]);

        $this->pagina()->assertViewHas('pantalla', 'vacio');
    }

    public function test_ventas_sin_cobros_en_sus_pedidos_ve_el_vacio_sin_boton(): void
    {
        $this->pedido(['creado_por' => $this->ventas]);

        $this->pagina($this->ventas)->assertViewHas('pantalla', 'vacio')->assertSee('Todavía no registrás cobros')->assertDontSee('Registrar el primer pago');
    }

    public function test_estado_de_error_cuando_falla_la_carga_y_se_puede_reintentar(): void
    {
        $this->escenario();
        $this->trabajarEn($this->taller, $this->dueno);

        $this->mock(ConsultaDeCobros::class, function (MockInterface $consulta): void {
            $consulta->shouldReceive('hayCobros')->andThrow(new QueryException('pgsql', 'select 1', [], new \PDOException('se cortó la conexión')));
        });

        Livewire::withoutLazyLoading()->test(Finanzas::class)
            ->assertViewHas('pantalla', 'error')
            ->assertSee('No pudimos cargar tus cobros')
            ->assertSee('Volver a intentar')
            ->assertSee('Contactar soporte')
            ->assertDontSee('Colegio Belén')
            ->call('$refresh')
            ->assertSee('No pudimos cargar tus cobros');
    }

    // --- Quién ve qué --------------------------------------------------------------

    public function test_ventas_ve_solo_los_cobros_de_sus_pedidos_y_no_puede_registrar(): void
    {
        $otraVendedora = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $mio = $this->pedido(['cliente' => $this->cliente(null, 'Mi Cliente'), 'creado_por' => $this->ventas]);
        $this->pedido(['cliente' => $this->cliente(null, 'Cliente Ajeno'), 'creado_por' => $otraVendedora]);
        $this->pago($mio, 40_000);

        $this->pagina($this->ventas)
            ->assertSee('Mi Cliente')
            ->assertDontSee('Cliente Ajeno')
            ->assertSee('1 pedido facturado en este mes')
            ->assertDontSee('Registrar pago')
            ->assertDontSee('Abonar')
            ->assertDontSee('Registrar abono');
    }

    public function test_el_dueno_y_el_gerente_ven_todo_y_pueden_registrar(): void
    {
        $this->escenario();

        foreach ([$this->dueno, $this->gerente] as $persona) {
            $this->pagina($persona)->assertSee('Municipalidad de Mixco')->assertSee('Registrar pago')->assertSee('Abonar');
        }
    }

    public function test_no_muestra_los_cobros_de_otro_taller(): void
    {
        $this->escenario();
        $otro = $this->crearTaller()->refresh();
        $this->pago($this->pedido(['taller' => $otro, 'cliente' => $this->cliente($otro, 'Cliente De Otro Taller')]), 10_000);

        $this->pagina()->assertDontSee('Cliente De Otro Taller')->assertSee('3 pedidos facturados en este mes');
    }

    // --- El panel ------------------------------------------------------------------

    public function test_abrir_y_cerrar_el_panel(): void
    {
        $pedido = $this->pedido();
        $this->pago($pedido, 10_000);

        $this->pagina($this->gerente)
            ->assertSet('cobrando', false)
            ->assertDontSeeLivewire(FinanzasPago::class)
            ->call('abrirCobro', $pedido->uuid)
            ->assertSet('cobrando', true)
            ->assertSet('pedidoACobrar', $pedido->uuid)
            ->assertSeeLivewire(FinanzasPago::class)
            ->dispatch('cerrar-cobro')
            ->assertSet('cobrando', false)
            ->assertSet('pedidoACobrar', null)
            ->assertDontSeeLivewire(FinanzasPago::class);
    }

    public function test_un_pedido_inventado_abre_el_panel_con_el_primero_que_debe(): void
    {
        $this->pago($this->pedido(), 10_000);

        $this->pagina($this->gerente)->call('abrirCobro', 'no-es-un-uuid')->assertSet('cobrando', true)->assertSet('pedidoACobrar', null);
    }

    public function test_las_cifras_se_vuelven_a_leer_cuando_el_panel_cambia_un_pago(): void
    {
        $pedido = $this->pedido(['total' => 100_000]);
        $this->pago($pedido, 10_000);

        $prueba = $this->pagina($this->gerente)->assertSee('10% de lo facturado');
        $this->pago($pedido, 40_000);

        $prueba->dispatch('cobros-actualizados')->assertSee('50% de lo facturado');
    }
}
