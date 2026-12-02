<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Enums\EstadoSuscripcion;
use App\Livewire\Taller\Catalogo;
use App\Livewire\Taller\Clientes\Nuevo as ClienteNuevo;
use App\Livewire\Taller\Configuracion\Plan as SeccionPlan;
use App\Livewire\Taller\FinanzasPago;
use App\Livewire\Taller\InventarioNuevo;
use App\Livewire\Taller\Pedidos\Crear as PedidoNuevo;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use App\Services\Plataforma\Planes\GestorDeSuscripciones;
use App\Services\Plataforma\Planes\MoraDelTaller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Feature\AdminPlanes\PruebaDePlanes;

/**
 * La mora y el modo de solo lectura: siete días de gracia con un aviso y,
 * pasada la gracia, el taller se consulta pero no se modifica. Se aplica en
 * un solo lugar (`Gate::before`), por permisos, así que acá se prueba que las
 * escrituras de los módulos responden 403, que la lectura, la facturación y la
 * ayuda siguen funcionando, y que pagar levanta la mora. El cobro vence el
 * martes 1 de diciembre de 2026: la gracia termina el 8 y el 9 ya es solo lectura.
 */
class SoloLecturaPorMoraTest extends PruebaDePlanes
{
    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gratis();
        $this->pro = $this->pro();
        $this->en('2026-12-09 10:00:00');
    }

    /**
     * Cambia la fecha «de hoy» y descarta lo que la mora ya había calculado en esta prueba.
     */
    private function en(string $momento, string $zona = 'America/Guatemala'): void
    {
        Carbon::setTestNow(Carbon::parse($momento, $zona));
        app(MoraDelTaller::class)->olvidar();
    }

    /**
     * Un taller en Pro con el pago de renovación pendiente desde el 1 de diciembre.
     *
     * @return array{0: Taller, 1: Usuario}
     */
    private function tallerEnMora(string $nombre = 'Bordados Xela', string $venceEl = '2026-12-01'): array
    {
        $taller = $this->tallerConDueno($nombre, $this->pro);
        $taller->suscripcionVigente()->update(['estado' => 'pendiente', 'proximo_cobro_el' => $venceEl]);

        return [$taller->refresh(), $this->duenoDe($taller)];
    }

    /**
     * Las rutas GET sin parámetros del workspace cuyo permiso modifica datos: [uri => permiso].
     *
     * @return array<string, string>
     */
    private function rutasDeEscritura(): array
    {
        $rutas = [];

        foreach (Route::getRoutes() as $ruta) {
            if (! str_starts_with((string) $ruta->getName(), 'taller.') || ! in_array('GET', $ruta->methods(), true) || str_contains($ruta->uri(), '{')) {
                continue;
            }

            foreach ($ruta->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'can:') && MoraDelTaller::esDeEscritura(substr($middleware, 4))) {
                    $rutas[$ruta->uri()] = substr($middleware, 4);
                }
            }
        }

        return $rutas;
    }

    // --- Cuándo hay mora ---------------------------------------------------------------

    public function test_los_dias_de_gracia_se_cuentan_desde_el_dia_del_cobro(): void
    {
        [$taller] = $this->tallerEnMora();
        $moras = app(MoraDelTaller::class);

        $casos = [
            '2026-12-01 23:00:00' => [null, false],   // el día del cobro todavía no es mora
            '2026-12-02 00:01:00' => [1, false],      // primer día de mora: aviso
            '2026-12-08 23:59:00' => [7, false],      // séptimo día: todavía se puede editar
            '2026-12-09 00:00:00' => [8, true],       // pasada la gracia: solo lectura
            '2026-12-30 12:00:00' => [29, true],
        ];

        foreach ($casos as $momento => [$dias, $soloLectura]) {
            $this->en($momento);
            $mora = $moras->de($taller);

            $this->assertSame($dias, $mora?->dias, $momento);
            $this->assertSame($soloLectura, $mora?->soloLectura ?? false, $momento);
        }

        $this->en('2026-12-02 10:00:00');
        $mora = $moras->de($taller);
        $this->assertSame('Crokis Pro · Taller', $mora->plan);
        $this->assertSame('2026-12-01', $mora->vencioEl->toDateString());
        $this->assertSame('2026-12-08', $mora->limiteDeGracia->toDateString());
    }

    public function test_el_borde_se_cuenta_con_la_fecha_del_taller_no_con_la_del_servidor(): void
    {
        [$taller] = $this->tallerEnMora();
        $moras = app(MoraDelTaller::class);

        // 03:00 UTC del 9 de diciembre son las 9:00 PM del 8 en Guatemala: todavía es el séptimo día.
        $this->en('2026-12-09 03:00:00', 'UTC');
        $this->assertFalse($moras->de($taller)->soloLectura);

        // 06:00 UTC son las 12:00 AM del 9 en Guatemala: ya es el octavo.
        $this->en('2026-12-09 06:00:00', 'UTC');
        $this->assertTrue($moras->de($taller)->soloLectura);

        // Un taller con otra zona cuenta con su propio día.
        $taller->forceFill(['zona_horaria' => 'Asia/Tokyo'])->save();
        $this->en('2026-12-08 16:00:00', 'UTC');
        $this->assertTrue($moras->de($taller->refresh())->soloLectura);
    }

    public function test_no_hay_mora_si_la_suscripcion_esta_al_dia_es_gratis_esta_cancelada_o_es_cortesia(): void
    {
        $moras = app(MoraDelTaller::class);

        $alDia = $this->tallerConDueno('Al día', $this->pro);
        $alDia->suscripcionVigente()->update(['proximo_cobro_el' => '2026-12-01']);

        $gratis = $this->tallerConDueno('Gratis', $this->gratis());
        $gratis->suscripcionVigente()->update(['estado' => 'pendiente', 'proximo_cobro_el' => '2026-12-01']);

        $cancelada = $this->tallerConDueno('Cancelada', $this->pro);
        $cancelada->suscripcionVigente()->update(['estado' => 'cancelada', 'proximo_cobro_el' => '2026-12-01']);

        $cortesia = $this->tallerConDueno('Cortesía', $this->pro, 'sin_cobro');
        $cortesia->suscripcionVigente()->update(['estado' => 'pendiente', 'proximo_cobro_el' => '2026-12-01']);

        $enPrueba = $this->tallerConDueno('En prueba', $this->pro);
        $enPrueba->suscripcionVigente()->update(['ciclo' => 'prueba', 'estado' => 'pendiente', 'proximo_cobro_el' => '2026-12-01']);

        $anterior = $this->tallerConDueno('Con historial', $this->pro);
        $this->suscribir($anterior, $this->pro, EstadoSuscripcion::Pendiente, ['vigente' => false, 'proximo_cobro_el' => '2026-12-01']);

        foreach ([$alDia, $gratis, $cancelada, $cortesia, $enPrueba, $anterior] as $taller) {
            $this->assertNull($moras->de($taller), $taller->nombre);
        }
    }

    public function test_la_mora_de_un_taller_no_toca_a_otro(): void
    {
        [$moroso, $dueno] = $this->tallerEnMora('Moroso');
        $sano = $this->tallerConDueno('Sano', $this->pro);
        $duenoSano = $this->duenoDe($sano);

        $this->trabajarEn($moroso, $dueno);
        $this->assertFalse(Gate::allows('pedidos.gestionar'));

        $this->contexto()->usarPlataforma();
        $this->trabajarEn($sano, $duenoSano);
        $this->assertTrue(Gate::allows('pedidos.gestionar'));
    }

    // --- La regla, por permisos --------------------------------------------------------

    public function test_pasada_la_gracia_se_niegan_las_habilidades_que_modifican_y_quedan_libres_lectura_facturacion_y_ayuda(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->trabajarEn($taller, $dueno);

        $escritura = [
            'pedidos.gestionar', 'pedidos.cambiar_estado', 'entregas.gestionar', 'produccion.programar', 'produccion.avanzar_tareas',
            'catalogo.gestionar', 'maquinas.gestionar', 'inventario.gestionar', 'clientes.gestionar', 'finanzas.gestionar',
            'taller.editar', 'usuarios.gestionar',
        ];
        $libres = [
            'inicio.ver', 'pedidos.ver', 'pedidos.ver_asignados', 'pedidos.ver_precios', 'produccion.ver', 'catalogo.ver', 'maquinas.ver',
            'inventario.ver', 'clientes.ver', 'finanzas.ver', 'finanzas.ver_propias', 'reportes.ver', 'configuracion.ver', 'usuarios.ver',
            'facturacion.ver', 'facturacion.gestionar', 'ayuda.ver',
        ];

        foreach ($escritura as $habilidad) {
            $this->assertFalse(Gate::allows($habilidad), "{$habilidad} debería negarse");
            $this->assertTrue(MoraDelTaller::esDeEscritura($habilidad), $habilidad);
        }

        foreach ($libres as $habilidad) {
            $this->assertTrue(Gate::allows($habilidad), "{$habilidad} debería seguir permitida");
            $this->assertFalse(MoraDelTaller::esDeEscritura($habilidad), $habilidad);
        }

        // Todos los permisos de escritura del catálogo están en la lista que se prueba.
        $catalogo = array_keys(config('permisos.permisos.taller'));
        $this->assertEqualsCanonicalizing($escritura, array_values(array_filter($catalogo, MoraDelTaller::esDeEscritura(...))));
    }

    public function test_durante_la_gracia_todo_funciona_y_solo_hay_aviso(): void
    {
        $this->en('2026-12-08 10:00:00');
        [$taller, $dueno] = $this->tallerEnMora();
        $this->trabajarEn($taller, $dueno);

        $this->assertTrue(Gate::allows('pedidos.gestionar'));
        $this->assertTrue(Gate::allows('finanzas.gestionar'));
        $this->entrarComo($dueno, $taller)->get('/pedidos/crear')->assertOk();
    }

    public function test_las_habilidades_del_panel_interno_y_las_que_no_son_permisos_no_se_bloquean(): void
    {
        $this->assertFalse(MoraDelTaller::esDeEscritura('admin.planes.gestionar'));
        $this->assertFalse(MoraDelTaller::esDeEscritura('update'));
        $this->assertFalse(MoraDelTaller::esDeEscritura('viewAny'));
        $this->assertFalse(MoraDelTaller::esDeEscritura('facturacion.gestionar'));
        $this->assertFalse(MoraDelTaller::esDeEscritura('ayuda.gestionar'));

        [$taller] = $this->tallerEnMora();
        $interno = $this->crearInterno();
        $this->actingAs($interno);
        $this->contexto()->usarPlataforma();

        $this->assertTrue(Gate::allows('admin.planes.gestionar'));
        $this->assertTrue(Gate::allows('admin.talleres.gestionar'));
        $this->assertNotNull(app(MoraDelTaller::class)->de($taller)->dias);
    }

    public function test_el_calculo_se_hace_una_vez_por_peticion_con_una_sola_consulta(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->trabajarEn($taller, $dueno);

        DB::enableQueryLog();

        foreach (['pedidos.gestionar', 'clientes.gestionar', 'inventario.gestionar', 'taller.editar', 'finanzas.gestionar', 'pedidos.gestionar'] as $habilidad) {
            Gate::allows($habilidad);
        }
        // Las que no modifican ni siquiera consultan.
        Gate::allows('pedidos.ver');
        Gate::allows('facturacion.ver');

        $consultas = collect(DB::getQueryLog())->filter(fn (array $consulta): bool => str_contains($consulta['query'], 'plataforma"."suscripciones'));
        DB::disableQueryLog();

        $this->assertCount(1, $consultas);
    }

    // --- Las escrituras de los módulos responden 403 -----------------------------------

    public function test_todas_las_rutas_de_escritura_de_pedidos_clientes_catalogo_inventario_y_maquinas_responden_403(): void
    {
        $rutas = $this->rutasDeEscritura();

        foreach (['pedidos/crear', 'clientes/nuevo', 'catalogo/servicios/nuevo', 'inventario/nuevo', 'maquinas/equipo/nueva'] as $uri) {
            $this->assertArrayHasKey($uri, $rutas, "Falta la ruta {$uri}: ¿cambió su nombre o su permiso?");
        }

        [$taller, $dueno] = $this->tallerEnMora();

        foreach (array_keys($rutas) as $uri) {
            $this->entrarComo($dueno, $taller)->get('/'.$uri)->assertForbidden();
        }

        // Al día, esas mismas rutas funcionan.
        $this->en('2026-12-01 10:00:00');
        $this->contexto()->usarPlataforma();
        $taller->suscripcionVigente()->update(['estado' => 'al_dia']);
        app(MoraDelTaller::class)->olvidar();

        foreach (array_keys($rutas) as $uri) {
            $respuesta = $this->entrarComo($dueno, $taller)->get('/'.$uri);
            $this->assertNotSame(403, $respuesta->getStatusCode(), "/{$uri} no debería ser 403 con el taller al día");
        }
    }

    public function test_las_pantallas_de_escritura_y_sus_acciones_de_livewire_responden_403_en_pedidos_clientes_inventario_y_finanzas(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->trabajarEn($taller, $dueno);

        foreach ([PedidoNuevo::class, ClienteNuevo::class, InventarioNuevo::class, FinanzasPago::class] as $componente) {
            Livewire::test($componente)->assertForbidden();
        }

        // Una acción de escritura dentro de una pantalla que sí se puede consultar.
        Livewire::withoutLazyLoading()->test(Catalogo::class)->assertOk()->call('alternarActivo', fake()->uuid())->assertForbidden();

        // Al día, las mismas pantallas se abren.
        $taller->suscripcionVigente()->update(['estado' => 'al_dia']);
        app(MoraDelTaller::class)->olvidar();

        foreach ([ClienteNuevo::class, InventarioNuevo::class] as $componente) {
            Livewire::test($componente)->assertOk();
        }
    }

    public function test_el_gerente_y_los_demas_roles_tambien_quedan_en_solo_lectura(): void
    {
        [$taller] = $this->tallerEnMora();
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);
        $ventas = $this->crearMiembro($taller, ClaveRol::Ventas);

        $this->entrarComo($gerente, $taller)->get('/pedidos/crear')->assertForbidden();
        $this->entrarComo($gerente, $taller)->get('/pedidos')->assertOk();
        $this->entrarComo($ventas, $taller)->get('/clientes/nuevo')->assertForbidden();
        $this->entrarComo($ventas, $taller)->get('/clientes')->assertOk();
    }

    // --- Lo que sigue funcionando ------------------------------------------------------

    public function test_se_puede_consultar_y_pedir_ayuda(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->entrarComo($dueno, $taller);

        $this->get('/pedidos')->assertOk();
        $this->get('/clientes')->assertOk();
        $this->get('/catalogo')->assertOk();
        $this->get('/inventario')->assertOk();
        $this->get('/finanzas')->assertOk();
        $this->get('/ayuda')->assertOk();
        $this->get('/mi-cuenta')->assertOk();
        $this->get('/configuracion/plan')->assertOk();
    }

    public function test_se_puede_regularizar_el_plan_desde_plan_y_facturacion(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $multi = $this->multi();
        $multi->forceFill(['visible' => true])->save();
        $this->trabajarEn($taller, $dueno);

        Livewire::test(SeccionPlan::class)
            ->call('abrirCambio')
            ->assertOk()
            ->assertSet('modal', 'cambiar')
            ->set('planElegido', $multi->uuid)
            ->call('confirmarCambio')
            ->assertSee('Solicitud en revisión');

        $this->assertSame(1, Suscripcion::query()->solicitudesAbiertas()->count());
    }

    public function test_la_tarjeta_del_plan_dice_cuando_vencio_o_vence_el_pago_en_vez_de_cuando_se_renueva(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->trabajarEn($taller, $dueno);

        Livewire::test(SeccionPlan::class)->assertSee('Pago pendiente')->assertSee('Su pago venció el 1 de diciembre de 2026.')->assertDontSee('Se renueva el');

        $this->en('2026-12-01 10:00:00');
        Livewire::test(SeccionPlan::class)->assertSee('Su pago vence el 1 de diciembre de 2026.');

        $this->contexto()->usarPlataforma();
        $taller->suscripcionVigente()->update(['estado' => 'al_dia']);
        $this->trabajarEn($taller, $dueno);
        Livewire::test(SeccionPlan::class)->assertSee('Se renueva el 1 de diciembre de 2026.');
    }

    public function test_el_banner_de_la_gracia_avisa_a_quien_ve_la_facturacion_y_no_al_resto(): void
    {
        $this->en('2026-12-05 10:00:00');
        [$taller, $dueno] = $this->tallerEnMora();
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);

        $this->entrarComo($dueno, $taller)->get('/pedidos')
            ->assertSee('Tu pago de Crokis Pro · Taller venció el 1 de diciembre de 2026.')
            ->assertSee('Regularizalo para no perder la edición de tu taller.')
            ->assertSee('Ver mi plan')
            ->assertDontSee('solo lectura');

        // Mientras hay gracia, quien no ve la facturación no recibe ningún aviso.
        $this->entrarComo($gerente, $taller)->get('/pedidos')
            ->assertDontSee('Tu pago de')
            ->assertDontSee('Solo lectura');
    }

    public function test_pasada_la_gracia_el_banner_lo_dice_y_el_resto_del_equipo_se_entera_de_que_es_solo_lectura(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $ventas = $this->crearMiembro($taller, ClaveRol::Ventas);

        $this->entrarComo($dueno, $taller)->get('/pedidos')
            ->assertSee('Tu pago de Crokis Pro · Taller venció el 1 de diciembre de 2026.')
            ->assertSee('Tu taller está en solo lectura: regularizalo para volver a editar.')
            ->assertSee('Ver mi plan');

        $this->entrarComo($ventas, $taller)->get('/pedidos')
            ->assertSee('Tu taller está en solo lectura mientras se regulariza un pago de la suscripción.')
            ->assertDontSee('Tu pago de')
            ->assertDontSee('Ver mi plan');
    }

    public function test_un_taller_al_dia_no_ve_ningun_aviso(): void
    {
        $taller = $this->tallerConDueno('Al día', $this->pro);

        $this->entrarComo($this->duenoDe($taller), $taller)->get('/pedidos')
            ->assertOk()
            ->assertDontSee('Tu pago de')
            ->assertDontSee('solo lectura');
    }

    // --- Pantalla de pago en el Inicio -------------------------------------------------

    public function test_el_dueno_ve_la_pantalla_de_pago_al_entrar_al_inicio_y_seguir_consultando_la_pospone_en_la_sesion(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();

        $this->entrarComo($dueno, $taller)->get('/')
            ->assertOk()
            ->assertSee('Tenés un pago pendiente')
            ->assertSee('Ver mi plan')
            ->assertSee('Seguir consultando');

        $this->post(route('taller.pago_vencido.posponer'))->assertRedirect(route('taller.inicio'));

        $this->get('/')->assertOk()->assertDontSee('Tenés un pago pendiente');
    }

    public function test_la_pantalla_de_pago_solo_sale_pasada_la_gracia_y_solo_al_dueno(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);

        $this->entrarComo($gerente, $taller)->get('/')->assertOk()->assertDontSee('Tenés un pago pendiente');
        $this->entrarComo($gerente, $taller)->post(route('taller.pago_vencido.posponer'))->assertForbidden();

        $this->en('2026-12-08 10:00:00');
        $this->entrarComo($dueno, $taller)->get('/')->assertOk()->assertDontSee('Tenés un pago pendiente');
    }

    // --- Impersonación -----------------------------------------------------------------

    public function test_quien_del_equipo_de_crokis_entra_como_el_taller_hereda_el_solo_lectura(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        app(GestorSesiones::class)->emitirImpersonacion($dueno, $this->crearInterno(ClaveRol::Soporte), $taller->getKey(), 'Ayudar con el pago', request(), 60);
        $cookie = collect(Cookie::getQueuedCookies())->first(fn ($cookie): bool => $cookie->getName() === 'crokis_sesion');
        $this->app['auth']->forgetGuards();

        $dentro = fn () => $this->withCookie('crokis_sesion', $cookie->getValue());

        $dentro()->get('/pedidos/crear')->assertForbidden();
        $dentro()->get('/pedidos')->assertOk()->assertSee('Modo soporte')->assertSee('solo lectura');
        $dentro()->get('/configuracion/plan')->assertOk();
    }

    // --- Levantar la mora --------------------------------------------------------------

    public function test_al_confirmar_el_pago_se_levanta_la_mora_y_el_taller_vuelve_a_editar(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->contexto()->usarPlataforma();
        $suscripcion = Suscripcion::query()->where('taller_id', $taller->getKey())->vigentes()->sole();
        Factura::query()->create([
            'taller_id' => $taller->getKey(), 'suscripcion_id' => $suscripcion->getKey(), 'fecha' => '2026-12-01',
            'concepto' => 'Crokis Pro · Taller — renovación del plan mensual', 'subtotal_centavos' => 34_900, 'iva_centavos' => 4_188,
            'total_centavos' => 39_088, 'estado' => 'pendiente',
        ]);

        $this->entrarComo($dueno, $taller)->get('/pedidos/crear')->assertForbidden();

        $this->contexto()->usarPlataforma();
        app(GestorDeSuscripciones::class)->marcarPagada($suscripcion, $this->crearInterno());

        $this->entrarComo($dueno, $taller);
        $this->get('/pedidos/crear')->assertOk();
        $this->get('/')->assertOk()->assertDontSee('Tenés un pago pendiente');
        $this->get('/pedidos')->assertDontSee('Tu pago de')->assertDontSee('solo lectura');
        $this->assertSame('pagada', Factura::query()->where('taller_id', $taller->getKey())->sole()->estado);
    }

    public function test_la_mora_se_levanta_aunque_el_estado_cambie_dentro_de_la_misma_peticion(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->trabajarEn($taller, $dueno);
        $this->assertFalse(Gate::allows('pedidos.gestionar'));

        // Un cambio con el modelo descarta lo calculado.
        $suscripcion = Suscripcion::query()->where('taller_id', $taller->getKey())->vigentes()->sole();
        $suscripcion->forceFill(['estado' => EstadoSuscripcion::AlDia])->save();

        $this->assertTrue(Gate::allows('pedidos.gestionar'));
    }
}
