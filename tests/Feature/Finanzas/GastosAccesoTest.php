<?php

namespace Tests\Feature\Finanzas;

use App\Livewire\Taller\Finanzas;
use App\Livewire\Taller\FinanzasGastoNuevo;
use App\Livewire\Taller\FinanzasGastos;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Quién entra a la vista «Gastos» de Finanzas y quién puede registrar y anular.
 * Los gastos son del taller entero: Ventas (que solo ve sus cobros) y Operario no entran.
 */
class GastosAccesoTest extends TestCase
{
    use PruebaDeFinanzas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararFinanzas();
    }

    public function test_un_visitante_va_al_ingreso(): void
    {
        $this->get('/finanzas/gastos')->assertRedirect('/ingresar');
    }

    public function test_el_dueno_y_el_gerente_entran(): void
    {
        foreach ([$this->dueno, $this->gerente] as $persona) {
            $this->entrarComo($persona, $this->taller)->get('/finanzas/gastos')->assertOk()->assertSee('Finanzas');
        }
    }

    public function test_ventas_y_el_operario_reciben_403(): void
    {
        foreach ([$this->ventas, $this->operario] as $persona) {
            $this->entrarComo($persona, $this->taller)->get('/finanzas/gastos')->assertForbidden();
        }
    }

    public function test_el_componente_vuelve_a_comprobar_el_permiso_en_cada_peticion(): void
    {
        foreach ([$this->ventas, $this->operario] as $persona) {
            $this->trabajarEn($this->taller, $persona);

            Livewire::withoutLazyLoading()->test(FinanzasGastos::class)->assertForbidden();
        }
    }

    public function test_el_control_de_vistas_solo_aparece_para_quien_ve_los_gastos(): void
    {
        $this->entrarComo($this->dueno, $this->taller)->get('/finanzas')->assertOk()->assertSee(route('taller.finanzas.gastos'), false);
        $this->entrarComo($this->gerente, $this->taller)->get('/finanzas/gastos')->assertOk()->assertSee(route('taller.finanzas'), false);

        // Ventas sigue viendo sus cobros, sin enlace a los gastos.
        $this->entrarComo($this->ventas, $this->taller)->get('/finanzas')->assertOk()->assertDontSee(route('taller.finanzas.gastos'), false);
    }

    public function test_la_pantalla_de_cobros_muestra_el_control_a_quien_ve_gastos(): void
    {
        $this->trabajarEn($this->taller, $this->dueno);
        Livewire::withoutLazyLoading()->test(Finanzas::class)->assertSee('Vista de Finanzas', false)->assertSee('Gastos');

        $this->trabajarEn($this->taller, $this->ventas);
        Livewire::withoutLazyLoading()->test(Finanzas::class)->assertDontSee('Vista de Finanzas', false);
    }

    public function test_solo_quien_gestiona_finanzas_abre_el_panel_de_gastos(): void
    {
        foreach ([$this->ventas, $this->operario] as $persona) {
            $this->trabajarEn($this->taller, $persona);

            Livewire::test(FinanzasGastoNuevo::class)->assertForbidden();
        }

        foreach ([$this->dueno, $this->gerente] as $persona) {
            $this->trabajarEn($this->taller, $persona);

            Livewire::withoutLazyLoading()->test(FinanzasGastos::class)->call('abrirGasto')->assertSet('registrando', true);
        }
    }
}
