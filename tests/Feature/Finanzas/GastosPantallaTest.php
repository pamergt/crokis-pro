<?php

namespace Tests\Feature\Finanzas;

use App\Enums\CategoriaDeGasto;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\Finanzas;
use App\Livewire\Taller\FinanzasGastos;
use App\Models\Seguridad\Usuario;
use App\Services\Finanzas\ConsultaDeCobros;
use App\Services\Finanzas\ConsultaDeGastos;
use App\Services\Finanzas\RangoDeCobros;
use App\Services\Pedidos\PlazoDeEntrega;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * La vista «Gastos»: sus estados (cargando, con datos, vacío, error), las
 * cifras del rango, el resultado, los filtros y la búsqueda.
 *
 * El «hoy» de estas pruebas es el 1.º de diciembre de 2026.
 */
class GastosPantallaTest extends TestCase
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

        return Livewire::withoutLazyLoading()->test(FinanzasGastos::class);
    }

    /**
     * Gastos de diciembre y de noviembre, y dos pagos de diciembre.
     */
    private function escenario(): void
    {
        $this->gasto(['concepto' => 'Renta de diciembre', 'categoria' => CategoriaDeGasto::Renta, 'monto' => 950_000, 'fecha' => '2026-12-01', 'proveedor' => 'Inversiones Roca']);
        $this->gasto(['concepto' => 'Tinta plastisol', 'categoria' => CategoriaDeGasto::Insumos, 'monto' => 642_000, 'fecha' => '2026-12-01', 'proveedor' => 'Distribuidora Gráfica', 'nota' => 'Cuatro galones']);
        $this->gasto(['concepto' => 'Planilla de noviembre', 'categoria' => CategoriaDeGasto::Nomina, 'monto' => 3_800_000, 'fecha' => '2026-11-28']);
        $this->gasto(['concepto' => 'Luz del taller', 'categoria' => CategoriaDeGasto::Servicios, 'monto' => 385_000, 'fecha' => '2026-11-16', 'proveedor' => 'Energuate']);

        $pedido = $this->pedido(['total' => 5_000_000, 'entrega' => '2026-12-20']);
        $this->pago($pedido, 2_000_000, ['fecha' => '2026-12-01']);
        $this->pago($pedido, 1_500_000, ['fecha' => '2026-11-20']);
    }

    // --- Con datos -----------------------------------------------------------------

    public function test_muestra_las_tres_cifras_del_mes_y_la_lista(): void
    {
        $this->escenario();

        $pagina = $this->pagina();

        $pagina->assertViewHas('pantalla', 'datos')
            ->assertSee('Gastos del mes')->assertSee('Q 15,920')
            ->assertSee('2 gastos registrados en este mes')
            ->assertSee('Cobrado del mes')->assertSee('Q 20,000')
            ->assertSee('Pagos recibidos en este mes')
            ->assertSee('Resultado del mes')->assertSee('Q 4,080')
            ->assertSee('Te queda el 20% de lo cobrado después de los gastos')
            ->assertSee('Renta de diciembre')->assertSee('Inversiones Roca')->assertSee('Q 9,500.00')
            ->assertSee('Tinta plastisol')->assertSee('Cuatro galones')
            ->assertDontSee('Planilla de noviembre')
            ->assertSee('Registrar gasto')
            ->assertDispatched('subtitulo', texto: 'Q 15,920 en gastos · Q 4,080 de resultado en este mes');

        $resumen = $pagina->viewData('resumen');
        $this->assertSame(1_592_000, $resumen->gastadoCentavos);
        $this->assertSame(2_000_000, $resumen->cobradoCentavos);
        $this->assertSame(408_000, $resumen->resultadoCentavos());
    }

    public function test_el_resultado_negativo_se_muestra_con_signo_y_en_alerta(): void
    {
        $this->gasto(['monto' => 700_000, 'fecha' => '2026-12-01']);
        $this->pago($this->pedido(['entrega' => '2026-12-20']), 100_000, ['fecha' => '2026-12-01']);

        $this->pagina()
            ->assertSee('−Q 6,000')
            ->assertSee('Gastaste más de lo que cobraste en este mes')
            ->assertSeeHtml('bg-coral');
    }

    public function test_sin_cobros_ni_gastos_en_el_rango_el_resultado_es_cero(): void
    {
        $this->gasto(['fecha' => '2026-09-10']);

        $pagina = $this->pagina();

        $pagina->assertSee('Ningún gasto registrado en este mes')
            ->assertSee('Ningún pago recibido en este mes')
            ->assertSee('Todavía no hay movimientos en este mes');
        $this->assertSame(0, $pagina->viewData('resumen')->resultadoCentavos());
    }

    public function test_los_gastos_anulados_se_listan_pero_no_suman(): void
    {
        $this->gasto(['concepto' => 'Gasto vigente', 'monto' => 20_000]);
        $this->gasto(['concepto' => 'Gasto anulado', 'monto' => 99_900, 'anulado' => true]);

        $pagina = $this->pagina();

        $pagina->assertSee('Gasto vigente')->assertSee('Gasto anulado');
        $this->assertSame(20_000, $pagina->viewData('resumen')->gastadoCentavos);
        $this->assertSame(1, $pagina->viewData('resumen')->conteo(null));
        $this->assertCount(2, $pagina->viewData('filas'));
    }

    public function test_un_gasto_con_borrado_logico_no_aparece_ni_suma(): void
    {
        $this->gasto(['concepto' => 'Gasto borrado', 'monto' => 99_900])->delete();

        $this->pagina()->assertViewHas('pantalla', 'vacio');
    }

    // --- Lo cobrado ----------------------------------------------------------------

    public function test_lo_cobrado_cuenta_los_pagos_vigentes_con_fecha_dentro_del_rango(): void
    {
        $pedido = $this->pedido(['total' => 5_000_000, 'entrega' => '2026-12-20']);
        $this->pago($pedido, 100_000, ['fecha' => '2026-12-01']);
        $this->pago($pedido, 200_000, ['fecha' => '2026-11-30']);
        $this->pago($pedido, 400_000, ['fecha' => '2026-12-01', 'anulado' => true]);
        $borrador = $this->pedido(['estado' => EstadoPedido::Borrador, 'entrega' => '2026-12-20']);
        $this->pago($borrador, 800_000, ['fecha' => '2026-12-01']);

        $this->trabajarEn($this->taller, $this->dueno);
        $cobros = app(ConsultaDeCobros::class);
        $plazo = PlazoDeEntrega::para($this->taller);

        $this->assertSame(100_000, $cobros->cobradoEnFechas($this->dueno, RangoDeCobros::Mes, $plazo));
        $this->assertSame(200_000, $cobros->cobradoEnFechas($this->dueno, RangoDeCobros::MesPasado, $plazo));
        $this->assertSame(300_000, $cobros->cobradoEnFechas($this->dueno, RangoDeCobros::Todo, $plazo));
    }

    public function test_lo_cobrado_de_ventas_solo_incluye_sus_pedidos(): void
    {
        $this->pago($this->pedido(['creado_por' => $this->ventas, 'entrega' => '2026-12-20']), 100_000, ['fecha' => '2026-12-01']);
        $this->pago($this->pedido(['creado_por' => $this->gerente, 'entrega' => '2026-12-20']), 700_000, ['fecha' => '2026-12-01']);

        $this->trabajarEn($this->taller, $this->ventas);
        $plazo = PlazoDeEntrega::para($this->taller);

        $this->assertSame(100_000, app(ConsultaDeCobros::class)->cobradoEnFechas($this->ventas, RangoDeCobros::Mes, $plazo));

        $this->trabajarEn($this->taller, $this->dueno);
        $this->assertSame(800_000, app(ConsultaDeCobros::class)->cobradoEnFechas($this->dueno, RangoDeCobros::Mes, $plazo));
    }

    // --- Rango de fechas -----------------------------------------------------------

    public function test_cada_rango_cambia_las_cifras_y_los_titulos(): void
    {
        $this->escenario();
        $this->gasto(['concepto' => 'Gasto de octubre', 'monto' => 10_000, 'fecha' => '2026-10-05']);
        $this->gasto(['concepto' => 'Gasto de hace tres días', 'monto' => 20_000, 'fecha' => '2026-11-28']);

        $pagina = $this->pagina();
        $gastado = static fn (Testable $p): int => $p->viewData('resumen')->gastadoCentavos;

        $this->assertSame(1_592_000, $gastado($pagina));

        $pagina->set('rango', 'mes-pasado');
        $this->assertSame(3_800_000 + 385_000 + 20_000, $gastado($pagina));
        $pagina->assertSee('Gastos del mes pasado')->assertSee('Cobrado del mes pasado')->assertSee('Resultado del mes pasado');

        $pagina->set('rango', '7-dias');
        $this->assertSame(1_592_000 + 3_800_000 + 20_000, $gastado($pagina));
        $pagina->assertSee('Gastos de los últimos 7 días');

        $pagina->set('rango', 'todo');
        $this->assertSame(1_592_000 + 3_800_000 + 385_000 + 20_000 + 10_000, $gastado($pagina));
        $pagina->assertSee('Gastos de todo el historial')->assertSee('Gasto de octubre');

        $pagina->set('rango', 'inventado');
        $this->assertSame(1_592_000, $gastado($pagina));
    }

    public function test_el_mes_se_cuenta_en_la_zona_horaria_del_taller(): void
    {
        $this->gasto(['concepto' => 'Último gasto de noviembre', 'monto' => 10_000, 'fecha' => '2026-11-30']);
        $this->gasto(['concepto' => 'Primer gasto de diciembre', 'monto' => 20_000, 'fecha' => '2026-12-01']);

        // 05:59 UTC del 1 de diciembre son las 23:59 del 30 de noviembre en Guatemala: todavía es noviembre.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 05:59:00', 'UTC'));
        $antes = $this->pagina();
        $this->assertSame(10_000, $antes->viewData('resumen')->gastadoCentavos);
        $antes->assertSee('Último gasto de noviembre')->assertDontSee('Primer gasto de diciembre');

        // Un minuto después, 06:00 UTC, es la medianoche del 1 de diciembre en Guatemala.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $despues = $this->pagina();
        $this->assertSame(20_000, $despues->viewData('resumen')->gastadoCentavos);
        $despues->assertSee('Primer gasto de diciembre')->assertDontSee('Último gasto de noviembre');

        $despues->set('rango', 'mes-pasado');
        $this->assertSame(10_000, $despues->viewData('resumen')->gastadoCentavos);
    }

    // --- Categorías ----------------------------------------------------------------

    public function test_los_filtros_cuentan_los_gastos_de_cada_categoria_del_rango(): void
    {
        $this->escenario();

        $resumen = $this->pagina()->viewData('resumen');

        $this->assertSame(2, $resumen->conteo(null));
        $this->assertSame(1, $resumen->conteo(CategoriaDeGasto::Renta));
        $this->assertSame(1, $resumen->conteo(CategoriaDeGasto::Insumos));
        $this->assertSame(0, $resumen->conteo(CategoriaDeGasto::Nomina));

        $pagina = $this->pagina()->set('rango', 'todo');
        $this->assertSame(4, $pagina->viewData('resumen')->conteo(null));
        $this->assertSame(1, $pagina->viewData('resumen')->conteo(CategoriaDeGasto::Nomina));
    }

    public function test_elegir_una_categoria_deja_solo_sus_gastos(): void
    {
        $this->escenario();

        $pagina = $this->pagina()->set('rango', 'todo')->set('categoria', 'servicios');

        $pagina->assertSee('Luz del taller')->assertDontSee('Renta de diciembre')->assertDontSee('Planilla de noviembre');
        $this->assertCount(1, $pagina->viewData('filas'));
        // Las cifras siguen siendo las del rango entero, no las de la categoría.
        $this->assertSame(4, $pagina->viewData('resumen')->conteo(null));

        $pagina->set('categoria', 'inventada');
        $this->assertCount(4, $pagina->viewData('filas'));
    }

    public function test_una_categoria_sin_gastos_muestra_que_ninguno_coincide(): void
    {
        $this->escenario();

        $this->pagina()->set('categoria', 'transporte')
            ->assertSee('Ningún gasto coincide')
            ->assertSee('Probá con otra categoría, otra búsqueda o otro rango de fechas.');
    }

    // --- Búsqueda ------------------------------------------------------------------

    public function test_busca_por_concepto_o_proveedor_sin_importar_mayusculas(): void
    {
        $this->escenario();

        $this->pagina()->set('rango', 'todo')
            ->set('busqueda', 'PLANILLA')->assertSee('Planilla de noviembre')->assertDontSee('Luz del taller')
            ->set('busqueda', 'energuate')->assertSee('Luz del taller')->assertDontSee('Planilla de noviembre')
            ->set('busqueda', 'roca')->assertSee('Renta de diciembre')
            ->set('busqueda', 'nada de esto')->assertSee('Ningún gasto coincide');
    }

    public function test_la_busqueda_toma_los_comodines_como_texto(): void
    {
        $this->gasto(['concepto' => 'Descuento 10% proveedor']);
        $this->gasto(['concepto' => 'Hilos_azules']);
        $this->gasto(['concepto' => 'Hilos rojos']);

        $this->pagina()->set('busqueda', '10%')->assertSee('Descuento 10% proveedor')->assertDontSee('Hilos rojos')
            ->set('busqueda', 'Hilos_')->assertSee('Hilos_azules')->assertDontSee('Hilos rojos')
            ->set('busqueda', '%')->assertSee('Descuento 10% proveedor')->assertDontSee('Hilos rojos');
    }

    public function test_la_busqueda_y_los_filtros_se_guardan_en_la_url(): void
    {
        $this->escenario();

        $this->pagina()->set('busqueda', 'tinta')->set('categoria', 'insumos')->set('rango', 'todo')
            ->assertSet('busqueda', 'tinta')
            ->assertSee('Tinta plastisol');

        $this->trabajarEn($this->taller, $this->dueno);
        Livewire::withoutLazyLoading()->withQueryParams(['q' => 'luz', 'fechas' => 'todo', 'categoria' => 'servicios'])->test(FinanzasGastos::class)
            ->assertSet('busqueda', 'luz')->assertSet('rango', 'todo')->assertSet('categoria', 'servicios')
            ->assertSee('Luz del taller');
    }

    // --- Orden y «Mostrar más» -----------------------------------------------------

    public function test_la_lista_va_del_gasto_mas_reciente_al_mas_viejo(): void
    {
        $this->gasto(['concepto' => 'Gasto del dia 10', 'fecha' => '2026-11-10']);
        $this->gasto(['concepto' => 'Gasto del dia 25', 'fecha' => '2026-11-25']);
        $this->gasto(['concepto' => 'Gasto del dia 1 dic', 'fecha' => '2026-12-01']);

        $this->pagina()->set('rango', 'todo')->assertSeeInOrder(['Gasto del dia 1 dic', 'Gasto del dia 25', 'Gasto del dia 10']);
    }

    public function test_pide_los_gastos_de_a_treinta(): void
    {
        foreach (range(1, 31) as $numero) {
            $this->gasto(['concepto' => 'Gasto '.$numero]);
        }

        $pagina = $this->pagina()->assertSee('Mostrar más gastos');
        $this->assertCount(30, $pagina->viewData('filas'));

        $pagina->call('mostrarMas')->assertDontSee('Mostrar más gastos');
        $this->assertCount(31, $pagina->viewData('filas'));

        $pagina->set('busqueda', 'Gasto 3');
        $this->assertSame(30, $pagina->get('limite'));
    }

    // --- Vacío y error -------------------------------------------------------------

    public function test_sin_ningun_gasto_muestra_el_estado_vacio_con_su_boton(): void
    {
        $this->pagina($this->gerente)
            ->assertViewHas('pantalla', 'vacio')
            ->assertSee('Todavía no registrás gastos')
            ->assertSee('Anotá lo que sale de caja')
            ->assertSee('Registrar el primer gasto')
            ->assertDontSee('Gastos del mes')
            ->assertDispatched('subtitulo', texto: 'Lo que gasta el taller')
            ->call('abrirGasto')
            ->assertSet('registrando', true)
            ->assertSeeHtml('Guardar gasto');
    }

    public function test_un_gasto_anulado_saca_a_la_pantalla_del_estado_vacio(): void
    {
        $this->gasto(['anulado' => true, 'concepto' => 'Único gasto, anulado']);

        $this->pagina()->assertViewHas('pantalla', 'datos')->assertSee('Único gasto, anulado');
    }

    public function test_estado_de_error_cuando_falla_la_carga_y_se_puede_reintentar(): void
    {
        $this->escenario();
        $this->trabajarEn($this->taller, $this->dueno);

        $this->mock(ConsultaDeGastos::class, function (MockInterface $consulta): void {
            $consulta->shouldReceive('hayGastos')->andThrow(new QueryException('pgsql', 'select 1', [], new \PDOException('se cortó la conexión')));
        });

        Livewire::withoutLazyLoading()->test(FinanzasGastos::class)
            ->assertViewHas('pantalla', 'error')
            ->assertSee('No pudimos cargar tus gastos')
            ->assertSee('Volver a intentar')
            ->assertSee('Contactar soporte')
            ->assertDontSee('Renta de diciembre')
            ->call('$refresh')
            ->assertSee('No pudimos cargar tus gastos');
    }

    public function test_el_skeleton_se_dibuja_antes_de_las_cifras(): void
    {
        $this->escenario();
        $this->trabajarEn($this->taller, $this->dueno);

        Livewire::test(FinanzasGastos::class)
            ->assertSee('Cargando los gastos…')
            ->assertSee('Vista de Finanzas', false)
            ->assertDontSee('Renta de diciembre');
    }

    // --- Aislamiento entre talleres ------------------------------------------------

    public function test_los_gastos_de_otro_taller_no_se_ven_ni_suman(): void
    {
        $otro = $this->crearTaller()->refresh();
        $tercero = $this->crearTaller()->refresh();
        $this->gasto(['taller' => $otro, 'concepto' => 'Gasto ajeno', 'monto' => 999_900]);
        $this->gasto(['concepto' => 'Gasto propio', 'monto' => 10_000]);

        $pagina = $this->pagina();

        $pagina->assertSee('Gasto propio')->assertDontSee('Gasto ajeno');
        $this->assertSame(10_000, $pagina->viewData('resumen')->gastadoCentavos);

        // El taller que no registró nada propio ve el vacío, aunque otro tenga gastos.
        $this->trabajarEn($tercero, $this->duenoDe($tercero));
        Livewire::withoutLazyLoading()->test(FinanzasGastos::class)->assertViewHas('pantalla', 'vacio');
    }

    public function test_lo_cobrado_de_otro_taller_no_entra_en_el_resultado(): void
    {
        $otro = $this->crearTaller()->refresh();
        $this->pago($this->pedido(['taller' => $otro, 'entrega' => '2026-12-20']), 900_000, ['fecha' => '2026-12-01']);
        $this->gasto(['monto' => 10_000]);

        $this->assertSame(0, $this->pagina()->viewData('resumen')->cobradoCentavos);
    }

    // --- Los cobros siguen igual ---------------------------------------------------

    public function test_los_cobros_siguen_mostrando_lo_de_siempre(): void
    {
        $this->pago($this->pedido(['total' => 100_000, 'entrega' => '2026-12-05']), 50_000);
        $this->gasto(['monto' => 99_900]);

        $this->trabajarEn($this->taller, $this->dueno);

        Livewire::withoutLazyLoading()->test(Finanzas::class)
            ->assertViewHas('pantalla', 'datos')
            ->assertSee('Ingresos del mes')->assertSee('Cobrado este mes')->assertSee('Por cobrar')
            ->assertSee('Registrar pago')
            ->assertDontSee('Resultado del mes')
            ->assertDispatched('subtitulo', texto: 'Q 500 cobrado · Q 500 por cobrar en este mes');
    }
}
