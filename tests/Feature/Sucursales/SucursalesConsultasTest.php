<?php

namespace Tests\Feature\Sucursales;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Enums\RangoDeReporte;
use App\Livewire\Taller\Sucursales;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Sucursales\ConsolidadoDeSucursales;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * El presupuesto de consultas de «Sucursales»: unas diez por sucursal (más las dos
 * que fijan y restauran su ámbito), sin importar cuántos datos tenga cada una, y
 * ninguna que crezca con los pedidos, los insumos o los cobros.
 */
class SucursalesConsultasTest extends PruebaDeSucursales
{
    /** Consultas de una sucursal con todo permitido: plan (2), ventas, pedidos, cobros, stock y capacidad (4). */
    private const POR_SUCURSAL = 10;

    /** Las dos consultas con que `ContextoTaller` fija el ámbito de la sucursal y lo devuelve. */
    private const DE_AMBITO = 2;

    /**
     * @return array{0: Usuario, 1: Taller}
     */
    private function grupo(int $sucursales, int $pedidosPorSucursal = 2): array
    {
        $talleres = [];
        $this->contexto()->usarPlataforma();

        for ($i = 1; $i <= $sucursales; $i++) {
            $taller = $this->sucursal("Visón {$i}");
            $talleres[] = $taller;

            for ($pedido = 0; $pedido < $pedidosPorSucursal; $pedido++) {
                $this->venta($taller, '2026-09-02 10:00:00', 100_000 * ($i + $pedido));
                $enCurso = $this->activo($taller, '2026-09-01', EstadoPedido::EnProduccion, 50_000);
                $this->pago($enCurso, 10_000);
                $this->insumo($taller, "Insumo {$pedido}", 0, 5);
            }

            $this->horario($taller);
            $this->programar($enCurso, '2026-09-02', 10);
        }

        $persona = $this->persona(array_map(static fn (Taller $taller): array => [$taller, ClaveRol::Dueno], $talleres));

        return [$persona, $talleres[0]];
    }

    private function consultas(Usuario $persona, Taller $actual): int
    {
        $this->trabajarEn($actual, $persona);
        app(ConsolidadoDeSucursales::class)->para($persona, RangoDeReporte::Dias30); // calienta la caché de permisos de los roles

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(ConsolidadoDeSucursales::class)->para($persona, RangoDeReporte::Dias30);
        $consultas = DB::getQueryLog();
        DB::disableQueryLog();
        fwrite(STDERR, 'CONSULTAS '.count($consultas)."\n".implode("\n", array_map(fn ($c) => substr($c['query'], 0, 150), $consultas))."\n");

        return count($consultas);
    }

    public function test_cinco_sucursales_caben_en_el_presupuesto_de_consultas(): void
    {
        [$persona, $actual] = $this->grupo(5);

        $consultas = $this->consultas($persona, $actual);

        // Las de armar la lista (membresías, talleres y roles) más lo de cada sucursal.
        $this->assertLessThanOrEqual(3 + 5 * (self::POR_SUCURSAL + self::DE_AMBITO), $consultas);
        $this->assertGreaterThanOrEqual(5 * self::POR_SUCURSAL, $consultas, 'Si baja mucho, alguna cifra dejó de leerse.');
    }

    public function test_las_consultas_crecen_solo_con_las_sucursales_no_con_los_datos(): void
    {
        [$persona, $actual] = $this->grupo(2, pedidosPorSucursal: 1);
        $pocas = $this->consultas($persona, $actual);

        [$persona5, $actual5] = $this->grupo(5, pedidosPorSucursal: 6);
        $muchas = $this->consultas($persona5, $actual5);

        $this->assertSame(
            3 * (self::POR_SUCURSAL + self::DE_AMBITO),
            $muchas - $pocas,
            'Cada sucursal de más suma una cantidad fija de consultas, tenga los pedidos que tenga.',
        );
    }

    public function test_la_pantalla_completa_cabe_en_el_mismo_presupuesto(): void
    {
        [$persona, $actual] = $this->grupo(5);
        $this->trabajarEn($actual, $persona);

        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::withoutLazyLoading()->test(Sucursales::class)->assertSee('Visón 5');
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(90, $total, 'La petición completa, con autenticación y la vista, no pasa de unas 90 consultas con cinco sucursales.');
    }
}
