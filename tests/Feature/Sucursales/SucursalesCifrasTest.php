<?php

namespace Tests\Feature\Sucursales;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Enums\RangoDeReporte;
use App\Livewire\Taller\Sucursales;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Services\Finanzas\ConsultaDeCobros;
use App\Services\Finanzas\RangoDeCobros;
use App\Services\Inventario\ConsultaDeInventario;
use App\Services\Pedidos\PlazoDeEntrega;
use App\Services\Produccion\CalendarioSemana;
use App\Services\Produccion\CargaDeProduccion;
use App\Services\Reportes\ReporteDelTaller;
use App\Services\Sucursales\Consolidado;
use App\Services\Sucursales\ConsolidadoDeSucursales;
use App\Services\Sucursales\FilaDeSucursal;
use App\Services\Taller\ResumenDelTaller;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/**
 * Las cifras de «Sucursales»: cada una es la que muestra la propia sucursal con
 * sus servicios (Reportes, Inicio, Finanzas, Inventario y Producción), el periodo
 * y su variación, los totales del grupo y el orden por ventas.
 *
 * Reloj fijo: viernes 4 de septiembre de 2026. Con él, «30 días» va del 6 de agosto
 * al 4 de septiembre y su periodo anterior, del 7 de julio al 5 de agosto.
 */
class SucursalesCifrasTest extends PruebaDeSucursales
{
    private Taller $centro;

    private Taller $norte;

    private Taller $sur;

    private Usuario $persona;

    protected function setUp(): void
    {
        parent::setUp();

        $this->centro = $this->sucursal('Visión Centro', ['municipio_zona' => 'Zona 1']);
        $this->norte = $this->sucursal('Visión Norte', ['municipio_zona' => 'Zona 17']);
        $this->sur = $this->sucursal('Visión Sur', ['municipio_zona' => 'Villa Nueva']);
        $this->persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$this->norte, ClaveRol::Gerente], [$this->sur, ClaveRol::Dueno]]);

        $this->poblarCentro();
        $this->poblarNorte();
    }

    /**
     * Ventas: Q 10,000 y Q 5,000 en los últimos 30 días contra Q 4,000 del periodo anterior; 3 pedidos
     * en curso (2 atrasados) más un borrador y un rechazado que no cuentan; Q 22,200 por cobrar en
     * todo el historial; 2 insumos por reponer; 20 de 40 h de producción programadas esta semana.
     */
    private function poblarCentro(): void
    {
        $this->venta($this->centro, '2026-09-02 10:00:00', 1_000_000);
        $this->venta($this->centro, '2026-08-20 10:00:00', 500_000);
        $this->venta($this->centro, '2026-07-15 10:00:00', 400_000);

        $adelante = $this->activo($this->centro, '2026-09-10', EstadoPedido::Aprobado, 100_000);
        $this->activo($this->centro, '2026-09-03', EstadoPedido::EnProduccion, 200_000);
        $this->activo($this->centro, '2026-08-30', EstadoPedido::Listo, 50_000);
        $this->activo($this->centro, '2026-09-01', EstadoPedido::Borrador, 999_000);
        $this->activo($this->centro, '2026-09-01', EstadoPedido::Rechazado, 999_000);
        $this->pago($adelante, 30_000);

        $this->insumo($this->centro, 'Tinta negra', 0, 5);
        $this->insumo($this->centro, 'Emulsión', 3, 5);
        $this->insumo($this->centro, 'Pantallas', 10, 5);

        $this->horario($this->centro);
        $this->programar($adelante, '2026-09-02', 20);
    }

    /**
     * Ventas: Q 3,000 esta semana; un pedido en curso que se entrega mañana; Q 3,800 por cobrar;
     * un insumo por reponer; 8 de 40 h de producción programadas.
     */
    private function poblarNorte(): void
    {
        $this->venta($this->norte, '2026-09-01 10:00:00', 300_000);
        $enCurso = $this->activo($this->norte, '2026-09-05', EstadoPedido::EnProduccion, 80_000);

        $this->insumo($this->norte, 'Hilo', 1, 4);

        $this->horario($this->norte);
        $this->programar($enCurso, '2026-09-03', 8);
    }

    private function consolidado(?RangoDeReporte $rango = null, ?Taller $actual = null, ?Usuario $persona = null): Consolidado
    {
        $this->trabajarEn($actual ?? $this->centro, $persona ?? $this->persona);

        return app(ConsolidadoDeSucursales::class)->para($persona ?? $this->persona, $rango ?? RangoDeReporte::Dias30);
    }

    private function fila(Consolidado $consolidado, Taller $taller): FilaDeSucursal
    {
        foreach ($consolidado->sucursales as $fila) {
            if ($fila->uuid === $taller->uuid) {
                return $fila;
            }
        }

        $this->fail("La sucursal {$taller->nombre} no está en el consolidado.");
    }

    /**
     * Corre algo dentro de una sucursal con el rol de la persona ahí: lo que ve su propia pantalla.
     *
     * @template T
     *
     * @param  callable(): T  $tarea
     * @return T
     */
    private function dentroDe(Taller $taller, callable $tarea): mixed
    {
        $membresia = Membresia::query()->with('rol')->where('taller_id', $taller->id)->where('usuario_id', $this->persona->id)->firstOrFail();

        return $this->contexto()->comoTaller($taller, $tarea, $membresia);
    }

    public function test_las_cifras_de_centro_son_las_que_se_esperan(): void
    {
        $centro = $this->fila($this->consolidado(), $this->centro)->cifras;

        $this->assertSame(1_500_000, $centro->ventasCentavos);
        $this->assertSame(400_000, $centro->ventasAnterioresCentavos);
        $this->assertSame(2, $centro->completados);
        $this->assertSame(1, $centro->completadosAnteriores);
        $this->assertSame(3, $centro->activos);
        $this->assertSame(2, $centro->atrasados);
        $this->assertSame(2_220_000, $centro->porCobrarCentavos);
        $this->assertSame(2, $centro->stockBajo);
        $this->assertSame(50, $centro->capacidad);
        $this->assertFalse($centro->ocultaAlgo);
    }

    public function test_cada_cifra_es_la_que_calculan_los_servicios_de_la_propia_sucursal(): void
    {
        $consolidado = $this->consolidado();

        foreach ([$this->centro, $this->norte, $this->sur] as $taller) {
            $cifras = $this->fila($consolidado, $taller)->cifras;

            [$reporte, $resumen, $cobros, $alertas, $carga] = $this->dentroDe($taller, fn (): array => [
                app(ReporteDelTaller::class)->generar($taller, RangoDeReporte::Dias30, true),
                app(ResumenDelTaller::class)->para($taller, $this->persona),
                app(ConsultaDeCobros::class)->resumen($this->persona, RangoDeCobros::Todo, PlazoDeEntrega::para($taller)),
                app(ConsultaDeInventario::class)->panorama()->alertas,
                app(CargaDeProduccion::class)->deLaSemana($taller, CalendarioSemana::de(null, CalendarioSemana::hoyDe($taller))),
            ]);

            $this->assertSame($reporte->ventas?->ventasCentavos ?? 0, $cifras->ventasCentavos, "Ventas de {$taller->nombre}");
            $this->assertSame($reporte->ventas?->ventasAnterioresCentavos ?? 0, $cifras->ventasAnterioresCentavos, "Ventas anteriores de {$taller->nombre}");
            $this->assertSame($reporte->ventas?->pedidos ?? 0, $cifras->completados, "Completados de {$taller->nombre}");
            $this->assertSame($resumen->pedidosActivos, $cifras->activos, "Activos de {$taller->nombre}");
            $this->assertSame($resumen->pedidosAtrasados, $cifras->atrasados, "Atrasados de {$taller->nombre}");
            $this->assertSame($cobros->porCobrarCentavos, $cifras->porCobrarCentavos, "Por cobrar de {$taller->nombre}");
            $this->assertSame($resumen->insumosPorReponer->count(), $cifras->stockBajo, "Stock bajo de {$taller->nombre} (Inicio)");
            $this->assertSame(count($alertas), $cifras->stockBajo, "Stock bajo de {$taller->nombre} (Inventario)");
            $this->assertSame(
                $carga->capacidadSemanal() > 0 ? (int) round($carga->horasProgramadas() / $carga->capacidadSemanal() * 100) : null,
                $cifras->capacidad,
                "Capacidad de {$taller->nombre}",
            );
        }
    }

    public function test_sin_movimiento_las_cifras_son_cero_y_sin_horario_no_hay_capacidad(): void
    {
        $sur = $this->fila($this->consolidado(), $this->sur)->cifras;

        $this->assertSame(0, $sur->ventasCentavos);
        $this->assertSame(0, $sur->completados);
        $this->assertSame(0, $sur->activos);
        $this->assertSame(0, $sur->atrasados);
        $this->assertSame(0, $sur->porCobrarCentavos);
        $this->assertSame(0, $sur->stockBajo);
        $this->assertNull($sur->capacidad, 'Sin horario de producción no hay contra qué medir.');
    }

    public function test_los_totales_suman_las_sucursales_que_se_leyeron(): void
    {
        $totales = $this->consolidado()->totales;

        $this->assertSame(1_800_000, $totales->ventasCentavos);
        $this->assertSame(400_000, $totales->ventasAnterioresCentavos);
        $this->assertSame(3, $totales->completados);
        $this->assertSame(4, $totales->activos);
        $this->assertSame(2, $totales->atrasados);
        $this->assertSame(1, $totales->sucursalesConAtrasos);
        $this->assertSame(2_600_000, $totales->porCobrarCentavos);
        $this->assertSame(3, $totales->stockBajo);
        $this->assertSame(350, $totales->variacionDeVentas());
    }

    public function test_las_sucursales_van_de_la_que_mas_vendio_a_la_que_menos(): void
    {
        $consolidado = $this->consolidado();

        $this->assertSame(
            ['Visión Centro', 'Visión Norte', 'Visión Sur'],
            array_map(static fn (FilaDeSucursal $fila): string => $fila->nombre, $consolidado->sucursales),
        );

        // La participación suma 100 y la barra más larga es la de quien más vendió.
        $this->assertSame([83, 17, 0], array_map($consolidado->participacion(...), $consolidado->sucursales));
        $this->assertSame([100, 20, 0], array_map($consolidado->proporcion(...), $consolidado->sucursales));

        // Si Norte vende más, pasa al frente (el orden sale de las ventas, no del nombre).
        $this->contexto()->usarPlataforma();
        $this->venta($this->norte, '2026-09-03 10:00:00', 5_000_000);
        $this->assertSame('Visión Norte', $this->consolidado()->sucursales[0]->nombre);
    }

    public function test_el_periodo_cambia_las_ventas_y_su_variacion(): void
    {
        $semana = $this->fila($this->consolidado(RangoDeReporte::Dias7), $this->centro);

        $this->assertSame(1_000_000, $semana->cifras->ventasCentavos);
        $this->assertSame(1, $semana->cifras->completados);
        $this->assertSame(0, $semana->cifras->ventasAnterioresCentavos);
        $this->assertNull($semana->variacionDeVentas(), 'Sin ventas en el periodo anterior no hay con qué comparar.');

        $mes = $this->consolidado(RangoDeReporte::EsteMes);
        $this->assertSame(1_000_000, $this->fila($mes, $this->centro)->cifras->ventasCentavos);
        $this->assertSame(1_300_000, $mes->totales->ventasCentavos);

        $treinta = $this->fila($this->consolidado(), $this->centro);
        $this->assertSame(275, $treinta->variacionDeVentas());
        $this->assertSame('6 ago – 4 sep 2026', $this->consolidado()->periodo->texto());
    }

    public function test_lo_que_no_depende_del_periodo_no_cambia_con_el_(): void
    {
        $treinta = $this->fila($this->consolidado(RangoDeReporte::Dias30), $this->centro)->cifras;
        $siete = $this->fila($this->consolidado(RangoDeReporte::Dias7), $this->centro)->cifras;

        $this->assertSame($treinta->activos, $siete->activos);
        $this->assertSame($treinta->porCobrarCentavos, $siete->porCobrarCentavos);
        $this->assertSame($treinta->stockBajo, $siete->stockBajo);
        $this->assertSame($treinta->capacidad, $siete->capacidad);
    }

    public function test_el_nombre_la_zona_y_el_rol_de_cada_tarjeta_salen_de_la_sucursal_y_la_membresia(): void
    {
        $consolidado = $this->consolidado();
        $norte = $this->fila($consolidado, $this->norte);

        $this->assertSame('Zona 17 · Guatemala', $norte->zona);
        $this->assertSame('Gerente', $norte->rol);
        $this->assertSame('Administrador', $this->fila($consolidado, $this->centro)->rol);
        $this->assertTrue($this->fila($consolidado, $this->centro)->actual);
        $this->assertFalse($norte->actual);
    }

    // --- La pantalla ------------------------------------------------------------------

    public function test_la_pantalla_dibuja_los_totales_las_ventas_por_sucursal_y_una_tarjeta_por_sucursal(): void
    {
        $this->pantalla($this->persona, $this->centro)
            ->assertSeeInOrder(['7 días', '30 días', 'Este mes', 'Trimestre'])
            ->assertSee('6 ago – 4 sep 2026')
            ->assertSeeInOrder(['Ventas', 'Q 18,000', '+350% vs. anterior'])
            ->assertSeeInOrder(['Pedidos completados', '3'])
            ->assertSeeInOrder(['Pedidos activos', '4'])
            ->assertSeeInOrder(['Atrasados', '2', 'En 1 sucursal'])
            ->assertSeeInOrder(['Por cobrar', 'Q 26,000'])
            ->assertSeeInOrder(['Stock bajo', '3', 'Insumos por reponer'])
            ->assertSee('Ventas por sucursal')
            ->assertSee('83% del grupo')
            ->assertSee('17% del grupo')
            ->assertSee('Sucursal por sucursal')
            ->assertSeeInOrder(['Visión Centro', 'Estás aquí', 'Zona 1 · Guatemala · Tu rol: Administrador', 'Visión Norte', 'Visión Sur'])
            ->assertSee('Zona 17 · Guatemala · Tu rol: Gerente')
            ->assertSee('Villa Nueva · Guatemala')
            ->assertSee('Q 15,000')
            ->assertSee('+275%')
            ->assertSee('50%')
            ->assertSee('2 insumos')
            ->assertDontSee('Los totales cuentan solo las sucursales y los datos que podés ver.');
    }

    public function test_el_atraso_de_una_sucursal_sale_en_rojo_solo_si_es_mayor_que_cero(): void
    {
        $html = $this->pantalla($this->persona, $this->centro)->html();

        // Solo la cifra de atrasados de Centro (2) va en rojo; Norte y Sur tienen 0.
        preg_match_all('/text-error">\s*(\d+)\s*</', $html, $rojos);

        $this->assertSame(['2'], $rojos[1]);
    }

    public function test_la_barra_superior_dice_cuanto_se_vendio_en_el_grupo(): void
    {
        $this->pantalla($this->persona, $this->centro)
            ->assertDispatched('subtitulo', texto: 'Q 18,000 vendidos · 3 pedidos completados en 30 días · 3 sucursales');

        $this->pantalla($this->persona, $this->centro, '7-dias')
            ->assertDispatched('subtitulo', texto: 'Q 13,000 vendidos · 2 pedidos completados en 7 días · 3 sucursales');
    }

    public function test_el_periodo_se_elige_con_chips_y_queda_en_la_url(): void
    {
        $pantalla = $this->pantalla($this->persona, $this->centro);

        $pantalla->assertSet('rango', '30-dias')
            ->assertSeeHtml('aria-pressed="true"')
            ->call('elegirRango', '7-dias')
            ->assertSet('rango', '7-dias')
            ->assertSee('29 ago – 4 sep 2026')
            ->assertSee('Q 13,000')
            ->call('elegirRango', 'no-es-un-rango')
            ->assertSet('rango', '7-dias');

        $this->pantalla($this->persona, $this->centro, 'este-mes')->assertSet('rango', 'este-mes')->assertSee('1 – 4 sep 2026');
        $this->pantalla($this->persona, $this->centro, 'basura')->assertSet('rango', '30-dias');
    }

    public function test_el_periodo_no_se_puede_cambiar_desde_el_navegador(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->trabajarEn($this->centro, $this->persona);
        Livewire::withoutLazyLoading()->test(Sucursales::class)->set('rango', '7-dias');
    }
}
