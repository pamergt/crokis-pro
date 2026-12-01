<?php

namespace Tests\Feature\Produccion;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Produccion\CalendarioDeProduccion;
use App\Services\Produccion\CalendarioSemana;
use Database\Seeders\CatalogosSeeder;
use Database\Seeders\DemoOperacionSeeder;
use Database\Seeders\DemoProduccionSeeder;
use Tests\TestCase;

/**
 * La agenda de ejemplo de «Mono Branding»: completa lo que dejó DemoOperacionSeeder
 * con trabajos asignados, trabajos sin asignar y los atrasos del prototipo.
 */
class DemoProduccionSeederTest extends TestCase
{
    private Taller $mono;

    private Usuario $gerente;

    private Usuario $operario;

    protected function setUp(): void
    {
        parent::setUp();

        // El martes 1 de diciembre: la semana va del lunes 30 de noviembre al domingo 6.
        $this->travelTo('2026-12-01 10:00:00');
        $this->seed(CatalogosSeeder::class);

        $this->mono = $this->crearTaller(['nombre' => 'Mono Branding'])->refresh();
        $this->gerente = $this->crearMiembro($this->mono, ClaveRol::Gerente, usuario: Usuario::factory()->create(['correo' => 'luis@monobranding.gt'])->refresh());
        $this->operario = $this->crearMiembro($this->mono, ClaveRol::Operario, usuario: Usuario::factory()->create(['correo' => 'elder.ramirez@gmail.com'])->refresh());

        foreach ([22, 22, 22, 22, 22, 12, 0] as $indice => $horas) {
            $this->mono->horarios()->create(['dia_semana' => $indice + 1, 'abierto' => $horas > 0, 'desde' => $horas > 0 ? '08:00' : null, 'hasta' => $horas > 0 ? '17:30' : null, 'horas_produccion' => $horas]);
        }

        $this->seed(DemoOperacionSeeder::class);
    }

    public function test_deja_la_bandeja_con_trabajos_y_un_pedido_sin_horas(): void
    {
        $this->seed(DemoProduccionSeeder::class);

        $this->trabajarEn($this->mono, $this->gerente);
        $semana = app(CalendarioDeProduccion::class)->semana($this->mono, $this->gerente, CalendarioSemana::de(null, CalendarioSemana::hoyDe($this->mono)));

        $clientes = array_map(fn ($tarjeta) => $tarjeta->cliente.($tarjeta->esNuevo() ? ' (sin horas)' : ' '.$tarjeta->horas.' h'), $semana->pendientes);
        sort($clientes);

        $this->assertSame(['Bar La Bodeguita 4 h', 'Ferretería El Roble 3 h', 'Taller Mecánico Sur (sin horas)', 'Xela Runners 5 h'], $clientes);
        $this->assertSame(4, $semana->pedidosSinAsignar());
    }

    public function test_los_pedidos_nuevos_estan_aprobados_con_su_mockup_y_siguen_la_numeracion(): void
    {
        $siguiente = $this->mono->refresh()->siguiente_numero_pedido;

        $this->seed(DemoProduccionSeeder::class);

        $nuevos = Pedido::query()->where('numero', '>=', $siguiente)->with('mockups')->orderBy('numero')->get();

        $this->assertCount(2, $nuevos);
        $this->assertSame([EstadoPedido::Aprobado], $nuevos->pluck('estado')->unique()->all());
        $this->assertSame([EstadoMockup::Aprobado], $nuevos->flatMap->mockups->pluck('estado')->unique()->all());
        $this->assertSame($siguiente + 2, $this->mono->refresh()->siguiente_numero_pedido);
    }

    public function test_suma_trabajos_a_pedidos_que_ya_existian_en_otros_dias_de_la_semana(): void
    {
        $antes = Programacion::query()->asignadas()->count();

        $this->seed(DemoProduccionSeeder::class);

        $this->assertSame($antes + 3, Programacion::query()->asignadas()->count());
        $this->assertSame(
            2,
            Programacion::query()->whereHas('pedido.items', fn ($items) => $items->where('descripcion', 'Camisas serigrafía, 2 tintas'))->count(),
        );
    }

    public function test_lo_que_falta_por_hacer_en_las_maquinas_del_operario_pasa_a_ser_suyo(): void
    {
        $this->seed(DemoProduccionSeeder::class);

        $suyas = Programacion::query()->where('responsable_id', $this->operario->getKey())->get();

        $this->assertNotEmpty($suyas);
        $this->assertNotContains(EstadoDeProgramacion::Terminada, $suyas->pluck('estado')->all());
        $this->assertSame([], $suyas->filter(fn ($trabajo) => $trabajo->maquina_id === null)->all(), 'La bandeja sigue sin responsable propio.');
    }

    public function test_es_idempotente(): void
    {
        $this->seed(DemoProduccionSeeder::class);
        $programaciones = Programacion::query()->count();
        $pedidos = Pedido::query()->count();

        $this->seed(DemoProduccionSeeder::class);

        $this->assertSame($programaciones, Programacion::query()->count());
        $this->assertSame($pedidos, Pedido::query()->count());
    }

    public function test_no_hace_nada_si_no_existe_el_taller_de_demostracion(): void
    {
        $this->mono->forceFill(['nombre' => 'Otro taller'])->save();
        $programaciones = Programacion::query()->count();

        $this->seed(DemoProduccionSeeder::class);

        $this->assertSame($programaciones, Programacion::query()->count());
    }
}
