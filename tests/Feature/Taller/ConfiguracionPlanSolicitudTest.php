<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeSolicitud;
use App\Livewire\Taller\Configuracion\Plan as SeccionPlan;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use App\Services\Plataforma\Planes\SolicitudesDePlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\AdminPlanes\PruebaDePlanes;

/**
 * Configuración → Plan: el Dueño solicita cambiar de plan y Crokis confirma el
 * pago a mano. Acá se prueba la pantalla: quién puede, la ventana con su
 * resumen y su cupón, la solicitud en revisión y la baja al plan Gratis.
 */
class ConfiguracionPlanSolicitudTest extends PruebaDePlanes
{
    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->gratis();
        $this->pro = $this->pro();
    }

    /**
     * El Dueño de un taller (en Gratis o en Pro) mirando Configuración → Plan.
     *
     * @return array{0: Testable, 1: Taller, 2: Usuario}
     */
    private function pantalla_del_dueno(?Plan $plan = null, string $nombre = 'Bordados Xela'): array
    {
        $taller = $this->tallerConDueno($nombre, $plan);
        $dueno = $this->duenoDe($taller);

        $this->trabajarEn($taller, $dueno);

        return [Livewire::test(SeccionPlan::class), $taller, $dueno];
    }

    /**
     * Que la pantalla muestre estos textos, en este orden (sobre el HTML ya dibujado, sin etiquetas).
     *
     * @param  list<string>  $textos
     */
    private function assertVeEnOrden(Testable $pantalla, array $textos): void
    {
        $visible = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($pantalla->html()))) ?? '';
        $desde = 0;

        foreach ($textos as $texto) {
            $posicion = mb_strpos($visible, $texto, $desde);
            $this->assertNotFalse($posicion, "No aparece «{$texto}» después de lo anterior.");
            $desde = $posicion + mb_strlen($texto);
        }
    }

    private function conCupon(Testable $pantalla, string $codigo): Testable
    {
        return $pantalla->set('cupon', $codigo)->call('aplicarCupon');
    }

    // --- Quién puede -----------------------------------------------------------------

    public function test_solo_el_dueno_entra_a_plan_y_facturacion_y_los_demas_roles_reciben_403(): void
    {
        $taller = $this->tallerConDueno('Bordados Xela');

        foreach ([ClaveRol::Gerente, ClaveRol::Ventas, ClaveRol::Operario] as $rol) {
            $persona = $this->crearMiembro($taller, $rol);

            $this->entrarComo($persona, $taller)->get('/configuracion/plan')->assertForbidden();

            $this->trabajarEn($taller, $persona);
            Livewire::test(SeccionPlan::class)->assertForbidden();
        }

        $this->entrarComo($this->duenoDe($taller), $taller)->get('/configuracion/plan')->assertOk()->assertSee('Ver planes de pago');
    }

    public function test_cada_accion_valida_su_permiso_aunque_se_llame_a_mano(): void
    {
        $taller = $this->tallerConDueno('Bordados Xela', $this->pro);
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);

        // Ver sin gestionar: el permiso de ver no alcanza para pedir cambios.
        Rol::porClave(ClaveRol::Gerente)->sincronizarPermisos(Permiso::query()->where('clave', 'facturacion.ver')->pluck('id')->all());
        $this->trabajarEn($taller, $gerente);

        Livewire::test(SeccionPlan::class)
            ->assertOk()
            ->assertSeeHtml('title="Solo quien administra la facturación puede cambiar el plan"')
            ->assertDontSeeHtml('wire:click="cancelarSolicitud"');

        foreach (['abrirCambio', 'aplicarCupon', 'quitarCupon', 'confirmarCambio', 'cancelarSolicitud'] as $accion) {
            Livewire::test(SeccionPlan::class)->call($accion)->assertForbidden();
        }

        $this->assertSame(0, Suscripcion::query()->solicitudesAbiertas()->count());
    }

    // --- La ventana -------------------------------------------------------------------

    public function test_desde_gratis_la_ventana_ofrece_solo_planes_de_pago_visibles_con_su_resumen(): void
    {
        $this->multi();
        [$pantalla] = $this->pantalla_del_dueno();

        $pantalla
            ->call('abrirCambio')
            ->assertSet('modal', 'cambiar')
            ->assertSet('planElegido', $this->pro->uuid)
            ->assertSet('cicloElegido', 'mensual')
            ->assertSee('Cambiar de plan')
            ->assertSee('Tu plan actual sigue igual hasta que Crokis confirme tu pago.')
            ->assertSee('Crokis Pro · Taller')
            ->assertSee('Pedidos y usuarios ilimitados, producción, inventario y reportes.')
            ->assertDontSee('Crokis Pro · Multitaller')
            ->assertDontSeeHtml('Tu plan actual</span>')
            ->assertSee('Q 349 por mes')
            ->assertSee('Q 3,490 por año')
            ->assertSee('Ahorrás Q 698 al año')
            ->assertSee('Solicitar cambio')
            ->assertDontSee('Pasar al plan Gratis');

        // Q 349.00 + IVA del 12 % (Q 41.88) = Q 390.88.
        $this->assertVeEnOrden($pantalla, ['Crokis Pro · Taller · Mensual', 'Q 349.00', 'IVA (12 %)', 'Q 41.88', 'Total del primer cobro', 'Q 390.88']);
    }

    public function test_el_ciclo_anual_recalcula_el_resumen(): void
    {
        [$pantalla] = $this->pantalla_del_dueno();

        $pantalla->call('abrirCambio')->set('cicloElegido', 'anual');

        $this->assertVeEnOrden($pantalla, ['Crokis Pro · Taller · Anual', 'Q 3,490.00', 'IVA (12 %)', 'Q 418.80', 'Q 3,908.80']);
    }

    public function test_el_plan_vigente_aparece_marcado_y_su_ciclo_no_se_puede_pedir_de_nuevo(): void
    {
        [$pantalla] = $this->pantalla_del_dueno($this->pro, 'Con Pro mensual');

        $pantalla->call('abrirCambio')
            // Ya tiene Pro mensual: la ventana arranca en Pro anual.
            ->assertSet('planElegido', $this->pro->uuid)
            ->assertSet('cicloElegido', 'anual')
            ->assertSee('Tu plan actual')
            ->assertSee('Ciclo actual')
            ->assertSet('cicloElegido', 'anual')
            ->set('cicloElegido', 'mensual')
            ->assertSee('Ya tenés ese plan con ese ciclo de cobro. Elegí otro.')
            ->call('confirmarCambio')
            ->assertSee('Ya tenés ese plan con ese ciclo de cobro.');

        $this->assertSame(0, Suscripcion::query()->solicitudesAbiertas()->count());
    }

    public function test_desde_un_plan_de_pago_se_ofrece_tambien_gratis_y_cancelar_lo_deja_elegido(): void
    {
        [$pantalla] = $this->pantalla_del_dueno($this->pro);

        $pantalla->call('abrirCambio')->assertSee('Hasta 20 pedidos por mes y 2 usuarios.')->assertSeeHtml('tabular-nums">Sin costo</span>')->assertSet('planElegido', $this->pro->uuid);

        $pantalla->call('cerrarCambio')
            ->call('abrirCambio', true)
            ->assertSet('planElegido', $this->gratis()->uuid)
            ->assertSee('Pasás al plan Gratis hoy')
            ->assertSee('Pasar al plan Gratis')
            ->assertDontSee('Total del primer cobro');
    }

    public function test_con_la_oferta_solo_gratis_la_ventana_no_ofrece_planes_de_pago(): void
    {
        $this->soloGratis();
        [$pantalla] = $this->pantalla_del_dueno();

        $pantalla->call('abrirCambio')
            ->assertSee('Por ahora no hay planes de pago')
            ->assertDontSee('Crokis Pro · Taller')
            ->assertDontSee('Total del primer cobro');
    }

    // --- Cupón ------------------------------------------------------------------------

    public function test_un_cupon_valido_se_aplica_y_baja_el_total(): void
    {
        $this->cupon('BIENVENIDA', ['valor' => 20]);
        [$pantalla] = $this->pantalla_del_dueno();

        $pantalla->call('abrirCambio');
        $this->conCupon($pantalla, ' bienvenida ')
            ->assertHasNoErrors()
            ->assertSet('cuponAplicado', 'BIENVENIDA')
            ->assertSee('aplicado: 20 % de descuento.');

        // 20 % menos sobre Q 349.00 es Q 279.20 (−Q 69.80); IVA Q 33.50; total Q 312.70.
        $this->assertVeEnOrden($pantalla, ['Cupón BIENVENIDA', '− Q 69.80', 'IVA (12 %)', 'Q 33.50', 'Q 312.70']);

        $pantalla->call('quitarCupon')
            ->assertSet('cuponAplicado', null)
            ->assertSee('Q 390.88')
            ->assertDontSee('aplicado: 20 %');
    }

    public function test_cada_cupon_que_no_sirve_dice_por_que_en_la_ventana(): void
    {
        $this->cupon('PAUSADO', ['activo' => false]);
        $this->cupon('VENCIDO', ['valido_desde' => '2026-10-01', 'valido_hasta' => '2026-11-30']);
        $this->cupon('AGOTADO', ['limite_usos' => 2, 'usos' => 2]);
        $this->cupon('DELMULTI', plan: $this->multi());
        [$pantalla] = $this->pantalla_del_dueno();
        $pantalla->call('abrirCambio');

        $casos = [
            '' => 'Escribí el código del cupón.',
            'NOEXISTE' => 'Ese cupón no existe. Revisá que esté bien escrito.',
            'PAUSADO' => 'Ese cupón no está activo.',
            'VENCIDO' => 'Ese cupón venció el 30 de noviembre de 2026.',
            'AGOTADO' => 'Ese cupón ya no tiene usos disponibles.',
            'DELMULTI' => 'Ese cupón no aplica al plan Crokis Pro · Taller.',
        ];

        foreach ($casos as $codigo => $mensaje) {
            $this->conCupon($pantalla, $codigo)->assertHasErrors(['cupon'])->assertSet('cuponAplicado', null)->assertSee($mensaje);
        }
    }

    public function test_un_cupon_aplicado_que_no_vale_para_el_plan_elegido_frena_la_solicitud(): void
    {
        $this->plan('basico', ['nombre' => 'Crokis Básico', 'precio_mensual_centavos' => 14_900, 'precio_anual_centavos' => 149_000, 'orden' => 3]);
        $this->cupon('SOLOPRO', plan: $this->pro);
        [$pantalla] = $this->pantalla_del_dueno();
        $basico = Plan::query()->where('clave', 'basico')->firstOrFail();

        $pantalla->call('abrirCambio');
        $this->conCupon($pantalla, 'SOLOPRO')->assertSet('cuponAplicado', 'SOLOPRO');

        $pantalla->set('planElegido', $basico->uuid)
            ->assertSee('Ese cupón no aplica al plan Crokis Básico')
            ->call('confirmarCambio')
            ->assertHasErrors(['cupon']);

        $this->assertSame(0, Suscripcion::query()->solicitudesAbiertas()->count());
    }

    // --- Solicitar --------------------------------------------------------------------

    public function test_confirmar_crea_la_solicitud_y_la_pantalla_muestra_el_aviso_en_revision(): void
    {
        $this->cupon('BIENVENIDA', ['valor' => 20]);
        [$pantalla, $taller] = $this->pantalla_del_dueno();

        $pantalla->call('abrirCambio')->set('cicloElegido', 'anual');
        $this->conCupon($pantalla, 'BIENVENIDA')
            ->call('confirmarCambio')
            ->assertHasNoErrors()
            ->assertSet('modal', null)
            ->assertSee('Solicitud en revisión')
            ->assertSee('Pediste pasar a')
            ->assertSee('Crokis Pro · Taller')
            ->assertSee('ciclo anual, con el cupón BIENVENIDA')
            // Q 3,490.00 − 20 % = Q 2,792.00 + IVA Q 335.04 = Q 3,127.04.
            ->assertSee('Q 3,127.04')
            ->assertSee('La pediste el 3 de diciembre de 2026')
            ->assertSee('Seguís con tu plan actual hasta que el equipo de Crokis confirme tu pago')
            ->assertSee('Cancelar solicitud')
            // El plan vigente sigue siendo el de antes.
            ->assertSee('Plan gratis')
            ->assertSeeHtml('wire:click="abrirCambio"');

        // La factura pendiente ya está en el historial.
        $this->assertVeEnOrden($pantalla, ['Historial de facturas', '3 dic 2026', 'Crokis Pro · Taller — plan anual', 'Q 3,127.04', 'Pendiente']);

        $solicitud = Suscripcion::query()->solicitudesAbiertas()->sole();
        $this->assertSame($taller->id, $solicitud->taller_id);
        $this->assertSame('anual', $solicitud->ciclo);
        $this->assertFalse($solicitud->vigente);
    }

    public function test_con_una_solicitud_abierta_no_se_deja_pedir_otra(): void
    {
        [$pantalla] = $this->pantalla_del_dueno();
        $pantalla->call('abrirCambio')->call('confirmarCambio')->assertSee('Solicitud en revisión');

        $pantalla
            ->assertSeeHtml('title="Ya tenés una solicitud en revisión. Cancelala o esperá a que Crokis la confirme."')
            ->call('abrirCambio')
            ->assertSet('modal', null)
            ->assertSee('Ya tenés una solicitud en revisión. Cancelala o esperá a que Crokis la confirme.');

        // Aunque alguien arme la llamada a mano, el servidor la frena.
        $pantalla->set('planElegido', $this->pro->uuid)->set('cicloElegido', 'anual')->call('confirmarCambio')
            ->assertSee('Ya tenés una solicitud en revisión.');

        $this->assertSame(1, Suscripcion::query()->solicitudesAbiertas()->count());
        $this->assertSame(1, Factura::query()->count());
    }

    public function test_el_monto_no_viene_del_navegador_y_lo_bloqueado_no_se_puede_tocar(): void
    {
        [$pantalla, $taller] = $this->pantalla_del_dueno();
        $this->cupon('BIENVENIDA');

        // El cupón «aplicado» y el estado de la ventana son de solo lectura para el navegador.
        $pantalla->call('abrirCambio');

        foreach (['cuponAplicado' => 'BIENVENIDA', 'modal' => 'cambiar', 'aviso' => 'hola', 'confirmacion' => 'hola'] as $propiedad => $valor) {
            try {
                $pantalla->set($propiedad, $valor);
                $this->fail("«{$propiedad}» no debería poder cambiarse desde el navegador.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }

        // Lo editable (plan, ciclo, cupón escrito) solo elige: el total sale del servidor con el plan y el ciclo.
        $pantalla->set('planElegido', $this->pro->uuid)->set('cicloElegido', 'anual')->call('confirmarCambio');

        $factura = Factura::query()->sole();
        $this->assertSame([349_000, 41_880, 390_880], [$factura->subtotal_centavos, $factura->iva_centavos, $factura->total_centavos]);
        $this->assertNull(Suscripcion::query()->solicitudesAbiertas()->sole()->cupon_id, 'Sin cupón aplicado no hay descuento.');
    }

    public function test_un_plan_que_no_se_ofrece_no_se_puede_pedir_aunque_se_arme_a_mano(): void
    {
        $oculto = $this->multi();
        [$pantalla] = $this->pantalla_del_dueno();

        foreach ([$oculto->uuid, $this->gratis()->uuid, 'no-es-un-uuid', ''] as $uuid) {
            $pantalla->set('planElegido', $uuid)->call('confirmarCambio')->assertHasErrors(['planElegido']);
        }

        $this->assertSame(0, Suscripcion::query()->solicitudesAbiertas()->count());
    }

    public function test_el_taller_cancela_su_solicitud_y_su_plan_sigue_igual(): void
    {
        [$pantalla, $taller] = $this->pantalla_del_dueno($this->pro, 'Con Pro mensual');
        $vigente = $taller->suscripcionVigente()->firstOrFail();

        $pantalla->call('abrirCambio')->call('confirmarCambio')->assertSee('Solicitud en revisión');
        $pantalla->call('cancelarSolicitud')
            ->assertSee('Cancelaste tu solicitud. Tu plan sigue igual.')
            ->assertDontSee('Solicitud en revisión')
            ->assertDontSeeHtml('wire:click="cancelarSolicitud"')
            ->assertSee('Anulada');

        $this->assertTrue($vigente->refresh()->vigente);
        $this->assertSame(EstadoDeSolicitud::Cancelada, Suscripcion::query()->where('solicitud_estado', 'cancelada')->sole()->solicitud_estado);

        // Y puede pedir otra.
        $pantalla->call('abrirCambio')->assertSet('modal', 'cambiar');
    }

    public function test_dentro_de_una_sesion_de_entrar_como_el_taller_no_se_pide_ni_se_cancela(): void
    {
        [$pantalla, $taller, $dueno] = $this->pantalla_del_dueno($this->pro, 'Con Pro mensual');
        $pantalla->call('abrirCambio')->call('confirmarCambio')->assertSee('Solicitud en revisión');

        // La petición siguiente lleva una sesión de impersonación: quien del equipo está detrás es Soporte.
        app(GestorSesiones::class)->emitirImpersonacion($dueno, $this->crearInterno(ClaveRol::Soporte), $taller->id, 'Ayudar con el plan', request(), 60);
        $cookie = collect(Cookie::getQueuedCookies())->first(fn ($cookie): bool => $cookie->getName() === 'crokis_sesion');
        $this->trabajarEn($taller, $dueno);
        $dentro = Livewire::withCookie('crokis_sesion', $cookie->getValue())->test(SeccionPlan::class);

        $dentro->call('cancelarSolicitud')->assertSee('No se puede hacer mientras estás dentro del taller como soporte de Crokis.');
        $this->assertSame(1, Suscripcion::query()->solicitudesAbiertas()->count());

        $this->contexto()->usarPlataforma();
        Suscripcion::query()->solicitudesAbiertas()->delete();
        $this->trabajarEn($taller, $dueno);

        Livewire::withCookie('crokis_sesion', $cookie->getValue())->test(SeccionPlan::class)
            ->call('abrirCambio')
            ->call('confirmarCambio')
            ->assertSee('No se puede hacer mientras estás dentro del taller como soporte de Crokis.')
            ->assertSet('modal', 'cambiar');
        $this->assertSame(0, Suscripcion::query()->solicitudesAbiertas()->count());
    }

    // --- Bajar a Gratis -----------------------------------------------------------------

    public function test_cancelar_la_suscripcion_pasa_al_plan_gratis_si_lo_que_usa_cabe(): void
    {
        [$pantalla, $taller] = $this->pantalla_del_dueno($this->pro, 'Con Pro mensual');

        $pantalla->call('abrirCambio', true)
            ->assertSee('Pasás al plan Gratis hoy')
            ->call('confirmarCambio')
            ->assertHasNoErrors()
            ->assertSet('modal', null)
            ->assertSee('Tu taller pasó al plan Gratis.')
            ->assertSee('Plan gratis')
            ->assertSee('Ver planes de pago')
            ->assertDontSee('Cancelar suscripción');

        $this->assertSame($this->gratis()->id, $taller->suscripcionVigente()->firstOrFail()->plan_id);
    }

    public function test_si_no_cabe_en_gratis_la_ventana_dice_que_reducir_y_el_servidor_lo_frena(): void
    {
        [$pantalla, $taller] = $this->pantalla_del_dueno($this->pro, 'Con Pro mensual');
        foreach ([ClaveRol::Ventas, ClaveRol::Gerente, ClaveRol::Operario, ClaveRol::Ventas] as $rol) {
            $this->crearMiembro($taller, $rol);
        }
        $this->crearMaquinas($taller, 5);

        $pantalla->call('abrirCambio', true)
            ->assertSee('Todavía no cabés en el plan Gratis')
            ->assertSee('Tenés 5 usuarios y el plan Gratis permite 2.')
            ->assertSee('Tenés 5 máquinas y el plan Gratis permite 3.')
            ->assertDontSee('Pasás al plan Gratis hoy')
            ->assertSeeHtml('disabled')
            // Aunque el botón estuviera activo, el servidor repite la regla.
            ->call('confirmarCambio')
            ->assertSee('Tenés 5 usuarios y el plan Gratis permite 2.')
            ->assertSet('modal', 'cambiar');

        $this->assertSame($this->pro->id, $taller->suscripcionVigente()->firstOrFail()->plan_id);
    }

    public function test_un_taller_en_gratis_no_ve_la_opcion_gratis_ni_puede_bajar_a_mano(): void
    {
        [$pantalla] = $this->pantalla_del_dueno();

        $pantalla->call('abrirCambio')->assertDontSeeHtml('tabular-nums">Sin costo</span>');

        // Armar la llamada con el uuid de Gratis tampoco crea una solicitud.
        $pantalla->set('planElegido', $this->gratis()->uuid)->call('confirmarCambio')->assertHasErrors(['planElegido']);
        $this->assertSame(0, Suscripcion::query()->solicitudesAbiertas()->count());
    }

    // --- Aislamiento --------------------------------------------------------------------

    public function test_un_taller_no_ve_ni_cancela_la_solicitud_de_otro(): void
    {
        $ajeno = $this->tallerConDueno('Ajeno');
        $propio = $this->tallerConDueno('Propio');

        $this->trabajarEn($ajeno, $this->duenoDe($ajeno));
        app(SolicitudesDePlan::class)->solicitar($ajeno, $this->duenoDe($ajeno), $this->pro->uuid, 'anual', null);

        $this->trabajarEn($propio, $this->duenoDe($propio));
        $pantalla = Livewire::test(SeccionPlan::class);

        $pantalla
            ->assertDontSee('Solicitud en revisión')
            ->assertDontSee('Q 3,908.80')
            ->assertDontSee('Crokis Pro · Taller')
            ->call('cancelarSolicitud')
            ->assertSee('No tenés ninguna solicitud en revisión.');

        $this->contexto()->usarPlataforma();
        $this->assertSame(1, Suscripcion::query()->solicitudesAbiertas()->count(), 'La solicitud del otro taller sigue abierta.');
    }

    public function test_los_avisos_y_las_tarjetas_siguen_deshabilitados_con_el_texto_del_flujo_real(): void
    {
        [$pantalla] = $this->pantalla_del_dueno();

        $pantalla->assertSee('Todavía no hay tarjeta guardada.')
            ->assertSee('El pago de tu plan se confirma con el equipo de Crokis después de tu solicitud.')
            ->assertSeeHtml('title="El pago se confirma con el equipo de Crokis después de tu solicitud"');
    }
}
