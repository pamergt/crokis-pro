<?php

namespace Tests\Feature\Finanzas;

use App\Enums\EstadoPedido;
use App\Enums\MedioDePago;
use App\Enums\TipoDeCobro;
use App\Livewire\Taller\FinanzasPago;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Finanzas\Pago;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * El panel «Registrar pago»: lo que propone, lo que avisa, lo que guarda y
 * cómo se anula un abono.
 */
class FinanzasPanelTest extends TestCase
{
    use PruebaDeFinanzas;

    private Pedido $debe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararFinanzas();
        $this->debe = $this->pedido(['total' => 140_000, 'entrega' => '2026-12-09', 'cliente' => $this->cliente(null, 'Colegio Belén'), 'producto' => 'Camisas cuello redondo', 'cantidad' => 120]);
    }

    private function panel(?Usuario $persona = null, ?string $pedido = null): Testable
    {
        $this->trabajarEn($this->taller, $persona ?? $this->gerente);

        return Livewire::test(FinanzasPago::class, $pedido === null ? [] : ['pedidoInicial' => $pedido]);
    }

    // --- Lo que propone al abrir -----------------------------------------------------

    public function test_abre_con_el_primer_pedido_que_debe_y_el_saldo_como_monto(): void
    {
        $saldado = $this->pedido(['total' => 50_000, 'entrega' => '2026-12-20']);
        $this->pago($saldado, 50_000);

        $this->panel()
            ->assertSet('pedido', $this->debe->uuid)
            ->assertSet('tipo', 'saldo')
            ->assertSet('montoCentavos', 140_000)
            ->assertSet('fecha', '2026-12-01')
            ->assertSet('forma', 'transferencia')
            ->assertSet('referencia', '')
            ->assertSee('Registrar pago')
            ->assertSee('Colegio Belén · 120 camisas cuello redondo')
            ->assertSee('Monto del pedido')->assertSee('Q 1,400.00')
            ->assertSee('Ya abonado')->assertSee('Q 0.00')
            ->assertSee('Saldo pendiente')
            ->assertSeeInOrder(['Anticipo 50%', 'Q 700.00', 'Saldo pendiente', 'Q 1,400.00', 'Abono parcial', 'Vos ponés el monto'])
            ->assertSee('Este pedido todavía no tiene ningún abono.')
            ->assertSee('Guardar pago')->assertSee('Cancelar');
    }

    public function test_abre_con_el_pedido_de_la_fila_en_que_se_hizo_clic(): void
    {
        $otro = $this->pedido(['total' => 80_000, 'entrega' => '2026-12-12']);
        $this->pago($otro, 30_000);

        $this->panel(null, $otro->uuid)
            ->assertSet('pedido', $otro->uuid)
            ->assertSet('montoCentavos', 50_000)
            ->assertSee('Q 300.00');
    }

    public function test_un_pedido_inventado_al_abrir_cae_en_el_primero_que_debe(): void
    {
        $this->panel(null, '3f5ae0ee-9d0e-4cb5-9e56-6e7f7d2f1c11')->assertSet('pedido', $this->debe->uuid);
    }

    public function test_elegir_el_tipo_de_cobro_propone_su_monto(): void
    {
        $impar = $this->pedido(['total' => 12_345, 'entrega' => '2026-12-30']);
        $this->pago($impar, 1_000);

        $this->panel(null, $impar->uuid)
            ->set('tipo', 'anticipo')->assertSet('montoCentavos', 6_173)
            ->set('tipo', 'parcial')->assertSet('montoCentavos', 0)
            ->set('tipo', 'saldo')->assertSet('montoCentavos', 11_345);
    }

    public function test_cambiar_de_pedido_vuelve_al_saldo_con_su_monto(): void
    {
        $otro = $this->pedido(['total' => 80_000, 'entrega' => '2026-12-12']);

        $this->panel()
            ->set('tipo', 'anticipo')
            ->set('referencia', 'abc')
            ->set('pedido', $otro->uuid)
            ->assertSet('tipo', 'saldo')
            ->assertSet('montoCentavos', 80_000)
            ->assertSet('referencia', 'abc')
            ->assertSee('Q 800.00');
    }

    public function test_el_selector_ofrece_solo_pedidos_cobrables_del_taller(): void
    {
        $this->pedido(['estado' => EstadoPedido::Borrador]);
        $otro = $this->crearTaller()->refresh();
        $this->pedido(['taller' => $otro]);

        $prueba = $this->panel();

        $this->assertSame([['uuid' => $this->debe->uuid, 'numero' => 'PD-1001']], $prueba->viewData('opciones'));
    }

    public function test_sin_pedidos_el_panel_lo_dice_y_solo_deja_cerrar(): void
    {
        $this->debe->delete();

        $this->panel($this->dueno)
            ->assertSet('pedido', '')
            ->assertSee('Todavía no hay pedidos para cobrar')
            ->assertSee('Crear un pedido')
            ->assertDontSee('Guardar pago')
            ->assertSee('Cerrar');
    }

    // --- El saldo que quedaría ---------------------------------------------------------

    public function test_muestra_como_quedaria_el_saldo_y_avisa_si_se_cobra_de_mas(): void
    {
        $this->panel()
            ->set('montoCentavos', 0)
            ->assertSee('Saldo después de este pago')
            ->assertSee('Poné el monto que recibiste para ver cómo queda el saldo.')
            ->set('montoCentavos', 100_000)
            ->assertSee('Queda Q 400.00 por cobrar contra entrega.')
            ->set('montoCentavos', 140_000)
            ->assertSee('Con este pago el pedido queda saldado.')
            ->set('montoCentavos', 150_000)
            ->assertSee('Estás cobrando Q 100.00 más que el saldo. Revisá el monto o dejalo como pago adelantado del cliente.')
            ->assertViewHas('vistaPrevia', fn ($previa) => $previa->excede && $previa->saldoFinalCentavos === 0);
    }

    public function test_la_referencia_pide_lo_que_corresponde_a_la_forma_de_pago(): void
    {
        $this->panel()
            ->assertSeeHtml('placeholder="N° de boleta, cheque o transferencia"')
            ->set('forma', 'efectivo')
            ->assertSeeHtml('placeholder="Quién recibió el efectivo"')
            ->set('forma', 'cheque')
            ->assertSeeHtml('placeholder="N° de boleta, cheque o transferencia"');
    }

    public function test_el_boton_de_guardar_se_apaga_mientras_no_hay_monto(): void
    {
        $this->panel()
            ->set('montoCentavos', 0)->assertSeeHtml('bg-primario-borde')
            ->set('montoCentavos', 5_000)->assertDontSeeHtml('bg-primario-borde');
    }

    // --- Guardar -------------------------------------------------------------------------

    public function test_guarda_el_pago_deja_bitacora_y_avisa_a_la_pantalla(): void
    {
        $this->panel()
            ->set('tipo', 'anticipo')
            ->set('fecha', '2026-11-30')
            ->set('forma', 'cheque')
            ->set('referencia', '0091')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertDispatched('cobros-actualizados')
            ->assertDispatched('cerrar-cobro');

        $pago = Pago::query()->sole();
        $this->assertSame($this->debe->getKey(), $pago->pedido_id);
        $this->assertSame(TipoDeCobro::Anticipo, $pago->tipo);
        $this->assertSame(70_000, $pago->monto_centavos);
        $this->assertSame('2026-11-30', $pago->fecha->toDateString());
        $this->assertSame(MedioDePago::Cheque, $pago->forma);
        $this->assertSame('0091', $pago->referencia);
        $this->assertSame('Anticipo 50%', $pago->concepto);
        $this->assertSame($this->gerente->getKey(), $pago->registrado_por_id);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'finanzas.pago_registrado')->count());
    }

    public function test_cobrar_de_mas_solo_avisa_y_se_guarda(): void
    {
        $this->panel()->set('montoCentavos', 150_000)->call('guardar')->assertHasNoErrors()->assertDispatched('cerrar-cobro');

        $this->assertSame(150_000, Pago::query()->sole()->monto_centavos);
    }

    public function test_el_segundo_abono_que_salda_se_llama_saldo_contra_entrega(): void
    {
        $this->pago($this->debe, 70_000);

        $this->panel()->assertSet('montoCentavos', 70_000)->call('guardar');

        $this->assertSame('Saldo contra entrega', Pago::query()->orderByDesc('id')->first()->concepto);
    }

    public function test_valida_el_monto_la_fecha_la_forma_la_referencia_y_el_tipo(): void
    {
        $this->panel()
            ->set('montoCentavos', 0)->call('guardar')->assertHasErrors(['montoCentavos'])->assertSee('Poné el monto que recibiste.')
            ->set('montoCentavos', 5_000)
            ->set('fecha', '2026-12-02')->call('guardar')->assertHasErrors(['fecha'])->assertSee('La fecha del pago no puede ser futura.')
            ->set('fecha', '')->call('guardar')->assertHasErrors(['fecha'])
            ->set('fecha', 'ayer')->call('guardar')->assertHasErrors(['fecha'])
            ->set('fecha', '1990-01-01')->call('guardar')->assertHasErrors(['fecha'])
            ->set('fecha', '2026-12-01')
            ->set('forma', 'bitcoin')->call('guardar')->assertHasErrors(['forma'])
            ->set('forma', 'efectivo')
            ->set('tipo', 'regalo')->call('guardar')->assertHasErrors(['tipo'])
            ->set('tipo', 'parcial')
            ->set('referencia', str_repeat('x', 121))->call('guardar')->assertHasErrors(['referencia'])
            ->assertSee('La referencia es muy larga');

        $this->assertSame(0, Pago::query()->count());
    }

    public function test_un_pedido_que_ya_no_esta_disponible_no_se_cobra(): void
    {
        $borrador = $this->pedido(['estado' => EstadoPedido::Borrador]);
        $ajeno = $this->pedido(['taller' => $this->crearTaller()->refresh()]);

        $prueba = $this->panel();

        foreach ([$borrador->uuid, $ajeno->uuid, 'no-es-un-uuid'] as $uuid) {
            $prueba->set('pedido', $uuid)->set('montoCentavos', 5_000)
                ->assertSee('Ese pedido ya no está disponible. Elegí otro de la lista.')
                ->call('guardar')
                ->assertHasErrors(['pedido'])
                ->assertNotDispatched('cerrar-cobro');
        }

        $this->assertSame(0, Pago::query()->withoutGlobalScopes()->count());
    }

    public function test_cancelar_cierra_el_panel_sin_guardar(): void
    {
        $this->panel()->call('cerrar')->assertDispatched('cerrar-cobro');

        $this->assertSame(0, Pago::query()->count());
    }

    // --- Los abonos y su anulación ----------------------------------------------------------

    public function test_lista_los_abonos_del_pedido_con_su_fecha_forma_y_referencia(): void
    {
        $this->pago($this->debe, 70_000, ['fecha' => '2026-11-28', 'concepto' => 'Anticipo 50%', 'referencia' => '88412']);

        $this->panel()
            ->assertSee('Abonos ya registrados')
            ->assertSeeInOrder(['Anticipo 50%', '28 nov · Transferencia · Ref. 88412', 'Q 700.00', 'Anular'])
            ->assertDontSee('Este pedido todavía no tiene ningún abono.');
    }

    public function test_anular_pide_el_motivo_y_el_pago_queda_como_anulado(): void
    {
        $pago = $this->pago($this->debe, 70_000, ['concepto' => 'Anticipo 50%']);

        $this->panel()
            ->assertSee('Ya abonado')->assertSee('Q 700.00')
            ->call('pedirAnulacion', $pago->uuid)
            ->assertSet('anulando', $pago->uuid)
            ->assertSee('¿Por qué anulás este pago?')
            ->call('confirmarAnulacion')
            ->assertHasErrors(['motivo'])
            ->assertSee('Contanos por qué anulás este pago.')
            ->set('motivo', 'Se registró dos veces por error.')
            ->call('confirmarAnulacion')
            ->assertHasNoErrors()
            ->assertSet('anulando', null)
            ->assertSet('motivo', '')
            ->assertDispatched('cobros-actualizados')
            ->assertSee('Anulado el 1 dic · Se registró dos veces por error.')
            ->assertDontSee('¿Por qué anulás este pago?');

        $pago->refresh();
        $this->assertTrue($pago->estaAnulado());
        $this->assertSame($this->gerente->getKey(), RegistroAuditoria::query()->where('evento', 'finanzas.pago_anulado')->sole()->usuario_id);
    }

    public function test_se_puede_cancelar_la_anulacion(): void
    {
        $pago = $this->pago($this->debe, 70_000);

        $this->panel()->call('pedirAnulacion', $pago->uuid)->call('cancelarAnulacion')->assertSet('anulando', null)->assertDontSee('¿Por qué anulás este pago?');

        $this->assertFalse($pago->fresh()->estaAnulado());
    }

    public function test_un_pago_ya_anulado_no_ofrece_anular(): void
    {
        $this->pago($this->debe, 70_000, ['anulado' => true]);

        $this->panel()->assertSee('Se registró dos veces por error.')->assertDontSee('Anular el pago', false);
    }

    public function test_la_anulacion_no_se_puede_apuntar_al_pago_de_otro_taller(): void
    {
        $ajeno = $this->pago($this->pedido(['taller' => $this->crearTaller()->refresh()]), 10_000);

        $this->panel()
            ->call('pedirAnulacion', $ajeno->uuid)
            ->set('motivo', 'Quiero anularlo')
            ->call('confirmarAnulacion')
            ->assertHasErrors(['motivo' => 'Ese pago ya no está disponible. Actualizá la pantalla.'])
            ->assertNotDispatched('cobros-actualizados');

        $this->contexto()->usarPlataforma();
        $this->assertFalse($ajeno->fresh()->estaAnulado());
    }

    public function test_el_pago_a_anular_no_se_puede_cambiar_desde_el_navegador(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->panel()->set('anulando', '3f5ae0ee-9d0e-4cb5-9e56-6e7f7d2f1c11');
    }

    public function test_cambiar_de_pedido_cierra_la_anulacion_en_curso(): void
    {
        $pago = $this->pago($this->debe, 70_000);
        $otro = $this->pedido(['total' => 80_000, 'entrega' => '2026-12-12']);

        $this->panel()
            ->call('pedirAnulacion', $pago->uuid)
            ->set('motivo', 'a medias')
            ->set('pedido', $otro->uuid)
            ->assertSet('anulando', null)
            ->assertSet('motivo', '');
    }

    // --- Permisos ------------------------------------------------------------------------------

    public function test_ventas_y_operario_no_abren_el_panel_ni_guardan(): void
    {
        foreach ([$this->ventas, $this->operario] as $persona) {
            $this->trabajarEn($this->taller, $persona);
            Livewire::test(FinanzasPago::class)->assertForbidden();
        }

        $this->assertSame(0, Pago::query()->count());
    }

    public function test_si_le_quitan_el_permiso_a_mitad_de_camino_cada_accion_lo_vuelve_a_comprobar(): void
    {
        $pago = $this->pago($this->debe, 70_000);
        $paraGuardar = $this->panel();
        $paraAnular = $this->panel();

        $this->trabajarEn($this->taller, $this->ventas);

        $paraGuardar->call('guardar')->assertForbidden();
        $paraAnular->call('pedirAnulacion', $pago->uuid)->assertForbidden();
        $this->assertSame(1, Pago::query()->count());
        $this->assertFalse($pago->fresh()->estaAnulado());
    }
}
