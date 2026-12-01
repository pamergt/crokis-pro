<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\EstadoDeCupon;
use App\Livewire\Admin\Planes\ListaDeCupones;
use App\Models\Plataforma\Cupon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ListaDeCuponesTest extends PruebaDePlanes
{
    private function cincoDelDiseno(): void
    {
        $pro = $this->pro();
        $this->gratis();
        $this->travelTo(Carbon::parse('2026-09-04 10:00'));

        $this->cupon('PRIMEROS10', ['valor' => 100, 'limite_usos' => 10, 'usos' => 10, 'valido_desde' => '2026-05-01', 'valido_hasta' => '2026-06-30'], $pro);
        $this->cupon('FERIAXELA', ['valor' => 30, 'limite_usos' => 25, 'usos' => 4, 'valido_desde' => '2026-06-10', 'valido_hasta' => '2026-07-15', 'activo' => false]);
        $this->cupon('AMIGOTALLER', ['tipo' => 'monto_fijo', 'valor' => 10_000, 'limite_usos' => 10, 'usos' => 10, 'valido_desde' => '2026-07-01', 'valido_hasta' => '2026-10-31'], $pro);
        $this->cupon('GREMIO2MESES', ['tipo' => 'meses_gratis', 'valor' => 2, 'limite_usos' => 15, 'usos' => 2, 'valido_desde' => '2026-08-15', 'valido_hasta' => '2026-12-31']);
        $this->cupon('LANZAMIENTO50', ['valor' => 50, 'limite_usos' => 20, 'usos' => 6, 'valido_desde' => '2026-08-01', 'valido_hasta' => '2026-09-30'], $pro);
    }

    public function test_la_tabla_muestra_codigo_planes_vigencia_descuento_usos_y_estado(): void
    {
        $this->cincoDelDiseno();

        $this->pantalla(ListaDeCupones::class)
            ->assertSeeInOrder(['LANZAMIENTO50', 'GREMIO2MESES', 'AMIGOTALLER', 'FERIAXELA', 'PRIMEROS10'])
            ->assertSee('Crokis Pro · Taller')
            ->assertSee('Todos los planes')
            ->assertSee('1 ago 2026 – 30 sep 2026')
            ->assertSee('15 ago 2026 – 31 dic 2026')
            ->assertSee('50% off')
            ->assertSee('Q 100 off')
            ->assertSee('2 meses gratis')
            ->assertSee('6 de 20')
            ->assertSee('10 de 10')
            ->assertSee('Código')
            ->assertSee('Usos y vigencia')
            ->assertSee('Crear cupón');
    }

    public function test_cada_cupon_tiene_el_estado_y_la_accion_que_le_toca(): void
    {
        $this->cincoDelDiseno();

        $html = $this->pantalla(ListaDeCupones::class)->html();

        // LANZAMIENTO50 y GREMIO2MESES: activos (Pausar). AMIGOTALLER: agotado (Subir límite).
        // FERIAXELA y PRIMEROS10: vencidos (Extender), aunque uno esté pausado y el otro agotado.
        $this->assertSame(2, substr_count($html, '>Pausar</button>'));
        $this->assertSame(1, substr_count($html, '>Subir límite</button>'));
        $this->assertSame(2, substr_count($html, '>Extender</button>'));
        $this->assertSame(2, preg_match_all('/Activo\s*<\/span>/', $html));
        $this->assertSame(1, preg_match_all('/Agotado\s*<\/span>/', $html));
        $this->assertSame(2, preg_match_all('/Vencido\s*<\/span>/', $html));
    }

    public function test_un_cupon_pausado_se_activa_y_uno_activo_se_pausa(): void
    {
        $pro = $this->pro();
        $cupon = $this->cupon('LANZAMIENTO50', plan: $pro);

        $pantalla = $this->pantalla(ListaDeCupones::class);

        $pantalla->call('pausar', $cupon->uuid)->assertSee('Pausado')->assertSee('Activar');
        $this->assertFalse($cupon->refresh()->activo);

        $pantalla->call('activar', $cupon->uuid)->assertSee('Pausar');
        $this->assertTrue($cupon->refresh()->activo);
    }

    public function test_un_cupon_vencido_no_se_pausa_y_la_pantalla_dice_por_que(): void
    {
        $vencido = $this->cupon('FERIAXELA', ['valido_hasta' => today()->subDay()], $this->pro());

        $this->pantalla(ListaDeCupones::class)
            ->call('pausar', $vencido->uuid)
            ->assertSee('Un cupón vencido no se pausa ni se activa: extendelo o subile el límite.');

        $this->assertTrue($vencido->refresh()->activo);
    }

    public function test_el_buscador_filtra_por_codigo(): void
    {
        $this->cincoDelDiseno();

        $pantalla = $this->pantalla(ListaDeCupones::class);

        $pantalla->set('busqueda', 'gremio')->assertSee('GREMIO2MESES')->assertDontSee('LANZAMIENTO50');
        $pantalla->set('busqueda', 'zzz')->assertSee('Ningún cupón coincide')->assertSee('Probá con otro código.')->assertDontSee('Todavía no hay cupones');
        $pantalla->set('busqueda', '%')->assertSee('Ningún cupón coincide');
    }

    public function test_sin_cupones_muestra_el_estado_vacio_con_su_boton(): void
    {
        $this->pro();

        $this->pantalla(ListaDeCupones::class)
            ->assertSee('Todavía no hay cupones')
            ->assertSee('Los cupones sirven para lanzamientos, ferias y convenios con gremios.')
            ->assertSee('Crear el primer cupón');
    }

    public function test_con_la_oferta_solo_gratis_no_hay_cupones_ni_boton_de_crear(): void
    {
        $this->cupon('LANZAMIENTO50', plan: $this->pro());
        $this->soloGratis();

        $this->pantalla(ListaDeCupones::class)
            ->assertSee('Con solo el plan Gratis no hay nada que descontar. Cuando publiqués un plan de pago vas a poder crear cupones.')
            ->assertDontSee('LANZAMIENTO50')
            ->assertDontSee('Crear cupón')
            ->assertDontSee('Crear el primer cupón');
    }

    public function test_sin_ningun_plan_muestra_el_estado_vacio_de_planes(): void
    {
        $this->pantalla(ListaDeCupones::class)->assertSee('Todavía no hay planes definidos')->assertSee('Ir a Planes');
    }

    public function test_crear_un_cupon_propone_hoy_tres_meses_de_vigencia_y_el_primer_plan_de_pago(): void
    {
        $this->travelTo(Carbon::parse('2026-09-04'));
        $this->gratis();
        $pro = $this->pro();
        $this->multi();

        $this->pantalla(ListaDeCupones::class)
            ->call('crear')
            ->assertSet('editando', ListaDeCupones::NUEVO)
            ->assertSet('tipo', 'porcentaje')
            ->assertSet('desde', '2026-09-04')
            ->assertSet('hasta', '2026-12-31')
            ->assertSet('planes', [$pro->uuid])
            ->assertSee('Crear cupón')
            ->assertSee('SINCÓDIGO')
            ->assertSee('Poné el valor del descuento para ver cuánto pagaría el taller.')
            ->assertSee('Sobre el plan de Q 349 paga')
            // Solo planes de pago, el oculto incluido.
            ->assertSeeHtml('wire:click="alternarPlan(\''.$pro->uuid.'\')"')
            ->assertDontSeeHtml('wire:click="alternarPlan(\''.$this->gratis()->uuid.'\')"');
    }

    public function test_crear_un_cupon_de_porcentaje_lo_guarda_y_vuelve_a_la_tabla(): void
    {
        $this->pro();
        $this->gratis();

        $this->pantalla(ListaDeCupones::class)
            ->call('crear')
            ->set('codigo', 'taller 2026!')
            ->assertSet('codigo', 'TALLER2026')
            ->set('valor', '25')
            ->set('limiteUsos', '10')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', null)
            ->assertSee('TALLER2026')
            ->assertSee('25% off')
            ->assertSee('0 de 10');

        $cupon = Cupon::query()->where('codigo', 'TALLER2026')->sole();
        $this->assertSame(25, $cupon->valor);
        $this->assertSame(10, $cupon->limite_usos);
        // Es el único plan de pago: elegirlo es elegir «todos los planes».
        $this->assertTrue($cupon->aplica_a_todos);
    }

    public function test_un_cupon_de_un_solo_plan_entre_varios_guarda_ese_plan(): void
    {
        $pro = $this->pro();
        $this->multi();

        $this->pantalla(ListaDeCupones::class)
            ->call('crear')
            ->set('codigo', 'SOLOPRO')
            ->set('valor', '25')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSee('Crokis Pro · Taller');

        $cupon = Cupon::query()->where('codigo', 'SOLOPRO')->sole();
        $this->assertFalse($cupon->aplica_a_todos);
        $this->assertSame([$pro->id], $cupon->planes()->pluck('plataforma.planes.id')->all());
    }

    public function test_crear_un_cupon_de_monto_fijo_usa_centavos_y_uno_de_meses_gratis_usa_meses(): void
    {
        $this->pro();

        $this->pantalla(ListaDeCupones::class)
            ->call('crear')
            ->set('codigo', 'AMIGO100')
            ->call('elegirTipo', 'monto_fijo')
            ->set('monto', 10_000)
            ->call('guardar')
            ->assertHasNoErrors();

        $this->pantalla(ListaDeCupones::class)
            ->call('crear')
            ->set('codigo', 'GREMIO2')
            ->call('elegirTipo', 'meses_gratis')
            ->set('valor', '2')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame(10_000, Cupon::query()->where('codigo', 'AMIGO100')->value('valor'));
        $this->assertSame(2, Cupon::query()->where('codigo', 'GREMIO2')->value('valor'));
    }

    public function test_elegir_otro_tipo_borra_el_valor_escrito(): void
    {
        $this->pro();

        $this->pantalla(ListaDeCupones::class)
            ->call('crear')
            ->set('valor', '50')
            ->call('elegirTipo', 'monto_fijo')
            ->assertSet('valor', '')
            ->assertSet('monto', 0)
            ->assertSee('Monto de descuento')
            ->call('elegirTipo', 'meses_gratis')
            ->assertSee('Meses gratis')
            ->call('elegirTipo', 'regalo')
            ->assertStatus(422);
    }

    public function test_la_vista_previa_sigue_el_tipo_y_el_valor(): void
    {
        $this->pro();

        $this->pantalla(ListaDeCupones::class)
            ->call('crear')
            ->set('codigo', 'ABCD')
            ->set('valor', '50')
            ->assertSee('El taller paga 50% de su suscripción mientras el cupón esté vigente.')
            ->assertSee('Sobre el plan de Q 349 paga')
            ->assertSee('Q 174.50')
            ->call('elegirTipo', 'monto_fijo')
            ->set('monto', 10_000)
            ->assertSee('Se le descuentan Q 100 de cada cobro mientras el cupón esté vigente.')
            ->assertSee('Q 249.00')
            ->call('elegirTipo', 'meses_gratis')
            ->set('valor', '2')
            ->assertSee('No se le cobra durante los primeros 2 meses.')
            ->assertSee('Deja de cobrar')
            ->assertSee('Q 698');
    }

    public function test_el_codigo_corto_avisa_mientras_se_escribe_y_los_errores_salen_bajo_su_campo(): void
    {
        $this->pro();
        $this->cupon('TALLER2026');

        $this->pantalla(ListaDeCupones::class)
            ->call('crear')
            ->set('codigo', 'ab')
            ->assertSee('Usá al menos 4 caracteres, sin espacios.')
            ->set('codigo', 'taller2026')
            ->set('valor', '50')
            ->call('guardar')
            ->assertHasErrors(['codigo'])
            ->assertSee('Ya existe un cupón con ese código.')
            ->set('codigo', 'NUEVO')
            ->set('valor', '150')
            ->call('guardar')
            ->assertHasErrors(['valor'])
            ->assertSee('El porcentaje va de 1 a 100.')
            ->set('valor', '50')
            ->set('planes', [])
            ->call('guardar')
            ->assertHasErrors(['planes'])
            ->assertSee('Elegí al menos un plan de pago.')
            ->assertSet('editando', ListaDeCupones::NUEVO);

        $this->assertSame(1, Cupon::query()->count());
    }

    public function test_el_monto_fijo_sin_valor_marca_su_propio_campo(): void
    {
        $this->pro();

        $this->pantalla(ListaDeCupones::class)
            ->call('crear')
            ->set('codigo', 'AMIGO100')
            ->call('elegirTipo', 'monto_fijo')
            ->call('guardar')
            ->assertHasErrors(['monto']);
    }

    public function test_alternar_un_plan_lo_agrega_o_lo_quita(): void
    {
        $pro = $this->pro();
        $multi = $this->multi();

        $this->pantalla(ListaDeCupones::class)
            ->call('crear')
            ->call('alternarPlan', $multi->uuid)
            ->assertSet('planes', [$pro->uuid, $multi->uuid])
            ->call('alternarPlan', $pro->uuid)
            ->assertSet('planes', [$multi->uuid])
            ->call('alternarPlan', 'no-es-un-uuid')
            ->assertNotFound();
    }

    public function test_extender_un_cupon_vencido_propone_una_vigencia_nueva_y_lo_reactiva(): void
    {
        $this->travelTo(Carbon::parse('2026-09-04'));
        $pro = $this->pro();
        $cupon = $this->cupon('PRIMEROS10', ['valido_desde' => '2026-05-01', 'valido_hasta' => '2026-06-30', 'valor' => 100], $pro);

        $this->pantalla(ListaDeCupones::class)
            ->call('ajustar', $cupon->uuid, 'extender')
            ->assertSet('codigo', 'PRIMEROS10')
            ->assertSet('desde', '2026-05-01')
            ->assertSet('hasta', '2026-12-31')
            ->assertSet('limiteUsos', '20')
            ->assertSet('planes', [$pro->uuid])
            ->assertSee('Editar cupón')
            ->assertSee('El código y el descuento no se cambian.')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', null);

        $cupon->refresh();
        $this->assertSame(EstadoDeCupon::Activo, $cupon->estado());
        $this->assertSame('2026-12-31', $cupon->valido_hasta->toDateString());
    }

    public function test_subir_el_limite_de_un_cupon_agotado_suma_diez_usos(): void
    {
        $pro = $this->pro();
        $cupon = $this->cupon('AMIGOTALLER', ['limite_usos' => 10, 'usos' => 10], $pro);

        $this->pantalla(ListaDeCupones::class)
            ->call('ajustar', $cupon->uuid, 'limite')
            ->assertSet('limiteUsos', '20')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame(20, $cupon->refresh()->limite_usos);
        $this->assertSame(EstadoDeCupon::Activo, $cupon->estado());
    }

    public function test_al_ajustar_no_se_cambian_el_codigo_el_tipo_ni_el_valor(): void
    {
        $pro = $this->pro();
        $cupon = $this->cupon('AMIGOTALLER', ['tipo' => 'monto_fijo', 'valor' => 10_000], $pro);

        $this->pantalla(ListaDeCupones::class)
            ->call('ajustar', $cupon->uuid)
            ->assertSet('monto', 10_000)
            ->set('codigo', 'OTRO')
            ->call('elegirTipo', 'porcentaje')
            ->assertStatus(422);

        $this->pantalla(ListaDeCupones::class)
            ->call('ajustar', $cupon->uuid)
            ->set('codigo', 'OTRO')
            ->set('monto', 1)
            ->set('limiteUsos', '50')
            ->call('guardar')
            ->assertHasNoErrors();

        $cupon->refresh();
        $this->assertSame('AMIGOTALLER', $cupon->codigo);
        $this->assertSame(10_000, $cupon->valor);
        $this->assertSame(50, $cupon->limite_usos);
    }

    public function test_un_cupon_de_todos_los_planes_se_ajusta_con_todos_los_planes_elegidos(): void
    {
        $pro = $this->pro();
        $multi = $this->multi();
        $cupon = $this->cupon('GREMIO2MESES');

        $this->pantalla(ListaDeCupones::class)
            ->call('ajustar', $cupon->uuid)
            ->assertSet('planes', [$pro->uuid, $multi->uuid]);
    }

    public function test_el_numero_de_consultas_no_crece_con_la_cantidad_de_cupones(): void
    {
        $pro = $this->pro();
        $this->cupon('PRIMERO', plan: $pro);
        $pantalla = $this->pantalla(ListaDeCupones::class);

        DB::enableQueryLog();
        $pantalla->call('$refresh');
        $consultas = count(DB::getQueryLog());

        foreach (range(1, 12) as $i) {
            $this->cupon("EXTRA{$i}", plan: $i % 2 === 0 ? $pro : null);
        }

        DB::flushQueryLog();
        $pantalla->call('$refresh');

        $this->assertSame($consultas, count(DB::getQueryLog()));
    }

    public function test_la_lista_pide_mas_cuando_hay_mas_de_una_pagina(): void
    {
        $pro = $this->pro();
        foreach (range(1, 31) as $i) {
            $this->cupon(sprintf('CUPON%03d', $i), plan: $pro);
        }

        $pantalla = $this->pantalla(ListaDeCupones::class)
            ->assertSee('CUPON031')
            ->assertDontSee('CUPON001')
            ->assertSee('Mostrar más cupones');

        $pantalla->call('mostrarMas')->assertSee('CUPON001')->assertDontSee('Mostrar más cupones');
    }
}
