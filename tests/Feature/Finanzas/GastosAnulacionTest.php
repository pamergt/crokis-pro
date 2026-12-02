<?php

namespace Tests\Feature\Finanzas;

use App\Enums\CategoriaDeGasto;
use App\Livewire\Taller\FinanzasGastos;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Finanzas\Gasto;
use App\Services\Finanzas\RegistradorDeGastos;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Anular un gasto: pide el motivo, no lo borra, deja de sumar y queda en la bitácora.
 */
class GastosAnulacionTest extends TestCase
{
    use PruebaDeFinanzas;

    private Gasto $gasto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararFinanzas();
        $this->gasto = $this->gasto(['concepto' => 'Pantallas de serigrafía', 'monto' => 230_000, 'proveedor' => 'Distribuidora Gráfica']);
    }

    private function pagina(): Testable
    {
        $this->trabajarEn($this->taller, $this->gerente);

        return Livewire::withoutLazyLoading()->test(FinanzasGastos::class);
    }

    public function test_el_recuadro_pide_el_motivo_y_dice_de_que_gasto_se_trata(): void
    {
        $this->pagina()
            ->assertDontSee('¿Por qué anulás este gasto?')
            ->call('pedirAnulacion', $this->gasto->uuid)
            ->assertSet('anulando', $this->gasto->uuid)
            ->assertSee('Anular gasto')
            ->assertSee('«Pantallas de serigrafía» · Q 2,300.00')
            ->assertSee('¿Por qué anulás este gasto?')
            ->call('cancelarAnulacion')
            ->assertSet('anulando', null)
            ->assertDontSee('¿Por qué anulás este gasto?');

        $this->assertFalse($this->gasto->refresh()->estaAnulado());
    }

    public function test_anular_guarda_el_motivo_y_no_borra_el_gasto(): void
    {
        $this->pagina()
            ->call('pedirAnulacion', $this->gasto->uuid)
            ->set('motivo', 'Se registró dos veces por error')
            ->call('confirmarAnulacion')
            ->assertHasNoErrors()
            ->assertSet('anulando', null)
            ->assertSet('motivo', '')
            ->assertSee('Pantallas de serigrafía')
            ->assertSee('Anulado el 1 dic · Se registró dos veces por error');

        $gasto = $this->gasto->refresh();

        $this->assertTrue($gasto->estaAnulado());
        $this->assertSame('Se registró dos veces por error', $gasto->motivo_anulacion);
        $this->assertSame(1, Gasto::query()->count());
    }

    public function test_un_gasto_anulado_deja_de_sumar_y_de_contarse(): void
    {
        $this->gasto(['monto' => 50_000, 'concepto' => 'Hilos']);

        $pagina = $this->pagina();
        $this->assertSame(280_000, $pagina->viewData('resumen')->gastadoCentavos);

        $pagina->call('pedirAnulacion', $this->gasto->uuid)->set('motivo', 'Duplicado')->call('confirmarAnulacion');

        $this->assertSame(50_000, $pagina->viewData('resumen')->gastadoCentavos);
        $this->assertSame(1, $pagina->viewData('resumen')->conteo(null));
        $this->assertSame(1, $pagina->viewData('resumen')->conteo(CategoriaDeGasto::Insumos));
        $this->assertCount(2, $pagina->viewData('filas'));
    }

    public function test_el_motivo_es_obligatorio(): void
    {
        foreach (['', '  ', 'ab'] as $motivo) {
            $this->pagina()
                ->call('pedirAnulacion', $this->gasto->uuid)
                ->set('motivo', $motivo)
                ->call('confirmarAnulacion')
                ->assertHasErrors(['motivo'])
                ->assertSee('Contanos por qué anulás este gasto.')
                ->assertSet('anulando', $this->gasto->uuid);
        }

        $this->pagina()
            ->call('pedirAnulacion', $this->gasto->uuid)
            ->set('motivo', str_repeat('m', 256))
            ->call('confirmarAnulacion')
            ->assertHasErrors(['motivo'])
            ->assertSee('El motivo es muy largo (máximo 255 caracteres).');

        $this->assertFalse($this->gasto->refresh()->estaAnulado());
    }

    public function test_un_gasto_no_se_anula_dos_veces(): void
    {
        $this->trabajarEn($this->taller, $this->gerente);
        $registrador = app(RegistradorDeGastos::class);

        $registrador->anular($this->gerente, $this->gasto->uuid, 'Se registró dos veces');
        $primera = $this->gasto->refresh()->anulado_at;

        try {
            $registrador->anular($this->gerente, $this->gasto->uuid, 'Otro motivo');
            $this->fail('Debió rechazar la segunda anulación.');
        } catch (ValidationException $error) {
            $this->assertSame('Ese gasto ya estaba anulado.', $error->errors()['motivo'][0]);
        }

        $this->assertEquals($primera, $this->gasto->refresh()->anulado_at);
        $this->assertSame('Se registró dos veces', $this->gasto->motivo_anulacion);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', RegistradorDeGastos::EVENTO_ANULADO)->count());
    }

    public function test_un_gasto_que_no_existe_o_no_es_del_taller_no_se_anula(): void
    {
        $otro = $this->crearTaller()->refresh();
        $ajeno = $this->gasto(['taller' => $otro, 'concepto' => 'Gasto ajeno']);
        $this->trabajarEn($this->taller, $this->gerente);
        $registrador = app(RegistradorDeGastos::class);

        foreach ([$ajeno->uuid, '3f5ae0ee-9d0e-4cb5-9e56-6e7f7d2f1c11', 'no-es-un-uuid', (string) $this->gasto->getKey()] as $uuid) {
            try {
                $registrador->anular($this->gerente, $uuid, 'Un motivo válido');
                $this->fail('Debió rechazar el gasto '.$uuid);
            } catch (ValidationException $error) {
                $this->assertSame('Ese gasto ya no está disponible. Actualizá la pantalla.', $error->errors()['motivo'][0]);
            }
        }

        $this->contexto()->usarPlataforma();
        $this->assertNull(Gasto::query()->where('uuid', $ajeno->uuid)->value('anulado_at'));
        $this->assertNull($this->gasto->refresh()->anulado_at);
    }

    public function test_el_gasto_a_anular_no_se_puede_cambiar_desde_el_navegador(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->pagina()->set('anulando', $this->gasto->uuid);
    }

    public function test_un_valor_que_no_es_uuid_no_abre_el_recuadro(): void
    {
        $this->pagina()
            ->call('pedirAnulacion', (string) $this->gasto->getKey())
            ->assertSet('anulando', null)
            ->assertDontSee('¿Por qué anulás este gasto?');
    }

    public function test_el_recuadro_de_un_gasto_ya_anulado_no_se_muestra(): void
    {
        $anulado = $this->gasto(['anulado' => true, 'concepto' => 'Ya anulado']);

        $this->pagina()->call('pedirAnulacion', $anulado->uuid)->assertDontSee('¿Por qué anulás este gasto?');
    }

    public function test_deja_su_linea_en_la_bitacora(): void
    {
        $this->pagina()->call('pedirAnulacion', $this->gasto->uuid)->set('motivo', 'Se registró dos veces')->call('confirmarAnulacion');

        $registro = RegistroAuditoria::query()->where('evento', RegistradorDeGastos::EVENTO_ANULADO)->sole();

        $this->assertSame('taller', $registro->categoria);
        $this->assertSame($this->gerente->getKey(), $registro->usuario_id);
        $this->assertSame($this->gasto->getKey(), $registro->sujeto_id);
        $this->assertSame('Anuló un gasto de Q 2,300.00 en Insumos', $registro->descripcion);
        $this->assertSame('Se registró dos veces', $registro->detalle);
    }

    public function test_los_anulados_se_ven_tachados_y_sin_boton_de_anular(): void
    {
        $this->gasto(['anulado' => true, 'concepto' => 'Gasto anulado', 'monto' => 99_900]);

        $pagina = $this->pagina();

        $pagina->assertSee('Gasto anulado')
            ->assertSee('Anulado el 1 dic · Se registró dos veces por error')
            ->assertSeeHtml('line-through')
            ->assertSee('Anular el gasto Pantallas de serigrafía de Q 2,300.00', false)
            ->assertDontSee('Anular el gasto Gasto anulado');
    }

    public function test_ventas_y_el_operario_no_llegan_a_anular(): void
    {
        foreach ([$this->ventas, $this->operario] as $persona) {
            $this->trabajarEn($this->taller, $persona);

            // La pantalla entera les está vedada: ni se monta, así que no hay acción que llamar.
            Livewire::withoutLazyLoading()->test(FinanzasGastos::class)->assertForbidden();
        }

        $this->assertFalse($this->gasto->refresh()->estaAnulado());
    }
}
