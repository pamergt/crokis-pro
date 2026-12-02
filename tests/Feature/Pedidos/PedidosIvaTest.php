<?php

namespace Tests\Feature\Pedidos;

use App\Enums\EstadoPedido;
use App\Livewire\Taller\Pedidos\Crear;
use App\Livewire\Taller\Pedidos\Detalle;
use App\Models\Finanzas\Pago;
use App\Models\Plataforma\Taller;
use App\Models\Ventas\Pedido;
use App\Services\Clientes\CarteraDeClientes;
use App\Services\Finanzas\SaldoDePedidos;
use App\Services\Pedidos\RegistradorDePedidos;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Throwable;

/**
 * Las preferencias de impuestos del taller con efecto real: el IVA («incluido»,
 * «por separado» o «sin IVA») y el redondeo al quetzal se aplican al total del
 * pedido al registrarlo, se congelan en él y la pantalla muestra lo mismo que
 * se registra. Servicio de Playera 1 color: Q 38.00 de 1 a 99 piezas y Q 32.00
 * desde 100, así que 120 piezas son Q 3,840.00.
 */
class PedidosIvaTest extends TestCase
{
    use PruebaDePedidos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedidos();
    }

    // --- Registro: los tres modos y el redondeo -------------------------------------------

    public function test_por_defecto_el_total_no_suma_iva_ni_redondea(): void
    {
        $pedido = $this->registrar(120);

        $this->assertSame([384_000, 0, '0.00', 0], [$pedido->total_centavos, $pedido->iva_centavos, $pedido->iva_porcentaje, $pedido->redondeo_centavos]);
    }

    /**
     * @return array<string, array{string, int, int, string}>
     */
    public static function modosDeIva(): array
    {
        return [
            'incluido: los precios ya traen el IVA' => ['incluido', 384_000, 0, '0.00'],
            'sin IVA: igual que incluido' => ['sin_iva', 384_000, 0, '0.00'],
            'separado: el IVA se suma al subtotal' => ['separado', 430_080, 46_080, '12.00'],
        ];
    }

    #[DataProvider('modosDeIva')]
    public function test_el_total_del_pedido_segun_el_modo_de_iva(string $modo, int $total, int $iva, string $porcentaje): void
    {
        $this->preferir(['iva_modo' => $modo]);

        $pedido = $this->registrar(120);

        $this->assertSame([$total, $iva, $porcentaje, 0], [$pedido->total_centavos, $pedido->iva_centavos, $pedido->iva_porcentaje, $pedido->redondeo_centavos]);
        // El renglón guarda el precio sin IVA en todos los modos: el IVA es del pedido, no del renglón.
        $this->assertSame(3200, $pedido->items()->sole()->precio_unitario_centavos);
    }

    public function test_el_iva_usa_el_porcentaje_del_taller(): void
    {
        $this->preferir(['iva_modo' => 'separado', 'iva_porcentaje' => '10.50']);

        $pedido = $this->registrar(120);

        // Q 3,840.00 × 10.5 % = Q 403.20.
        $this->assertSame([40_320, '10.50', 424_320], [$pedido->iva_centavos, $pedido->iva_porcentaje, $pedido->total_centavos]);
    }

    public function test_redondea_el_total_al_quetzal_mas_cercano_si_el_taller_lo_pide(): void
    {
        $this->preferir(['redondear_totales' => true]);

        // 3 × Q 33.33 = Q 99.99 sube a Q 100.00; 3 × Q 33.10 = Q 99.30 baja a Q 99.00; Q 99.00 ya es exacto.
        $sube = $this->registrar(3, especial: 3333);
        $baja = $this->registrar(3, especial: 3310);
        $exacto = $this->registrar(3, especial: 3300);

        $this->assertSame([10_000, 1], [$sube->total_centavos, $sube->redondeo_centavos]);
        $this->assertSame([9_900, -30], [$baja->total_centavos, $baja->redondeo_centavos]);
        $this->assertSame([9_900, 0], [$exacto->total_centavos, $exacto->redondeo_centavos]);
        $this->assertSame([0, '0.00'], [$sube->iva_centavos, $sube->iva_porcentaje], 'el redondeo no inventa IVA');
    }

    public function test_con_iva_por_separado_el_redondeo_se_hace_sobre_el_total_con_iva(): void
    {
        $this->preferir(['iva_modo' => 'separado', 'redondear_totales' => true]);

        // Q 334.50 + 12 % (Q 40.14) = Q 374.64 → Q 375.00
        $pedido = $this->registrar(10, especial: 3345);

        $this->assertSame([4_014, 36, 37_500], [$pedido->iva_centavos, $pedido->redondeo_centavos, $pedido->total_centavos]);
        $this->assertSame(33_450 + $pedido->iva_centavos + $pedido->redondeo_centavos, $pedido->total_centavos);
    }

    public function test_el_iva_se_calcula_una_sola_vez_sobre_el_subtotal_de_todos_los_renglones(): void
    {
        $this->preferir(['iva_modo' => 'separado']);

        // Dos renglones de 4 centavos: cada 12 % da 0.48 (cero por renglón) y juntos 0.96 (un centavo).
        $renglon = ['servicio' => $this->servicio, 'cantidad' => 4, 'descripcion' => 'Muestra', 'precio_especial_centavos' => 1];
        $this->como($this->ventas);
        $pedido = app(RegistradorDePedidos::class)->registrar($this->ventas, $this->cliente, [$renglon, $renglon], CarbonImmutable::now()->addDays(5))->refresh();

        $this->assertSame([1, 9], [$pedido->iva_centavos, $pedido->total_centavos]);
    }

    public function test_un_pedido_que_ya_existia_queda_sin_iva_ni_redondeo(): void
    {
        // Como los que había cuando se agregaron las columnas: el helper no las llena.
        $anterior = $this->pedido(['cantidad' => 10, 'precio' => 3800]);

        $this->assertSame([38_000, 0, '0.00', 0], [$anterior->total_centavos, $anterior->iva_centavos, $anterior->iva_porcentaje, $anterior->redondeo_centavos]);
    }

    // --- Congelado ------------------------------------------------------------------------

    public function test_cambiar_la_preferencia_despues_no_altera_los_pedidos_ya_hechos(): void
    {
        $this->preferir(['iva_modo' => 'separado']);
        $conIva = $this->registrar(120);

        // El taller cambia de idea: ahora los precios ya traen el IVA, redondea y hasta cambia el porcentaje.
        $this->preferir(['iva_modo' => 'incluido', 'redondear_totales' => true, 'iva_porcentaje' => '16.00']);
        $sinIva = $this->registrar(120, especial: 3333);

        $conIva = $conIva->fresh();
        $this->assertSame([430_080, 46_080, '12.00', 0], [$conIva->total_centavos, $conIva->iva_centavos, $conIva->iva_porcentaje, $conIva->redondeo_centavos]);
        // 120 × Q 33.33 = Q 3,999.60 → Q 4,000.00, sin IVA.
        $this->assertSame([0, '0.00', 400_000, 40], [$sinIva->iva_centavos, $sinIva->iva_porcentaje, $sinIva->total_centavos, $sinIva->redondeo_centavos]);

        // Y a la inversa: volver a «separado» con otro porcentaje solo cuenta para los pedidos nuevos.
        $this->preferir(['iva_modo' => 'separado', 'redondear_totales' => false]);
        $nuevo = $this->registrar(10);

        $this->assertSame([6_080, '16.00', 44_080], [$nuevo->iva_centavos, $nuevo->iva_porcentaje, $nuevo->total_centavos]);
        $this->assertSame(430_080, $conIva->fresh()->total_centavos);
        $this->assertSame(400_000, $sinIva->fresh()->total_centavos);
    }

    public function test_el_registro_lee_las_preferencias_vigentes_de_la_base_y_no_las_de_la_pagina_abierta(): void
    {
        $this->como($this->ventas);
        $pagina = $this->completar(Livewire::test(Crear::class))->call('alternarTalla', 1)->set('tallas.1', '120');
        $this->assertFalse($pagina->instance()->separaIva, 'la página se abrió con el IVA incluido');

        // Otra persona del taller cambia las preferencias mientras esta página sigue abierta.
        Taller::query()->whereKey($this->taller->getKey())->update(['iva_modo' => 'separado']);

        $pagina->call('crear')->assertHasNoErrors();

        $pedido = Pedido::query()->sole();
        $this->assertSame([46_080, 430_080], [$pedido->iva_centavos, $pedido->total_centavos]);
    }

    // --- Borrador → confirmar --------------------------------------------------------------

    public function test_un_borrador_guarda_su_iva_y_al_confirmarlo_no_cambia_aunque_el_taller_haya_cambiado_de_preferencia(): void
    {
        $this->preferir(['iva_modo' => 'separado']);
        $borrador = $this->registrar(120, borrador: true);
        $this->assertSame([EstadoPedido::Borrador, 46_080, 430_080], [$borrador->estado, $borrador->iva_centavos, $borrador->total_centavos]);

        $this->preferir(['iva_modo' => 'incluido', 'redondear_totales' => true]);
        $this->como($this->ventas);
        Livewire::test(Detalle::class, ['pedido' => $borrador->uuid])->call('registrar')->assertHasNoErrors();

        $confirmado = $borrador->fresh();
        $this->assertSame(EstadoPedido::Recibido, $confirmado->estado);
        $this->assertSame([430_080, 46_080, '12.00', 0], [$confirmado->total_centavos, $confirmado->iva_centavos, $confirmado->iva_porcentaje, $confirmado->redondeo_centavos]);
    }

    public function test_un_borrador_sin_iva_tampoco_lo_gana_si_el_taller_lo_activa_antes_de_confirmar(): void
    {
        $borrador = $this->registrar(120, borrador: true);

        $this->preferir(['iva_modo' => 'separado']);
        $this->como($this->ventas);
        Livewire::test(Detalle::class, ['pedido' => $borrador->uuid])->call('registrar')->assertHasNoErrors();

        $this->assertSame([384_000, 0], [$borrador->fresh()->total_centavos, $borrador->fresh()->iva_centavos]);
    }

    // --- La base no deja guardar valores imposibles ---------------------------------------

    /**
     * @return array<string, array{string, int|string}>
     */
    public static function valoresImposibles(): array
    {
        return [
            'IVA negativo' => ['iva_centavos', -1],
            'porcentaje de más de 100' => ['iva_porcentaje', '100.01'],
            'porcentaje negativo' => ['iva_porcentaje', '-1'],
            'redondeo de más de medio quetzal' => ['redondeo_centavos', 51],
            'redondeo de menos de medio quetzal' => ['redondeo_centavos', -51],
        ];
    }

    #[DataProvider('valoresImposibles')]
    public function test_la_base_rechaza_un_iva_o_un_redondeo_imposible(string $columna, int|string $valor): void
    {
        $pedido = $this->pedido();

        $this->expectException(QueryException::class);

        $pedido->forceFill([$columna => $valor])->save();
    }

    // --- Crear pedido: lo que se ve es lo que se registra ---------------------------------

    public function test_en_modo_separado_crear_muestra_subtotal_iva_y_total_con_iva_y_registra_ese_total(): void
    {
        $this->preferir(['iva_modo' => 'separado']);
        $this->como($this->ventas);

        $prueba = $this->completar(Livewire::test(Crear::class))
            ->assertSee('Subtotal')
            ->assertSee('Q 3,840.00')
            ->assertSee('IVA (12 %)')
            ->assertSee('Q 460.80')
            ->assertSee('Total con IVA')
            ->assertSee('Q 4,300.80')
            ->assertDontSee('Redondeo al quetzal')
            ->assertDontSee('Total estimado');

        $this->assertSame([384_000, 430_080], [$prueba->instance()->subtotal, $prueba->instance()->total]);

        $prueba->call('alternarTalla', 1)->set('tallas.1', '120')->call('crear')->assertHasNoErrors();

        $pedido = Pedido::query()->sole();
        $this->assertSame([430_080, 46_080], [$pedido->total_centavos, $pedido->iva_centavos]);
    }

    public function test_en_modo_separado_sin_cantidad_el_desglose_ya_esta_con_rayas(): void
    {
        $this->preferir(['iva_modo' => 'separado']);
        $this->como($this->ventas);

        Livewire::test(Crear::class)
            ->assertSee('Subtotal')
            ->assertSee('IVA (12 %)')
            ->assertSee('Total con IVA')
            ->assertSee('Q —');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function modosSinDesglose(): array
    {
        return ['incluido (el de siempre)' => ['incluido'], 'sin IVA' => ['sin_iva']];
    }

    #[DataProvider('modosSinDesglose')]
    public function test_con_iva_incluido_o_sin_iva_crear_queda_exactamente_como_antes(string $modo): void
    {
        $this->preferir(['iva_modo' => $modo]);
        $this->como($this->ventas);

        $prueba = $this->completar(Livewire::test(Crear::class))
            ->assertSee('Total estimado')
            ->assertSee('Q 3,840.00')
            ->assertDontSee('Subtotal')
            ->assertDontSee('IVA')
            ->assertDontSee('Redondeo al quetzal')
            // La misma fila de siempre, sin el contenedor del desglose.
            ->assertSeeHtml('<span class="text-[13px] text-gris">Total estimado</span>');

        $this->assertSame([384_000, 384_000], [$prueba->instance()->subtotal, $prueba->instance()->total]);
    }

    public function test_con_redondeo_crear_muestra_la_fila_que_explica_el_total(): void
    {
        $this->preferir(['redondear_totales' => true]);
        $this->como($this->ventas);

        // 3 × Q 33.33 = Q 99.99 → Q 100.00
        $prueba = $this->completar(Livewire::test(Crear::class))->set('cantidad', '3')
            ->call('alternarAjuste')->set('precioEspecialCentavos', 3333)
            ->assertSee('Subtotal')
            ->assertSee('Q 99.99')
            ->assertSee('Redondeo al quetzal')
            ->assertSee('+Q 0.01')
            ->assertSee('Total estimado')
            ->assertSee('Q 100.00')
            ->assertDontSee('IVA');

        $this->assertSame(10_000, $prueba->instance()->total);

        // Hacia abajo, con signo menos.
        $prueba->set('precioEspecialCentavos', 3310)->assertSee('−Q 0.30')->assertSee('Q 99.00');
    }

    /**
     * @return array<string, array{string, bool, int, int|null}>
     */
    public static function combinaciones(): array
    {
        return [
            'incluido' => ['incluido', false, 7, null],
            'incluido con redondeo' => ['incluido', true, 7, 3333],
            'sin IVA con redondeo' => ['sin_iva', true, 13, 2777],
            'separado' => ['separado', false, 120, null],
            'separado con redondeo' => ['separado', true, 7, 3333],
            'separado con redondeo y precio especial' => ['separado', true, 150, 2599],
        ];
    }

    #[DataProvider('combinaciones')]
    public function test_el_total_de_la_pantalla_es_el_que_registra_el_servidor(string $modo, bool $redondear, int $cantidad, ?int $especial): void
    {
        $this->preferir(['iva_modo' => $modo, 'redondear_totales' => $redondear]);
        $this->como($this->ventas);

        $prueba = $this->completar(Livewire::test(Crear::class))->set('cantidad', (string) $cantidad);

        if ($especial !== null) {
            $prueba->call('alternarAjuste')->set('precioEspecialCentavos', $especial);
        }

        $enPantalla = $prueba->instance()->total;
        $desglose = $prueba->instance()->desglose;

        $prueba->call('alternarTalla', 1)->set('tallas.1', (string) $cantidad)->call('crear')->assertHasNoErrors();

        $pedido = Pedido::query()->sole();
        $this->assertSame($enPantalla, $pedido->total_centavos);
        $this->assertSame([$desglose->ivaCentavos, $desglose->redondeoCentavos], [$pedido->iva_centavos, $pedido->redondeo_centavos]);
        $this->assertSame($desglose->subtotalCentavos + $pedido->iva_centavos + $pedido->redondeo_centavos, $pedido->total_centavos);
    }

    public function test_el_navegador_no_puede_fijar_el_iva_ni_el_total(): void
    {
        $this->preferir(['iva_modo' => 'separado']);
        $this->como($this->ventas);
        $prueba = $this->completar(Livewire::test(Crear::class));

        foreach (['ivaCentavos', 'iva', 'ivaModo', 'redondeoCentavos', 'total', 'subtotal', 'desglose'] as $propiedad) {
            $rechazado = false;

            try {
                $prueba->set($propiedad, 0);
            } catch (Throwable) {
                $rechazado = true;
            }

            $this->assertTrue($rechazado, "«{$propiedad}» no debería poder cambiarse desde el navegador.");
        }

        $prueba->call('alternarTalla', 1)->set('tallas.1', '120')->call('crear')->assertHasNoErrors();

        $this->assertSame([46_080, 430_080], [Pedido::query()->sole()->iva_centavos, Pedido::query()->sole()->total_centavos]);
    }

    public function test_un_precio_ajustado_a_mano_paga_su_iva_calculado_por_el_servidor(): void
    {
        $this->preferir(['iva_modo' => 'separado']);
        $this->como($this->ventas);

        $prueba = $this->completar(Livewire::test(Crear::class))
            ->call('alternarAjuste')->set('precioEspecialCentavos', 2500)
            ->call('alternarTalla', 1)->set('tallas.1', '120')->call('crear')->assertHasNoErrors();

        // 120 × Q 25.00 = Q 3,000.00 + 12 % = Q 3,360.00.
        $pedido = Pedido::query()->sole();
        $this->assertSame([36_000, 336_000], [$pedido->iva_centavos, $pedido->total_centavos]);
        $prueba->assertRedirect(route('taller.pedidos.detalle', $pedido));
    }

    // --- Detalle del pedido ----------------------------------------------------------------

    public function test_el_detalle_muestra_el_iva_solo_si_el_pedido_lo_tiene_y_mide_el_margen_sin_iva(): void
    {
        $conIva = $this->pedido(['cantidad' => 120, 'precio' => 3200, 'costos' => [100_000, 50_000]]);
        $conIva->forceFill(['total_centavos' => 430_080, 'iva_centavos' => 46_080, 'iva_porcentaje' => '12.00'])->save();
        $sinIva = $this->pedido(['cantidad' => 120, 'precio' => 3200, 'costos' => [100_000, 50_000]]);

        $this->como($this->ventas);

        $filas = Livewire::test(Detalle::class, ['pedido' => $conIva->uuid])->viewData('datos')['costos'];
        $this->assertSame(['Materiales', 'Mano de obra', 'Precio sin IVA', 'IVA (12 %)', 'Total con IVA', 'Margen'], array_column($filas, 'etiqueta'));
        // Margen = Q 3,840.00 − Q 1,000.00 − Q 500.00 = Q 2,340.00, el 61 % del precio sin IVA.
        $this->assertSame(['Q 1,000.00', 'Q 500.00', 'Q 3,840.00', 'Q 460.80', 'Q 4,300.80', 'Q 2,340.00 · 61%'], array_column($filas, 'valor'));

        Livewire::test(Detalle::class, ['pedido' => $conIva->uuid])->assertSee('IVA (12 %)')->assertSee('Total con IVA');

        $filas = Livewire::test(Detalle::class, ['pedido' => $sinIva->uuid])->viewData('datos')['costos'];
        $this->assertSame(['Materiales', 'Mano de obra', 'Precio al cliente', 'Margen'], array_column($filas, 'etiqueta'));
        $this->assertSame(['Q 1,000.00', 'Q 500.00', 'Q 3,840.00', 'Q 2,340.00 · 61%'], array_column($filas, 'valor'));

        Livewire::test(Detalle::class, ['pedido' => $sinIva->uuid])->assertDontSee('IVA')->assertDontSee('Total con IVA');
    }

    public function test_el_detalle_usa_el_porcentaje_con_que_se_registro_el_pedido(): void
    {
        $this->preferir(['iva_modo' => 'separado', 'iva_porcentaje' => '10.00']);
        $pedido = $this->registrar(10);
        $this->preferir(['iva_porcentaje' => '12.00']);

        $this->como($this->dueno);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->assertSee('IVA (10 %)')->assertDontSee('IVA (12 %)');
    }

    public function test_quien_no_ve_precios_no_ve_el_iva_en_el_detalle(): void
    {
        $pedido = $this->pedido(['asignado' => $this->operario, 'estado' => EstadoPedido::EnProduccion]);
        $pedido->forceFill(['total_centavos' => 430_080, 'iva_centavos' => 46_080, 'iva_porcentaje' => '12.00'])->save();

        $this->como($this->operario);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->assertDontSee('IVA')->assertDontSee('Q 4,300.80');
    }

    // --- Lo demás sigue cuadrando con el total con IVA --------------------------------------

    public function test_los_saldos_de_finanzas_y_el_total_facturado_a_clientes_usan_el_total_con_iva(): void
    {
        $this->preferir(['iva_modo' => 'separado']);
        $pedido = $this->registrar(120);
        $this->como($this->dueno);

        $this->assertSame(430_080, app(SaldoDePedidos::class)->deUnPedido($pedido)->saldoCentavos());

        Pago::query()->create([
            'taller_id' => $this->taller->getKey(), 'pedido_id' => $pedido->getKey(), 'tipo' => 'anticipo', 'monto_centavos' => 200_000,
            'fecha' => now()->toDateString(), 'forma' => 'transferencia', 'concepto' => 'Anticipo',
        ]);

        $saldo = app(SaldoDePedidos::class)->deUnPedido($pedido);
        $this->assertSame([200_000, 230_080], [$saldo->abonadoCentavos, $saldo->saldoCentavos()]);
        $this->assertSame(430_080, app(CarteraDeClientes::class)->totales($this->dueno)['facturadoCentavos']);
    }

    // --- Ayudas ----------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function preferir(array $atributos): void
    {
        $this->taller->forceFill($atributos)->save();
    }

    /**
     * Registra un pedido de Playera 1 color por el servicio de registro, como la persona de Ventas.
     */
    private function registrar(int $cantidad, ?int $especial = null, bool $borrador = false): Pedido
    {
        $this->como($this->ventas);

        $pedido = app(RegistradorDePedidos::class)->registrar(
            $this->ventas,
            $this->cliente,
            [['servicio' => $this->servicio, 'cantidad' => $cantidad, 'descripcion' => 'Camisas', 'precio_especial_centavos' => $especial]],
            CarbonImmutable::now()->addDays(5),
            borrador: $borrador,
        );

        return $pedido->refresh();
    }

    private function completar(Testable $prueba): Testable
    {
        return $prueba->set('clienteUuid', $this->cliente->uuid)->set('descripcion', 'Camisas cuello redondo')->set('cantidad', '120');
    }
}
