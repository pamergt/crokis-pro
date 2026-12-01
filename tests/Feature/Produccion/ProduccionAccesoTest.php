<?php

namespace Tests\Feature\Produccion;

use App\Enums\EstadoPedido;
use App\Livewire\Taller\Produccion;
use App\Models\Produccion\Programacion;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Quién entra a Producción y a cuál de sus vistas, quién puede programar y que
 * un taller nunca llega a los trabajos de otro.
 */
class ProduccionAccesoTest extends TestCase
{
    use PruebaDeProduccion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararProduccion();
    }

    public function test_dueno_y_gerente_entran_a_las_tres_vistas(): void
    {
        foreach ([$this->dueno, $this->gerente] as $persona) {
            foreach (['calendario', 'estaciones', 'carga'] as $vista) {
                $this->entrarComo($persona, $this->taller)
                    ->get(route('taller.produccion', $vista === 'calendario' ? [] : $vista))
                    ->assertOk()
                    ->assertSee('Cargando la agenda');
            }
        }
    }

    public function test_el_operario_solo_entra_al_calendario(): void
    {
        $this->entrarComo($this->operario, $this->taller)->get(route('taller.produccion'))->assertOk();
        $this->entrarComo($this->operario, $this->taller)->get(route('taller.produccion', 'estaciones'))->assertForbidden();
        $this->entrarComo($this->operario, $this->taller)->get(route('taller.produccion', 'carga'))->assertForbidden();
    }

    public function test_ventas_no_entra_a_produccion(): void
    {
        $this->entrarComo($this->ventas, $this->taller)->get(route('taller.produccion'))->assertForbidden();
    }

    public function test_una_vista_que_no_existe_es_404(): void
    {
        $this->entrarComo($this->dueno, $this->taller)->get('/produccion/otra')->assertNotFound();
    }

    public function test_quien_no_es_del_taller_no_entra(): void
    {
        $this->entrarComo($this->crearInterno())->get(route('taller.produccion'))->assertNotFound();
    }

    public function test_solo_quien_programa_arrastra_y_ve_la_bandeja(): void
    {
        $this->trabajo($this->pedido(EstadoPedido::Aprobado));

        $this->como($this->gerente);
        Livewire::withoutLazyLoading()->test(Produccion::class)
            ->assertViewHas('puedeProgramar', true)
            ->assertSee('Sin asignar')
            ->assertSeeHtml('data-columna="bandeja"');

        $this->como($this->operario);
        Livewire::withoutLazyLoading()->test(Produccion::class)
            ->assertViewHas('puedeProgramar', false)
            ->assertDontSee('Sin asignar')
            ->assertDontSeeHtml('data-columna=');
    }

    public function test_el_operario_no_puede_mover_ni_asignar_trabajos(): void
    {
        $trabajo = $this->trabajo($this->pedido(), responsable: $this->operario);

        $this->como($this->operario);

        Livewire::withoutLazyLoading()->test(Produccion::class)
            ->call('mover', $trabajo->uuid, 'bandeja')->assertForbidden();
        Livewire::withoutLazyLoading()->test(Produccion::class)
            ->call('asignar', $trabajo->uuid)->assertForbidden();
        Livewire::withoutLazyLoading()->test(Produccion::class)
            ->call('asignarTodos')->assertForbidden();
    }

    public function test_quien_programa_no_avanza_tareas_ajenas_ni_el_operario_las_de_otro(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $ajena = $this->trabajo($this->pedido(), $maquina, '2026-12-03', responsable: $this->gerente);

        $this->como($this->operario);
        Livewire::withoutLazyLoading()->test(Produccion::class)
            ->call('iniciar', $ajena->uuid)
            ->assertHasErrors(['movimiento']);

        $this->assertSame('pendiente', $ajena->refresh()->estado->value);
    }

    public function test_un_taller_no_llega_a_los_trabajos_de_otro(): void
    {
        $otro = $this->crearTaller()->refresh();
        $this->horario($otro);
        $maquinaAjena = $this->maquina('serigrafia', 'Pulpo ajeno', taller: $otro);
        $ajeno = $this->trabajo($this->pedido(atributos: ['taller' => $otro, 'cliente' => 'Cliente ajeno']), $maquinaAjena, '2026-12-03');

        $this->como($this->gerente);

        $pagina = Livewire::withoutLazyLoading()->test(Produccion::class)->assertDontSee('Cliente ajeno');

        $pagina->call('mover', $ajeno->uuid, 'bandeja')->assertHasErrors(['movimiento'])->assertSee('Ese trabajo ya no existe');

        $this->contexto()->usarPlataforma();
        $this->assertSame($maquinaAjena->getKey(), $ajeno->refresh()->maquina_id);
        $this->assertSame(1, Programacion::query()->count());
    }
}
