<?php

namespace Tests\Feature\Sucursales;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Enums\RangoDeReporte;
use App\Livewire\Taller\Sucursales;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Sucursales\Consolidado;
use App\Services\Sucursales\ConsolidadoDeSucursales;
use App\Services\Sucursales\EstadoDeSucursal;
use App\Services\Sucursales\FilaDeSucursal;
use Livewire\Livewire;

/**
 * Cada cifra se muestra solo si, EN ESA sucursal, el rol de la persona tiene el
 * permiso que la respalda; lo que no ve queda en «—» y no se suma a los totales.
 *
 * Roles: Dueño en Centro (ve todo), Ventas en Norte (solo pedidos), Operario en Sur
 * (nada) y Gerente en Este, que en estas pruebas solo tiene `reportes.ver`.
 */
class SucursalesPermisosTest extends PruebaDeSucursales
{
    private Taller $centro;

    private Taller $norte;

    private Taller $sur;

    private Taller $este;

    private Usuario $persona;

    protected function setUp(): void
    {
        parent::setUp();

        $this->centro = $this->sucursal('Visión Centro');
        $this->norte = $this->sucursal('Visión Norte');
        $this->sur = $this->sucursal('Visión Sur');
        $this->este = $this->sucursal('Visión Este');
        $this->persona = $this->persona([
            [$this->centro, ClaveRol::Dueno],
            [$this->norte, ClaveRol::Ventas],
            [$this->sur, ClaveRol::Operario],
            [$this->este, ClaveRol::Gerente],
        ]);
        $this->limitarRol(ClaveRol::Gerente, ['reportes.ver']);

        // Cada sucursal tiene de todo: una venta de Q 1,000 + un pedido en curso atrasado con saldo,
        // un insumo por reponer y horas programadas. Lo que cambia es lo que la persona puede ver.
        foreach ([$this->centro, $this->norte, $this->sur, $this->este] as $taller) {
            $this->venta($taller, '2026-09-02 10:00:00', 100_000);
            $pedido = $this->activo($taller, '2026-09-01', EstadoPedido::EnProduccion, 50_000);
            $this->insumo($taller, 'Tinta', 1, 5);
            $this->horario($taller);
            $this->programar($pedido, '2026-09-02', 10);
        }
    }

    private function consolidado(): Consolidado
    {
        $this->trabajarEn($this->centro, $this->persona);

        return app(ConsolidadoDeSucursales::class)->para($this->persona, RangoDeReporte::Dias30);
    }

    private function fila(string $nombre): FilaDeSucursal
    {
        foreach ($this->consolidado()->sucursales as $fila) {
            if ($fila->nombre === $nombre) {
                return $fila;
            }
        }

        $this->fail("No hay una sucursal «{$nombre}».");
    }

    public function test_el_dueno_ve_todas_las_cifras(): void
    {
        $centro = $this->fila('Visión Centro')->cifras;

        $this->assertSame(100_000, $centro->ventasCentavos);
        $this->assertSame(1, $centro->completados);
        $this->assertSame(1, $centro->activos);
        $this->assertSame(1, $centro->atrasados);
        $this->assertSame(1, $centro->stockBajo);
        $this->assertSame(25, $centro->capacidad);
        $this->assertTrue($centro->puedeVerReportes);
        $this->assertFalse($centro->ocultaAlgo);
    }

    public function test_ventas_solo_ve_pedidos_en_su_sucursal(): void
    {
        $norte = $this->fila('Visión Norte')->cifras;

        $this->assertNull($norte->ventasCentavos);
        $this->assertNull($norte->completados, 'Sin `reportes.ver` no hay reportes de ninguna clase.');
        $this->assertSame(1, $norte->activos);
        $this->assertSame(1, $norte->atrasados);
        $this->assertNull($norte->porCobrarCentavos, 'Ventas solo ve los cobros propios (`finanzas.ver_propias`), no los de la sucursal.');
        $this->assertNull($norte->capacidad);
        $this->assertNull($norte->stockBajo);
        $this->assertFalse($norte->puedeVerReportes);
        $this->assertTrue($norte->ocultaAlgo);
    }

    public function test_el_operario_no_ve_ninguna_cifra_pero_si_su_tarjeta(): void
    {
        $sur = $this->fila('Visión Sur');

        $this->assertSame(EstadoDeSucursal::Normal, $sur->estado);
        $this->assertSame('Operario', $sur->rol);

        foreach (['ventasCentavos', 'completados', 'activos', 'atrasados', 'porCobrarCentavos', 'capacidad', 'stockBajo'] as $cifra) {
            $this->assertNull($sur->cifras->{$cifra}, $cifra);
        }
    }

    public function test_sin_ver_precios_se_ven_los_completados_pero_no_las_ventas(): void
    {
        $este = $this->fila('Visión Este')->cifras;

        $this->assertNull($este->ventasCentavos);
        $this->assertNull($este->ventasAnterioresCentavos);
        $this->assertSame(1, $este->completados);
        $this->assertNull($este->activos);
        $this->assertTrue($este->puedeVerReportes);
    }

    public function test_lo_que_no_se_ve_no_se_suma_a_los_totales(): void
    {
        $totales = $this->consolidado()->totales;

        $this->assertSame(100_000, $totales->ventasCentavos, 'Solo Centro muestra ventas.');
        $this->assertSame(2, $totales->completados, 'Centro y Este.');
        $this->assertSame(2, $totales->activos, 'Centro y Norte.');
        $this->assertSame(2, $totales->atrasados);
        $this->assertSame(50_000 + 100_000, $totales->porCobrarCentavos, 'Solo Centro: su venta y su pedido en curso, sin abonos.');
        $this->assertSame(1, $totales->stockBajo, 'Solo Centro.');
        $this->assertTrue($this->consolidado()->parcial);
    }

    public function test_la_pantalla_pone_una_raya_donde_no_hay_permiso_y_avisa_que_los_totales_son_parciales(): void
    {
        $this->trabajarEn($this->centro, $this->persona);

        $html = Livewire::withoutLazyLoading()->test(Sucursales::class)
            ->assertSee('Los totales cuentan solo las sucursales y los datos que podés ver.')
            ->assertSee('No disponible con tu rol en esta sucursal')
            ->assertSeeInOrder(['Ventas', 'Q 1,000'])
            ->assertSee('100% del grupo')
            ->html();

        // Las ventas por sucursal solo dibujan a Centro: las demás no muestran ventas.
        $this->assertSame(1, substr_count($html, '% del grupo'));
    }

    public function test_un_plan_sin_reportes_deja_las_ventas_en_raya_con_su_nota(): void
    {
        $sinReportes = $this->sucursal('Visión Oriente', conReportes: false);
        $this->crearMiembro($sinReportes, ClaveRol::Dueno, usuario: $this->persona);
        $this->venta($sinReportes, '2026-09-02 10:00:00', 900_000);

        $fila = $this->fila('Visión Oriente');

        $this->assertNull($fila->cifras->ventasCentavos);
        $this->assertNull($fila->cifras->completados);
        $this->assertTrue($fila->cifras->planSinReportes);
        $this->assertTrue($fila->cifras->puedeVerReportes);
        $this->assertSame(100_000, $this->consolidado()->totales->ventasCentavos, 'Sus Q 9,000 no entran al total.');

        $this->trabajarEn($this->centro, $this->persona);

        Livewire::withoutLazyLoading()->test(Sucursales::class)
            ->assertSee('Plan sin reportes')
            ->assertSee('El plan de esta sucursal no incluye reportes');
    }

    public function test_sin_acceso_a_las_ventas_de_ninguna_sucursal_los_totales_y_el_panel_lo_dicen(): void
    {
        $solo = $this->persona([[$this->norte, ClaveRol::Ventas], [$this->sur, ClaveRol::Ventas]]);

        $this->trabajarEn($this->norte, $solo);

        Livewire::withoutLazyLoading()->test(Sucursales::class)
            ->assertSee('Ninguna sucursal te las muestra')
            ->assertSee('Ninguna de tus sucursales te muestra sus ventas')
            ->assertDontSee('Todavía no hay ventas en este periodo.')
            ->assertSeeInOrder(['Pedidos activos', '2']);
    }
}
