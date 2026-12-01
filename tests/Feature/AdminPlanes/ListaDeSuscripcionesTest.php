<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\EstadoSuscripcion;
use App\Livewire\Admin\Planes\ListaDeSuscripciones;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ListaDeSuscripcionesTest extends PruebaDePlanes
{
    /**
     * Un taller por cada estado del diseño, con el «hoy» del prototipo.
     */
    private function variasSuscripciones(): void
    {
        $this->travelTo(Carbon::parse('2026-09-04 10:00'));
        $pro = $this->pro();
        $gratis = $this->gratis();

        $this->tallerCon('Mono Branding', $pro, suscripcion: ['proximo_cobro_el' => '2026-10-01']);
        $this->tallerCon('Serigrafía El Quetzal', $pro, suscripcion: ['ciclo' => 'anual', 'monto_centavos' => 349_000, 'proximo_cobro_el' => '2027-06-04']);
        $this->tallerCon('Uniformes del Sur', $pro, EstadoSuscripcion::Pendiente, ['proximo_cobro_el' => '2026-09-01']);
        $this->tallerCon('Bordados Xela', $pro, EstadoSuscripcion::Prueba, ['ciclo' => 'prueba', 'proximo_cobro_el' => '2026-10-02', 'prueba_termina_el' => '2026-10-02']);
        $this->tallerCon('Promocionales Antigua', $gratis);
        $this->tallerCon('Serigrafía La Ceiba', $gratis, EstadoSuscripcion::Cancelada)->suscripcionVigente()->update(['cancelada_at' => '2026-09-02 12:00:00']);
        $this->tallerCon('Gráficas Petén', $pro, EstadoSuscripcion::Cancelada, ['cancelada_at' => '2026-08-20 12:00:00']);
        $this->tallerCon('Estampados Zacapa', $pro, EstadoSuscripcion::Pendiente, ['proximo_cobro_el' => '2026-08-28']);
    }

    public function test_las_cifras_de_arriba_salen_de_las_suscripciones_en_curso(): void
    {
        $this->variasSuscripciones();

        $this->pantalla(ListaDeSuscripciones::class)
            // 34 900 (mensual) + 349 000 / 12 (29 083) + dos pendientes de 34 900 = 133 783.
            ->assertSee('Q 1,337.83')
            ->assertSee('Suma de las suscripciones activas')
            ->assertSee('Talleres pagando')
            ->assertSee('De 8 talleres en total')
            ->assertSee('Hay que darles seguimiento')
            ->assertSee('Cobros vencidos por revisar')
            ->assertSeeHtmlInOrder(['Ingreso mensual', 'Talleres pagando', '>4<', 'En prueba', '>1<', 'Pago pendiente', '>2<']);
    }

    public function test_los_filtros_por_estado_llevan_su_conteo(): void
    {
        $this->variasSuscripciones();

        $html = $this->pantalla(ListaDeSuscripciones::class)->html();

        foreach (['Todos' => 8, 'Al día' => 3, 'Pago pendiente' => 2, 'En prueba' => 1, 'Cancelado' => 2] as $etiqueta => $cantidad) {
            $this->assertMatchesRegularExpression("/{$etiqueta}\s*<span[^>]*>{$cantidad}<\/span>/u", $html, $etiqueta);
        }
    }

    public function test_cada_fila_muestra_taller_ubicacion_plan_ciclo_estado_monto_y_cobro(): void
    {
        $this->variasSuscripciones();

        $this->pantalla(ListaDeSuscripciones::class)
            ->assertSee('Mono Branding')
            ->assertSee('Guatemala · Zona')
            ->assertSee('Crokis Pro · Taller')
            ->assertSee('Mensual')
            ->assertSee('Anual')
            ->assertSee('Prueba 30 días')
            ->assertSee('Sin cobro')
            ->assertSee('Al día')
            ->assertSee('Pago pendiente')
            ->assertSee('En prueba')
            ->assertSee('Cancelado')
            ->assertSee('Q 349')
            ->assertSee('Q 3,490')
            ->assertSee('Q 0')
            ->assertSee('1 oct 2026')
            ->assertSee('4 jun 2027')
            ->assertSee('Venció el 1 sep')
            ->assertSee('Venció el 28 ago')
            ->assertSee('Cobra el 2 oct')
            ->assertSee('Canceló el 2 sep')
            ->assertSee('Canceló el 20 ago')
            ->assertSee('2 talleres tienen su cobro vencido. Conviene escribirles antes de suspenderles el acceso.');
    }

    public function test_primero_lo_que_pide_atencion_y_al_final_lo_cancelado(): void
    {
        $this->variasSuscripciones();

        $this->pantalla(ListaDeSuscripciones::class)->assertSeeInOrder([
            'Estampados Zacapa', 'Uniformes del Sur', 'Bordados Xela', 'Mono Branding', 'Promocionales Antigua', 'Serigrafía El Quetzal', 'Gráficas Petén', 'Serigrafía La Ceiba',
        ]);
    }

    public function test_filtrar_por_estado_plan_y_texto(): void
    {
        $this->variasSuscripciones();
        $pantalla = $this->pantalla(ListaDeSuscripciones::class);

        $pantalla->call('elegirEstado', 'pendiente')->assertSee('Uniformes del Sur')->assertSee('Estampados Zacapa')->assertDontSee('Mono Branding');
        $pantalla->call('elegirEstado', 'cancelada')->assertSee('Gráficas Petén')->assertDontSee('Uniformes del Sur');
        $pantalla->call('elegirEstado', 'no-existe')->assertSee('Mono Branding');

        $pantalla->call('elegirEstado', 'todos')->set('plan', $this->gratis()->uuid)
            ->assertSee('Promocionales Antigua')->assertSee('Serigrafía La Ceiba')->assertDontSee('Mono Branding');

        $pantalla->set('plan', '')->set('busqueda', 'quetzal')->assertSee('Serigrafía El Quetzal')->assertDontSee('Mono Branding');
        // También se busca por ubicación.
        $pantalla->set('busqueda', 'zona')->assertSee('Mono Branding');
        $pantalla->set('busqueda', 'nadie')->assertSee('Ninguna suscripción coincide')->assertSee('Probá con otro plan o estado de pago.');
        $pantalla->set('busqueda', '%')->assertSee('Ninguna suscripción coincide');
    }

    public function test_solo_cuentan_las_vigentes_de_talleres_que_existen(): void
    {
        $pro = $this->pro();
        $this->tallerCon('Mono Branding', $pro);
        $this->tallerCon('Taller eliminado', $pro)->delete();
        $historial = $this->tallerCon('Taller con historial', $this->gratis());
        $historial->suscripcionVigente()->firstOrFail()->forceFill(['vigente' => false])->save();
        $this->suscribir($historial, $pro);

        $html = $this->pantalla(ListaDeSuscripciones::class)->assertSee('De 2 talleres en total')->assertDontSee('Taller eliminado')->html();

        $this->assertSame(2, substr_count($html, 'role="listitem"'));
        $this->assertSame(1, substr_count($html, 'Taller con historial</span>'));
    }

    public function test_sin_cobros_las_cifras_cuentan_su_historia(): void
    {
        $this->tallerCon('Textiles Mixco', $this->gratis());

        $this->pantalla(ListaDeSuscripciones::class)
            ->assertSee('Todo cobrado')
            ->assertSee('Ninguno en prueba')
            ->assertDontSee('tienen su cobro vencido');
    }

    public function test_con_la_oferta_solo_gratis_las_cifras_y_la_nota_lo_dicen(): void
    {
        $this->tallerCon('Textiles Mixco', $this->gratis());
        $this->pro();
        $this->soloGratis();

        $pantalla = $this->pantalla(ListaDeSuscripciones::class)
            ->assertSee('Nadie paga suscripción todavía')
            ->assertSee('Todos los talleres están en el plan Gratis, así que no hay cobros ni facturación de suscripción por ahora.');

        // El filtro de plan ofrece solo el gratuito.
        $pantalla->assertSeeHtml('<option value="'.$this->gratis()->uuid.'">')->assertDontSeeHtml('<option value="'.$this->pro()->uuid.'">');
    }

    public function test_sin_ningun_plan_muestra_el_estado_vacio_de_planes(): void
    {
        $this->pantalla(ListaDeSuscripciones::class)->assertSee('Todavía no hay planes definidos')->assertSee('Ir a Planes');
    }

    public function test_gestionar_abre_la_ventana_del_taller_con_su_plan_y_ciclo_actuales(): void
    {
        $pro = $this->pro();
        $multi = $this->multi();
        $suscripcion = $this->tallerCon('Mono Branding', $pro)->suscripcionVigente()->firstOrFail();

        $this->pantalla(ListaDeSuscripciones::class)
            ->call('gestionar', $suscripcion->uuid)
            ->assertSet('gestionando', $suscripcion->uuid)
            ->assertSet('planElegido', $pro->uuid)
            ->assertSet('cicloElegido', 'mensual')
            ->assertSee('Suscripción de Mono Branding')
            ->assertSee('Ahora: Crokis Pro · Taller · Mensual.')
            ->assertSee('Cambiar plan')
            ->assertSee('Cancelar suscripción')
            ->assertDontSee('Marcar como pagada')
            // Un plan oculto también se ofrece: es para asignarlo desde el panel.
            ->assertSee('Crokis Pro · Multitaller · Oculto')
            ->call('cerrarModal')
            ->assertSet('gestionando', null)
            ->assertDontSee('Suscripción de Mono Branding');

        $this->assertSame($multi->id, $multi->refresh()->id);
    }

    public function test_cambiar_el_plan_desde_la_ventana_abre_otra_suscripcion_y_deja_bitacora(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01'));
        $taller = $this->tallerCon('Mono Branding', $this->gratis());
        $anterior = $taller->suscripcionVigente()->firstOrFail();
        $pro = $this->pro();

        $this->pantalla(ListaDeSuscripciones::class)
            ->call('gestionar', $anterior->uuid)
            ->set('planElegido', $pro->uuid)
            ->assertSet('cicloElegido', 'mensual')
            ->set('cicloElegido', 'anual')
            ->call('cambiarPlan')
            ->assertHasNoErrors()
            ->assertSet('gestionando', null)
            ->assertSee('Crokis Pro · Taller')
            ->assertSee('Q 3,490');

        $this->assertFalse($anterior->refresh()->vigente);
        $nueva = $taller->suscripcionVigente()->firstOrFail();
        $this->assertSame($pro->id, $nueva->plan_id);
        $this->assertSame('anual', $nueva->ciclo);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.suscripcion_cambiada')->count());
    }

    public function test_al_elegir_un_plan_gratuito_el_ciclo_pasa_a_sin_cobro(): void
    {
        $taller = $this->tallerCon('Mono Branding', $this->pro());

        $this->pantalla(ListaDeSuscripciones::class)
            ->call('gestionar', $taller->suscripcionVigente()->firstOrFail()->uuid)
            ->set('planElegido', $this->gratis()->uuid)
            ->assertSet('cicloElegido', 'sin_cobro')
            ->assertDontSeeHtml('<option value="mensual"')
            ->call('cambiarPlan')
            ->assertHasNoErrors();

        $this->assertSame($this->gratis()->id, $taller->suscripcionVigente()->firstOrFail()->plan_id);
    }

    public function test_cambiar_al_mismo_plan_y_ciclo_muestra_el_motivo_sin_cerrar_la_ventana(): void
    {
        $taller = $this->tallerCon('Mono Branding', $this->pro());

        $this->pantalla(ListaDeSuscripciones::class)
            ->call('gestionar', $taller->suscripcionVigente()->firstOrFail()->uuid)
            ->call('cambiarPlan')
            ->assertHasErrors(['planElegido'])
            ->assertSee('El taller ya tiene ese plan con ese ciclo de cobro.')
            ->assertSet('gestionando', $taller->suscripcionVigente()->firstOrFail()->uuid);
    }

    public function test_con_la_oferta_solo_gratis_no_se_cambia_a_un_plan_de_pago(): void
    {
        $taller = $this->tallerCon('Mono Branding', $this->gratis());
        $suscripcion = $taller->suscripcionVigente()->firstOrFail();
        $pro = $this->pro();
        $this->soloGratis();

        $this->pantalla(ListaDeSuscripciones::class)
            ->call('gestionar', $suscripcion->uuid)
            ->set('planElegido', $pro->uuid)
            ->call('cambiarPlan')
            ->assertSee('Con la oferta «Solo Gratis» no se asignan planes de pago.');

        $this->assertTrue($suscripcion->refresh()->vigente);
    }

    public function test_marcar_como_pagada_solo_aparece_con_el_pago_pendiente_y_funciona(): void
    {
        $pro = $this->pro();
        $pendiente = $this->tallerCon('Uniformes del Sur', $pro, EstadoSuscripcion::Pendiente, ['proximo_cobro_el' => today()->subDays(3)])->suscripcionVigente()->firstOrFail();

        $this->pantalla(ListaDeSuscripciones::class)
            ->call('gestionar', $pendiente->uuid)
            ->assertSee('Marcar como pagada')
            ->call('marcarPagada')
            ->assertSet('gestionando', null)
            ->assertDontSee('tienen su cobro vencido')
            ->assertDontSee('tiene su cobro vencido');

        $this->assertSame(EstadoSuscripcion::AlDia, $pendiente->refresh()->estado);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.suscripcion_pagada')->count());
    }

    public function test_cancelar_desde_la_ventana_deja_la_suscripcion_cancelada_y_ya_no_ofrece_cancelar(): void
    {
        $taller = $this->tallerCon('Mono Branding', $this->pro());
        $suscripcion = $taller->suscripcionVigente()->firstOrFail();

        $pantalla = $this->pantalla(ListaDeSuscripciones::class)
            ->call('gestionar', $suscripcion->uuid)
            ->call('cancelar')
            ->assertSet('gestionando', null)
            ->assertSee('Cancelado');

        $this->assertSame(EstadoSuscripcion::Cancelada, $suscripcion->refresh()->estado);

        $pantalla->call('gestionar', $suscripcion->uuid)->assertDontSee('Cancelar suscripción')->assertDontSee('Marcar como pagada');
    }

    public function test_marcar_pagada_una_que_no_esta_pendiente_muestra_el_motivo(): void
    {
        $suscripcion = $this->tallerCon('Mono Branding', $this->pro())->suscripcionVigente()->firstOrFail();

        // La ventana no ofrece el botón, pero la acción se valida en el servidor igual.
        $this->pantalla(ListaDeSuscripciones::class)
            ->call('gestionar', $suscripcion->uuid)
            ->call('marcarPagada')
            ->assertSee('Solo se marca como pagada una suscripción con el pago pendiente.')
            ->assertSet('gestionando', $suscripcion->uuid);
    }

    public function test_una_suscripcion_anterior_no_se_gestiona(): void
    {
        $taller = $this->tallerCon('Mono Branding', $this->pro());
        $anterior = $taller->suscripcionVigente()->firstOrFail();
        $anterior->forceFill(['vigente' => false])->save();

        $this->pantalla(ListaDeSuscripciones::class)->call('gestionar', $anterior->uuid)->assertNotFound();
    }

    public function test_el_numero_de_consultas_no_crece_con_la_cantidad_de_suscripciones(): void
    {
        $pro = $this->pro();
        $this->tallerCon('Mono Branding', $pro);
        $pantalla = $this->pantalla(ListaDeSuscripciones::class);

        DB::enableQueryLog();
        $pantalla->call('$refresh');
        $consultas = count(DB::getQueryLog());

        foreach (range(1, 15) as $i) {
            $this->tallerCon("Taller {$i}", $i % 2 === 0 ? $pro : $this->gratis(), $i % 3 === 0 ? EstadoSuscripcion::Pendiente : EstadoSuscripcion::AlDia);
        }

        DB::flushQueryLog();
        $pantalla->call('$refresh');

        $this->assertSame($consultas, count(DB::getQueryLog()));
    }

    public function test_la_lista_pide_mas_cuando_hay_mas_de_una_pagina(): void
    {
        $gratis = $this->gratis();
        foreach (range(1, 31) as $i) {
            $this->tallerCon(sprintf('Taller %03d', $i), $gratis);
        }

        $pantalla = $this->pantalla(ListaDeSuscripciones::class)
            ->assertSee('Taller 030')
            ->assertDontSee('Taller 031')
            ->assertSee('Mostrar más suscripciones');

        $pantalla->call('mostrarMas')->assertSee('Taller 031')->assertDontSee('Mostrar más suscripciones');
        $this->assertSame(31, Suscripcion::query()->vigentes()->count());
        $this->assertSame(31, Taller::query()->count());
    }
}
