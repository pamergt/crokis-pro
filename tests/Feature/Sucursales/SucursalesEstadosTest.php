<?php

namespace Tests\Feature\Sucursales;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoPedido;
use App\Enums\RangoDeReporte;
use App\Livewire\Taller\Sucursales;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Sucursales\Consolidado;
use App\Services\Sucursales\ConsolidadoDeSucursales;
use App\Services\Sucursales\EstadoDeSucursal;
use App\Services\Sucursales\FilaDeSucursal;
use Carbon\Exceptions\InvalidTimeZoneException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;

/**
 * Los estados de «Sucursales»: sin ventas, con una sucursal pausada o que falla,
 * error al cargar, y que nada de otra persona se cuele jamás.
 */
class SucursalesEstadosTest extends PruebaDeSucursales
{
    private Taller $centro;

    private Taller $norte;

    private Taller $sur;

    private Usuario $persona;

    protected function setUp(): void
    {
        parent::setUp();

        $this->centro = $this->sucursal('Visión Centro');
        $this->norte = $this->sucursal('Visión Norte');
        $this->sur = $this->sucursal('Visión Sur');
        $this->persona = $this->persona([[$this->centro, ClaveRol::Dueno], [$this->norte, ClaveRol::Gerente], [$this->sur, ClaveRol::Dueno]]);
    }

    private function consolidado(?Taller $actual = null): Consolidado
    {
        $this->trabajarEn($actual ?? $this->centro, $this->persona);

        return app(ConsolidadoDeSucursales::class)->para($this->persona, RangoDeReporte::Dias30);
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

    // --- Vacío ---------------------------------------------------------------------

    public function test_sin_ventas_en_el_periodo_el_panel_lo_dice_y_los_totales_quedan_en_cero(): void
    {
        $this->trabajarEn($this->centro, $this->persona);

        Livewire::withoutLazyLoading()->test(Sucursales::class)
            ->assertSee('Todavía no hay ventas en este periodo.')
            ->assertSeeInOrder(['Ventas', 'Q 0'])
            ->assertSeeInOrder(['Atrasados', '0', 'Todo va a tiempo'])
            ->assertSeeInOrder(['Stock bajo', '0', 'Sin alertas de stock'])
            ->assertSee('Visión Norte')
            ->assertDontSee('Los totales cuentan solo las sucursales');
    }

    // --- Pausadas -------------------------------------------------------------------

    public function test_una_sucursal_pausada_se_muestra_atenuada_sin_entrar_ni_cifras_y_fuera_de_los_totales(): void
    {
        $pausada = $this->sucursal('Visión Antigua');
        $this->crearMiembro($pausada, ClaveRol::Dueno, usuario: $this->persona);
        $this->venta($pausada, '2026-09-02 10:00:00', 9_000_000);
        $this->venta($this->centro, '2026-09-02 10:00:00', 100_000);
        $pausada->forceFill(['estado' => 'suspendido'])->save();

        DB::enableQueryLog();
        $consolidado = $this->consolidado();
        $consultas = DB::getQueryLog();

        $fila = $this->fila($consolidado, $pausada);

        $this->assertSame(EstadoDeSucursal::Pausada, $fila->estado);
        $this->assertNull($fila->cifras);
        $this->assertSame(100_000, $consolidado->totales->ventasCentavos, 'Sus Q 90,000 no entran al total.');
        $this->assertSame(['Visión Centro', 'Visión Norte', 'Visión Sur', 'Visión Antigua'], array_map(static fn (FilaDeSucursal $f): string => $f->nombre, $consolidado->sucursales), 'Las pausadas van al final.');
        $this->assertTrue($consolidado->parcial);

        // Ni siquiera se entra a su ámbito para leerla.
        foreach ($consultas as $consulta) {
            $this->assertNotContains((string) $pausada->id, array_map('strval', $consulta['bindings']), 'No se debe leer una sucursal pausada.');
        }

        $this->trabajarEn($this->centro, $this->persona);

        Livewire::withoutLazyLoading()->test(Sucursales::class)
            ->assertSee('Visión Antigua')
            ->assertSee('Cuenta pausada')
            ->assertSee('no cuenta en los totales del grupo')
            ->assertDontSeeHtml('name="taller" value="'.$pausada->uuid.'"')
            ->assertDontSee('Q 90,000')
            ->assertSee('Los totales cuentan solo las sucursales y los datos que podés ver.');
    }

    // --- Una sucursal que falla -------------------------------------------------------

    public function test_una_sucursal_que_falla_no_tumba_la_pantalla_se_anota_y_su_tarjeta_avisa(): void
    {
        Exceptions::fake();
        $this->venta($this->centro, '2026-09-02 10:00:00', 100_000);
        $this->venta($this->sur, '2026-09-02 10:00:00', 50_000);
        // Una zona horaria que no existe rompe la lectura de Norte, y solo la de Norte.
        $this->norte->forceFill(['zona_horaria' => 'No/Existe'])->save();

        $consolidado = $this->consolidado();

        $this->assertSame(EstadoDeSucursal::ConError, $this->fila($consolidado, $this->norte)->estado);
        $this->assertNull($this->fila($consolidado, $this->norte)->cifras);
        $this->assertSame(EstadoDeSucursal::Normal, $this->fila($consolidado, $this->centro)->estado);
        $this->assertSame(150_000, $consolidado->totales->ventasCentavos);
        $this->assertTrue($consolidado->parcial);
        $this->assertSame($this->centro->id, $this->contexto()->tallerId(), 'El ámbito vuelve a la sucursal actual aunque una falle.');
        Exceptions::assertReported(static fn (InvalidTimeZoneException $error): bool => str_contains($error->getMessage(), 'No/Existe'));

        $this->trabajarEn($this->centro, $this->persona);

        Livewire::withoutLazyLoading()->test(Sucursales::class)
            ->assertSee('No pudimos cargar esta sucursal.')
            ->assertSee('Volver a intentar')
            ->assertSee('Visión Centro')
            ->assertSee('Q 1,500')
            ->assertSeeHtml('name="taller" value="'.$this->norte->uuid.'"');
    }

    // --- Error al cargar ----------------------------------------------------------------

    public function test_si_no_se_pueden_leer_las_sucursales_la_tarjeta_de_error_ofrece_reintentar(): void
    {
        $real = $this->consolidado();
        $intentos = 0;

        $this->mock(ConsolidadoDeSucursales::class, function ($mock) use (&$intentos, $real): void {
            $mock->shouldReceive('para')->andReturnUsing(function () use (&$intentos, $real): Consolidado {
                if (++$intentos === 1) {
                    throw new QueryException('pgsql', 'select 1', [], new \Exception('se cayó la conexión'));
                }

                return $real;
            });
        });

        Exceptions::fake();
        $this->trabajarEn($this->centro, $this->persona);

        Livewire::withoutLazyLoading()->test(Sucursales::class)
            ->assertSee('No pudimos cargar tus sucursales')
            ->assertSee('Volver a intentar')
            ->assertSee('Contactar soporte')
            ->assertSeeHtml('wire:click="$refresh"')
            ->assertDontSee('Ventas por sucursal')
            ->call('$refresh')
            ->assertDontSee('No pudimos cargar tus sucursales')
            ->assertSee('Ventas por sucursal')
            ->assertSee('Visión Norte');

        Exceptions::assertReported(QueryException::class);
    }

    // --- Aislamiento ------------------------------------------------------------------

    public function test_nunca_aparece_una_sucursal_que_no_es_de_la_persona(): void
    {
        $ajena = $this->sucursal('Taller de otra persona');
        $desactivada = $this->sucursal('Visión Antigua');
        $pendiente = $this->sucursal('Visión Escuintla');
        $this->crearMiembro($desactivada, ClaveRol::Dueno, EstadoMembresia::Desactivado, usuario: $this->persona);
        $this->crearMiembro($pendiente, ClaveRol::Gerente, EstadoMembresia::Pendiente, usuario: $this->persona);

        foreach ([$ajena, $desactivada, $pendiente] as $taller) {
            $this->venta($taller, '2026-09-02 10:00:00', 7_000_000);
            $this->activo($taller, '2026-09-01');
            $this->insumo($taller, 'Insumo ajeno', 0, 5);
        }
        $this->venta($this->centro, '2026-09-02 10:00:00', 100_000);

        $consolidado = $this->consolidado();

        $this->assertSame(
            ['Visión Centro', 'Visión Norte', 'Visión Sur'],
            array_map(static fn (FilaDeSucursal $f): string => $f->nombre, $consolidado->sucursales),
        );
        $this->assertSame(100_000, $consolidado->totales->ventasCentavos);
        $this->assertSame(0, $consolidado->totales->activos);
        $this->assertSame(0, $consolidado->totales->stockBajo);

        $this->trabajarEn($this->centro, $this->persona);

        Livewire::withoutLazyLoading()->test(Sucursales::class)
            ->assertDontSee('Taller de otra persona')
            ->assertDontSee('Visión Antigua')
            ->assertDontSee('Visión Escuintla')
            ->assertDontSee('Q 70,000');
    }

    public function test_los_datos_de_una_sucursal_no_contaminan_a_las_otras_y_el_ambito_se_restaura(): void
    {
        $this->venta($this->centro, '2026-09-02 10:00:00', 100_000);
        $antes = $this->fila($this->consolidado(), $this->centro)->cifras;

        $this->contexto()->usarPlataforma();
        $this->venta($this->norte, '2026-09-02 10:00:00', 5_000_000);
        $this->activo($this->norte, '2026-09-01');
        $this->insumo($this->norte, 'Tinta', 0, 5);

        $consolidado = $this->consolidado();
        $despues = $this->fila($consolidado, $this->centro)->cifras;

        $this->assertEquals($antes, $despues);
        $this->assertSame(5_000_000, $this->fila($consolidado, $this->norte)->cifras->ventasCentavos);

        // Al terminar, la persona sigue trabajando solo en su sucursal actual: ve únicamente sus pedidos.
        $this->assertSame($this->centro->id, $this->contexto()->tallerId());
        $this->assertSame(1, Pedido::query()->where('estado', EstadoPedido::EntregadoEnTaller)->count());
    }

    public function test_el_consolidado_no_depende_de_cual_sea_la_sucursal_actual(): void
    {
        $this->venta($this->centro, '2026-09-02 10:00:00', 100_000);
        $this->venta($this->norte, '2026-09-02 10:00:00', 300_000);

        $desdeCentro = $this->consolidado($this->centro);
        $desdeNorte = $this->consolidado($this->norte);

        $this->assertEquals($desdeCentro->totales, $desdeNorte->totales);
        $this->assertTrue($this->fila($desdeNorte, $this->norte)->actual);
        $this->assertFalse($this->fila($desdeNorte, $this->centro)->actual);
    }
}
