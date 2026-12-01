<?php

namespace Tests\Feature\Finanzas;

use App\Livewire\Taller\Finanzas;
use App\Livewire\Taller\FinanzasPago;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Quién entra a Finanzas y quién puede registrar pagos.
 */
class FinanzasAccesoTest extends TestCase
{
    use PruebaDeFinanzas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararFinanzas();
    }

    public function test_un_visitante_va_al_ingreso(): void
    {
        $this->get('/finanzas')->assertRedirect('/ingresar');
    }

    public function test_el_dueno_y_el_gerente_entran(): void
    {
        foreach ([$this->dueno, $this->gerente] as $persona) {
            $this->entrarComo($persona, $this->taller)->get('/finanzas')->assertOk()->assertSee('Finanzas');
        }
    }

    public function test_ventas_entra_porque_ve_los_cobros_de_sus_pedidos(): void
    {
        $this->entrarComo($this->ventas, $this->taller)->get('/finanzas')->assertOk();
    }

    public function test_el_operario_no_entra(): void
    {
        $this->entrarComo($this->operario, $this->taller)->get('/finanzas')->assertForbidden();
    }

    public function test_el_menu_muestra_finanzas_a_quien_puede_entrar_y_la_oculta_al_operario(): void
    {
        $this->entrarComo($this->ventas, $this->taller)->get('/')->assertOk()->assertSee(route('taller.finanzas'), false);
        $this->entrarComo($this->operario, $this->taller)->get('/')->assertOk()->assertDontSee(route('taller.finanzas'), false);
    }

    public function test_el_componente_vuelve_a_comprobar_el_permiso_en_cada_peticion(): void
    {
        $this->trabajarEn($this->taller, $this->operario);

        Livewire::withoutLazyLoading()->test(Finanzas::class)->assertForbidden();
    }

    public function test_solo_quien_gestiona_finanzas_abre_el_panel_de_pagos(): void
    {
        $this->trabajarEn($this->taller, $this->ventas);
        Livewire::withoutLazyLoading()->test(Finanzas::class)->call('abrirCobro')->assertForbidden();
        Livewire::test(FinanzasPago::class)->assertForbidden();

        $this->trabajarEn($this->taller, $this->gerente);
        Livewire::withoutLazyLoading()->test(Finanzas::class)->call('abrirCobro')->assertSet('cobrando', true);
    }
}
