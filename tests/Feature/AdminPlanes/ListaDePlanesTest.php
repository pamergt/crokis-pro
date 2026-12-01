<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\EstadoSuscripcion;
use App\Livewire\Admin\Planes\ListaDePlanes;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Plan;
use Illuminate\Support\Facades\DB;

class ListaDePlanesTest extends PruebaDePlanes
{
    private function tresPlanes(): void
    {
        $this->gratis();
        $this->pro();
        $this->multi();
    }

    public function test_las_tarjetas_muestran_precios_limites_y_talleres_suscritos(): void
    {
        $this->tresPlanes();
        $this->tallerCon('Mono Branding', $this->pro());
        $this->tallerCon('Bordados Xela', $this->pro());
        $this->tallerCon('Textiles Mixco', $this->gratis());
        $this->tallerCon('Gráficas Petén', $this->pro(), EstadoSuscripcion::Cancelada);

        $this->pantalla(ListaDePlanes::class)
            ->assertSee('Gratis')
            ->assertSee('Crokis Pro · Taller')
            ->assertSee('Crokis Pro · Multitaller')
            ->assertSee('Q 349')
            ->assertSee('Q 3,490')
            ->assertSee('Ahorra Q 698')
            ->assertSee('Q 599')
            ->assertSee('Ahorra Q 1,198')
            ->assertSee('Sin cobro')
            ->assertSee('No incluye')
            ->assertSee('Ilimitados')
            ->assertSee('Hasta 5')
            ->assertSee('Consolidados')
            ->assertSee('Completos')
            ->assertSee('Oculto')
            ->assertSee('Publicar')
            // Gratis: 1 taller; Pro: 2 (el cancelado no cuenta); Multitaller: ninguno.
            ->assertSeeHtmlInOrder(['Talleres suscritos', '>1<', 'Talleres suscritos', '>2<', 'Talleres suscritos', '>0<'])
            ->assertSee('No se puede ocultar: tiene 2 talleres suscritos.')
            ->assertSee('Planes')
            ->assertSee('Cupones')
            ->assertSee('Suscripciones');
    }

    public function test_los_conteos_de_la_barra_salen_de_las_tres_pestanas(): void
    {
        $this->tresPlanes();
        $this->cupon('LANZAMIENTO50');
        $this->tallerCon('Mono Branding');
        $this->tallerCon('Bordados Xela');

        $html = $this->pantalla(ListaDePlanes::class)->html();

        $this->assertMatchesRegularExpression('/Planes\s*<span[^>]*>3<\/span>/', $html);
        $this->assertMatchesRegularExpression('/Cupones\s*<span[^>]*>1<\/span>/', $html);
        $this->assertMatchesRegularExpression('/Suscripciones\s*<span[^>]*>2<\/span>/', $html);
    }

    public function test_ocultar_y_publicar_desde_la_tarjeta(): void
    {
        $this->tresPlanes();
        $pantalla = $this->pantalla(ListaDePlanes::class);

        $pantalla->call('alternarVisibilidad', $this->multi()->uuid)->assertSet('aviso', null);
        $this->assertTrue($this->multi()->refresh()->visible);

        $pantalla->call('alternarVisibilidad', $this->multi()->uuid);
        $this->assertFalse($this->multi()->refresh()->visible);
    }

    public function test_un_plan_con_talleres_no_se_oculta_y_la_pantalla_dice_por_que(): void
    {
        $this->tresPlanes();
        $this->tallerCon('Mono Branding', $this->pro());

        $this->pantalla(ListaDePlanes::class)
            ->call('alternarVisibilidad', $this->pro()->uuid)
            ->assertSee('No se puede ocultar: tiene 1 taller suscrito.');

        $this->assertTrue($this->pro()->refresh()->visible);
    }

    public function test_el_boton_de_ocultar_sale_deshabilitado_con_talleres_suscritos_y_en_el_plan_base(): void
    {
        $this->tresPlanes();
        $this->tallerCon('Mono Branding', $this->pro());

        $html = $this->pantalla(ListaDePlanes::class)->html();

        // Gratis (base) y Pro (con talleres) bloqueados; Multitaller (oculto) se puede publicar.
        $this->assertSame(2, substr_count($html, '>Ocultar</button>'));
        $this->assertSame(2, preg_match_all('/<button[^>]*disabled[^>]*>Ocultar<\/button>/', $html));
        $this->assertStringContainsString('El plan base siempre está visible.', $html);
    }

    public function test_crear_un_plan_arranca_con_reportes_inventario_y_capacidad_visible_y_sin_soporte(): void
    {
        $this->tresPlanes();

        $this->pantalla(ListaDePlanes::class)
            ->call('crear')
            ->assertSet('editando', ListaDePlanes::NUEVO)
            ->assertSet('reportes', true)
            ->assertSet('inventario', true)
            ->assertSet('capacidad', true)
            ->assertSet('soporte', false)
            ->assertSet('visible', true)
            ->assertSee('Crear plan')
            ->assertSee('Definí el precio y los límites. Mientras esté oculto, ningún taller lo va a ver.')
            ->assertSee('Plan sin nombre')
            ->assertSee('Q 0 / mes')
            ->assertSee('Sin precio mensual, el plan queda como gratuito para el taller.')
            ->assertSee('Usuarios ilimitados')
            ->assertSeeHtml('text-pretty">Capacidad y agenda de producción</span>')
            ->assertDontSeeHtml('text-pretty">Soporte prioritario</span>');
    }

    public function test_crear_un_plan_completo_lo_guarda_y_vuelve_a_la_lista(): void
    {
        $this->tresPlanes();

        $this->pantalla(ListaDePlanes::class)
            ->call('crear')
            ->set('nombre', '  Crokis Pro · Cadena ')
            ->set('descripcion', 'Para varias sedes.')
            ->set('mensual', 99_900)
            ->set('anual', 999_000)
            ->set('usuarios', '10')
            ->set('pedidos', '0')
            ->set('maquinas', '')
            ->set('soporte', true)
            ->set('visible', false)
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', null)
            ->assertSee('Crokis Pro · Cadena')
            ->assertSee('Q 999');

        $plan = Plan::query()->where('nombre', 'Crokis Pro · Cadena')->sole();
        $this->assertSame('crokis-pro-cadena', $plan->clave);
        $this->assertSame(99_900, $plan->precio_mensual_centavos);
        $this->assertSame(10, $plan->limite_usuarios);
        $this->assertNull($plan->limite_pedidos_mes);
        $this->assertNull($plan->limite_maquinas);
        $this->assertTrue($plan->incluye_soporte_prioritario);
        $this->assertFalse($plan->visible);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.creado')->count());
    }

    public function test_la_vista_previa_y_el_aviso_de_ahorro_siguen_lo_que_se_escribe(): void
    {
        $this->tresPlanes();

        $pantalla = $this->pantalla(ListaDePlanes::class)
            ->call('crear')
            ->set('nombre', 'Plan Taller')
            ->set('descripcion', 'Todo en uno.')
            ->set('usuarios', '1')
            ->set('pedidos', '50')
            ->set('maquinas', '3')
            ->set('mensual', 34_900);

        $pantalla
            ->assertSee('Plan Taller')
            ->assertSee('Q 349 / mes')
            ->assertSee('Todo en uno.')
            ->assertSee('1 usuario')
            ->assertSee('50 pedidos por mes')
            ->assertSee('3 máquinas')
            ->assertSee('Poné el precio anual para ofrecer el pago adelantado.');

        $pantalla->set('anual', 349_000)
            ->assertSee('Pagando el año completo el taller ahorra 17% contra los 12 meses sueltos.')
            ->assertSee('Q 698');

        $pantalla->set('anual', 34_900 * 12)
            ->assertSee('El anual sale igual o más caro que 12 meses sueltos. Revisalo.');

        $pantalla->assertSeeHtml('text-pretty">Reportes y estadísticas</span>')
            ->toggle('reportes')
            ->assertSet('reportes', false)
            ->assertDontSeeHtml('text-pretty">Reportes y estadísticas</span>');
    }

    public function test_los_limites_solo_aceptan_digitos(): void
    {
        $this->tresPlanes();

        $this->pantalla(ListaDePlanes::class)
            ->call('crear')
            ->set('usuarios', 'a1b2-3')
            ->assertSet('usuarios', '123')
            ->set('pedidos', '12345678999')
            ->assertSet('pedidos', '1234567')
            ->set('maquinas', 'abc')
            ->assertSet('maquinas', '');
    }

    public function test_los_errores_salen_bajo_su_campo(): void
    {
        $this->tresPlanes();

        $this->pantalla(ListaDePlanes::class)
            ->call('crear')
            ->set('nombre', 'ab')
            ->call('guardar')
            ->assertHasErrors(['nombre'])
            ->assertSee('El nombre necesita al menos 3 letras.')
            ->set('nombre', 'Gratis')
            ->call('guardar')
            ->assertSee('Ya hay un plan con ese nombre.')
            ->set('nombre', 'Plan raro')
            ->set('mensual', 0)
            ->set('anual', 500)
            ->call('guardar')
            ->assertHasErrors(['anual'])
            ->assertSee('Un plan sin precio mensual es gratuito: dejá el anual en 0.')
            ->assertSet('editando', ListaDePlanes::NUEVO);

        $this->assertSame(0, Plan::query()->where('nombre', 'Plan raro')->count());
    }

    public function test_editar_precarga_el_plan_avisa_del_impacto_y_guarda(): void
    {
        $this->tresPlanes();
        $this->tallerCon('Mono Branding', $this->pro());
        $this->tallerCon('Bordados Xela', $this->pro());

        $this->pantalla(ListaDePlanes::class)
            ->call('editar', $this->pro()->uuid)
            ->assertSet('editando', $this->pro()->uuid)
            ->assertSet('nombre', 'Crokis Pro · Taller')
            ->assertSet('mensual', 34_900)
            ->assertSet('anual', 349_000)
            ->assertSet('usuarios', '')
            ->assertSet('soporte', true)
            ->assertSee('Editar Crokis Pro · Taller')
            ->assertSee('Los cambios de precio aplican en la próxima renovación de cada taller suscrito.')
            ->assertSee('Este plan tiene 2 talleres suscritos: el precio nuevo les aplica en su próxima renovación, no de inmediato.')
            ->assertSee('Eliminar plan')
            ->set('mensual', 39_900)
            ->set('anual', 399_000)
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', null);

        $this->assertSame(39_900, $this->pro()->refresh()->precio_mensual_centavos);
    }

    public function test_no_se_puede_ocultar_un_plan_con_talleres_desde_el_editor(): void
    {
        $this->tresPlanes();
        $this->tallerCon('Mono Branding', $this->pro());

        $this->pantalla(ListaDePlanes::class)
            ->call('editar', $this->pro()->uuid)
            ->set('visible', false)
            ->call('guardar')
            ->assertHasErrors(['visible'])
            ->assertSee('No se puede ocultar: tiene 1 taller suscrito.')
            ->assertSet('editando', $this->pro()->uuid);

        $this->assertTrue($this->pro()->refresh()->visible);
    }

    public function test_el_plan_base_no_ofrece_eliminar_y_uno_con_suscripciones_no_se_elimina(): void
    {
        $this->tresPlanes();
        $this->tallerCon('Mono Branding', $this->pro());

        $this->pantalla(ListaDePlanes::class)
            ->call('editar', $this->gratis()->uuid)
            ->assertDontSee('Eliminar plan');

        $this->pantalla(ListaDePlanes::class)
            ->call('editar', $this->pro()->uuid)
            ->call('eliminar')
            ->assertSee('No se puede eliminar: tiene suscripciones.')
            ->assertSet('editando', $this->pro()->uuid);

        $this->assertNull($this->pro()->refresh()->deleted_at);
    }

    public function test_eliminar_un_plan_sin_suscripciones_lo_saca_de_la_lista(): void
    {
        $this->tresPlanes();

        $this->pantalla(ListaDePlanes::class)
            ->call('editar', $this->multi()->uuid)
            ->call('eliminar')
            ->assertSet('editando', null)
            ->assertDontSee('Crokis Pro · Multitaller');

        $this->assertSoftDeleted('plataforma.planes', ['clave' => 'multi']);
    }

    public function test_cancelar_la_edicion_no_guarda_nada(): void
    {
        $this->tresPlanes();

        $this->pantalla(ListaDePlanes::class)
            ->call('editar', $this->pro()->uuid)
            ->set('nombre', 'Otro nombre')
            ->call('volver')
            ->assertSet('editando', null)
            ->assertSet('nombre', '')
            ->assertSee('Crokis Pro · Taller');

        $this->assertSame('Crokis Pro · Taller', $this->pro()->refresh()->nombre);
    }

    public function test_el_buscador_filtra_por_nombre_o_por_taller_suscrito(): void
    {
        $this->tresPlanes();
        $this->tallerCon('Mono Branding', $this->pro());

        $pantalla = $this->pantalla(ListaDePlanes::class);

        $pantalla->set('busqueda', 'multi')->assertSee('Crokis Pro · Multitaller')->assertDontSee('Crokis Pro · Taller');
        $pantalla->set('busqueda', 'mono bran')->assertSee('Crokis Pro · Taller')->assertDontSee('Multitaller')->assertDontSee('Para que el taller pruebe');
        $pantalla->set('busqueda', '%')->assertSee('Ningún plan coincide');
        $pantalla->set('busqueda', '')->assertSee('Multitaller');
    }

    public function test_con_la_oferta_solo_gratis_solo_se_muestra_el_plan_gratuito(): void
    {
        $this->tresPlanes();
        $this->soloGratis();

        $this->pantalla(ListaDePlanes::class)
            ->assertSee('Gratis')
            ->assertDontSee('Crokis Pro · Taller')
            ->assertDontSee('Multitaller')
            ->assertSee('Ahora mismo solo está publicado el plan Gratis: ningún taller paga suscripción, así que no hay cupones ni cobros que administrar.');
    }

    public function test_sin_ningun_plan_muestra_el_estado_vacio(): void
    {
        $this->pantalla(ListaDePlanes::class)
            ->assertSee('Todavía no hay planes definidos')
            ->assertSee('Creá al menos un plan para poder suscribir talleres.')
            ->assertSee('Crear plan')
            ->call('crear')
            ->assertSet('editando', ListaDePlanes::NUEVO);
    }

    public function test_el_numero_de_consultas_no_crece_con_la_cantidad_de_planes(): void
    {
        $this->tresPlanes();
        $this->tallerCon('Mono Branding', $this->pro());
        $pantalla = $this->pantalla(ListaDePlanes::class);

        DB::enableQueryLog();
        $pantalla->call('$refresh');
        $consultas = count(DB::getQueryLog());

        foreach (range(1, 8) as $i) {
            $plan = $this->plan("extra-{$i}", ['nombre' => "Plan extra {$i}", 'precio_mensual_centavos' => 1_000 * $i, 'precio_anual_centavos' => 10_000 * $i, 'orden' => 10 + $i]);
            $this->tallerCon("Taller extra {$i}", $plan);
        }

        DB::flushQueryLog();
        $pantalla->call('$refresh');

        $this->assertSame($consultas, count(DB::getQueryLog()));
    }
}
