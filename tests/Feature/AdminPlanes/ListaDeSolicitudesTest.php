<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeSolicitud;
use App\Enums\EstadoSuscripcion;
use App\Livewire\Admin\Planes\ListaDeSuscripciones;
use App\Models\Comunicacion\Notificacion;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Plataforma\Planes\ConfirmacionDeSolicitudes;
use App\Services\Plataforma\Planes\ConsultaDeSuscripciones;
use App\Services\Plataforma\Planes\ResumenDePlanes;
use App\Services\Plataforma\Planes\SolicitudesDePlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;

/**
 * Planes → Suscripciones: las solicitudes de cambio de plan de los talleres se
 * ven en la tabla con «Pago pendiente», pero no son suscripciones en curso: no
 * entran en las cifras, los filtros por estado ni la pestaña. Se activan con
 * «Marcar pagada» o se rechazan con su motivo, solo con `admin.planes.gestionar`.
 */
class ListaDeSolicitudesTest extends PruebaDePlanes
{
    private Plan $pro;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->crearInterno();
        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->gratis();
        $this->pro = $this->pro();
    }

    /**
     * Un taller que pide Pro (anual por defecto); el ámbito vuelve al de la plataforma.
     */
    private function solicitud(string $nombre = 'Bordados Xela', string $ciclo = 'anual', ?Plan $desde = null, ?string $cupon = null): Suscripcion
    {
        $taller = $this->tallerConDueno($nombre, $desde);
        $dueno = $this->duenoDe($taller);

        $this->trabajarEn($taller, $dueno);
        $solicitud = app(SolicitudesDePlan::class)->solicitar($taller, $dueno, $this->pro->uuid, $ciclo, $cupon);

        // De vuelta con quien del equipo mira la pantalla.
        $this->actingAs($this->admin);
        $this->contexto()->usarPlataforma();

        return $solicitud;
    }

    private function lista(?Usuario $actor = null): Testable
    {
        return $this->pantalla(ListaDeSuscripciones::class, $actor ?? $this->admin);
    }

    public function test_la_solicitud_sale_en_la_tabla_como_pago_pendiente_con_lo_que_debe_pagar(): void
    {
        $this->solicitud();

        $this->lista()
            ->assertSee('Bordados Xela')
            ->assertSee('Crokis Pro · Taller')
            ->assertSee('Anual · Solicitud')
            ->assertSee('Pago pendiente')
            // Q 3,490.00 más el 12 % de IVA: lo que el taller tiene que depositar.
            ->assertSee('Q 3,908.80')
            ->assertSee('Pidió el 3 dic')
            ->assertSee('Revisar la solicitud de plan de Bordados Xela');
    }

    public function test_las_solicitudes_no_se_cuentan_como_suscripciones_en_curso(): void
    {
        $this->tallerCon('Mono Branding', $this->pro);
        $this->tallerCon('Uniformes del Sur', $this->pro, EstadoSuscripcion::Pendiente, ['proximo_cobro_el' => today()->subDays(2)]);
        $this->solicitud('Bordados Xela');
        $this->solicitud('Estampados Zacapa');

        $html = $this->lista()->html();

        // Cuatro talleres con suscripción vigente (dos de ellos con una solicitud): las cifras, los chips y la pestaña no cambian.
        $this->assertMatchesRegularExpression('/Todos\s*<span[^>]*>4<\/span>/u', $html);
        $this->assertMatchesRegularExpression('/Pago pendiente\s*<span[^>]*>1<\/span>/u', $html);
        $this->assertMatchesRegularExpression('/Por confirmar\s*<span[^>]*>2<\/span>/u', $html);
        $this->assertStringContainsString('De 4 talleres en total', $html);
        $this->assertStringContainsString('Suscripciones', $html);

        $conteos = app(ResumenDePlanes::class)->pestanas();
        $this->assertSame(4, $conteos['suscripciones']);

        $consulta = app(ConsultaDeSuscripciones::class);
        $this->assertSame(4, $consulta->total());
        $this->assertSame(4, $consulta->indicadores()['total']);
        $this->assertSame(1, $consulta->indicadores()['pendiente']);
        $this->assertSame(2, $consulta->totalDeSolicitudes());
    }

    public function test_el_ingreso_mensual_y_los_talleres_pagando_no_cuentan_la_solicitud(): void
    {
        $this->tallerCon('Mono Branding', $this->pro);
        $antes = app(ConsultaDeSuscripciones::class)->indicadores();

        $this->solicitud('Bordados Xela', 'mensual');
        $this->solicitud('Otro', 'anual', $this->pro);

        $despues = app(ConsultaDeSuscripciones::class)->indicadores();

        // Solo se suma el taller nuevo que ya estaba en Pro; las solicitudes no mueven nada.
        $this->assertSame($antes['ingresoMensual'] + 34_900, $despues['ingresoMensual']);
        $this->assertSame($antes['pagando'] + 1, $despues['pagando']);
    }

    public function test_sin_solicitudes_no_hay_filtro_por_confirmar_ni_aviso(): void
    {
        $this->tallerCon('Mono Branding', $this->pro);

        $this->lista()->assertDontSee('Por confirmar')->assertDontSee('esperan que confirmes');
    }

    public function test_el_filtro_por_confirmar_muestra_solo_solicitudes_y_los_estados_solo_suscripciones(): void
    {
        $this->tallerCon('Mono Branding', $this->pro);
        $this->tallerCon('Uniformes del Sur', $this->pro, EstadoSuscripcion::Pendiente, ['proximo_cobro_el' => today()->subDays(2)]);
        $this->solicitud('Bordados Xela');

        $this->lista()
            ->call('elegirEstado', 'solicitudes')
            ->assertSee('Bordados Xela')
            ->assertDontSee('Mono Branding')
            ->assertDontSee('Uniformes del Sur')
            ->call('elegirEstado', 'pendiente')
            ->assertSee('Uniformes del Sur')
            ->assertDontSee('Bordados Xela')
            ->call('elegirEstado', 'todos')
            ->assertSeeInOrder(['Bordados Xela', 'Mono Branding']);
    }

    public function test_el_plan_y_la_busqueda_tambien_filtran_las_solicitudes(): void
    {
        $this->solicitud('Bordados Xela');
        $this->solicitud('Estampados Zacapa');

        // Las dos solicitudes piden Pro; sus suscripciones de hoy (Gratis) también salen con la búsqueda.
        $this->lista()
            ->set('busqueda', 'zacapa')
            ->assertSee('Estampados Zacapa')
            ->assertDontSee('Bordados Xela')
            ->set('busqueda', '')
            ->set('plan', $this->gratis()->uuid)
            ->assertDontSee('Anual · Solicitud')
            ->set('plan', $this->pro->uuid)
            ->assertSee('Anual · Solicitud')
            ->assertSee('Bordados Xela')
            ->assertSee('Estampados Zacapa');
    }

    public function test_la_nota_de_abajo_avisa_cuantos_talleres_esperan_confirmacion(): void
    {
        $this->solicitud('Bordados Xela');
        $this->lista()->assertSee('1 taller pidió cambiar de plan y espera que confirmes su pago.');

        $this->solicitud('Estampados Zacapa');
        $this->lista()->assertSee('2 talleres pidieron cambiar de plan y esperan que confirmes su pago.');
    }

    public function test_no_aparece_la_solicitud_de_un_taller_eliminado_ni_las_ya_resueltas(): void
    {
        $eliminada = $this->solicitud('Taller Eliminado');
        $cancelada = $this->solicitud('Taller Cancelado');
        Taller::query()->findOrFail($eliminada->taller_id)->delete();
        $cancelada->forceFill(['solicitud_estado' => EstadoDeSolicitud::Cancelada])->save();

        $this->lista()->assertDontSee('Taller Eliminado')->assertDontSee('Anual · Solicitud')->assertDontSee('Por confirmar');
    }

    public function test_revisar_abre_la_ventana_con_lo_que_pidio_y_cuanto_debe_pagar(): void
    {
        $this->cupon('BIENVENIDA', ['limite_usos' => 5]);
        $solicitud = $this->solicitud(cupon: 'BIENVENIDA');

        $this->lista()
            ->call('gestionarSolicitud', $solicitud->uuid)
            ->assertSet('solicitando', $solicitud->uuid)
            ->assertSee('Solicitud de Bordados Xela')
            ->assertSee('Hoy tiene Gratis · Sin cobro.')
            ->assertSee('Plan que pidió')
            ->assertSee('Crokis Pro · Taller')
            ->assertSee('Ciclo de cobro')
            ->assertSee('BIENVENIDA')
            // 50 % menos sobre Q 3,490.00 es Q 1,745.00; más IVA (Q 209.40), Q 1,954.40.
            ->assertSee('Q 1,745.00')
            ->assertSee('Q 209.40')
            ->assertSee('Q 1,954.40')
            ->assertSee('Marcar pagada')
            ->assertSee('Rechazar solicitud')
            ->call('cerrarModal')
            ->assertSet('solicitando', null)
            ->assertDontSee('Solicitud de Bordados Xela');
    }

    public function test_marcar_pagada_activa_la_solicitud_y_la_tabla_la_muestra_como_vigente(): void
    {
        $solicitud = $this->solicitud();
        $taller = Taller::query()->findOrFail($solicitud->taller_id);

        $this->lista()
            ->call('gestionarSolicitud', $solicitud->uuid)
            ->call('activarSolicitud')
            ->assertHasNoErrors()
            ->assertSet('solicitando', null)
            ->assertSee('Activamos Crokis Pro · Taller para Bordados Xela')
            ->assertDontSee('Por confirmar')
            ->assertDontSee('Anual · Solicitud')
            ->assertSee('Al día');

        $this->assertSame($solicitud->id, $taller->suscripcionVigente()->firstOrFail()->id);
        $this->assertSame(EstadoSuscripcion::AlDia, $solicitud->refresh()->estado);
    }

    public function test_pulsar_dos_veces_marcar_pagada_no_activa_ni_consume_dos_veces(): void
    {
        $cupon = $this->cupon('BIENVENIDA', ['limite_usos' => 5]);
        $solicitud = $this->solicitud(cupon: 'BIENVENIDA');

        $pantalla = $this->lista()->call('gestionarSolicitud', $solicitud->uuid)->call('activarSolicitud');

        // La ventana ya se cerró; si otra pestaña intenta de nuevo, la solicitud ya no está abierta.
        $pantalla->call('activarSolicitud')->assertNotFound();
        $this->lista()->call('gestionarSolicitud', $solicitud->uuid)->assertNotFound();

        $this->assertSame(1, $cupon->refresh()->usos);
        $this->assertSame(1, Notificacion::query()->where('tipo', 'plan.solicitud_activada')->count());
    }

    public function test_si_otra_persona_resolvio_la_solicitud_la_ventana_se_cierra_con_un_aviso(): void
    {
        $solicitud = $this->solicitud();
        $pantalla = $this->lista()->call('gestionarSolicitud', $solicitud->uuid)->assertSee('Solicitud de Bordados Xela');

        // Mientras la ventana está abierta, otra persona del equipo la rechaza.
        app(ConfirmacionDeSolicitudes::class)->rechazar($solicitud, 'No llegó el pago', $this->crearInterno());

        $pantalla->call('$refresh')
            ->assertSet('solicitando', null)
            ->assertDontSee('Solicitud de Bordados Xela')
            ->assertSee('Esa solicitud ya no está abierta');
    }

    public function test_rechazar_pide_el_motivo_y_avisa_al_taller(): void
    {
        $solicitud = $this->solicitud();

        $this->lista()
            ->call('gestionarSolicitud', $solicitud->uuid)
            ->call('empezarRechazo')
            ->assertSet('rechazando', true)
            ->assertSee('Motivo del rechazo')
            ->call('rechazarSolicitud')
            ->assertHasErrors(['motivo'])
            ->assertSee('Contale al taller por qué')
            ->assertSet('solicitando', $solicitud->uuid)
            ->set('motivo', 'No recibimos el depósito')
            ->call('rechazarSolicitud')
            ->assertHasNoErrors()
            ->assertSet('solicitando', null)
            ->assertSee('Rechazaste la solicitud de Bordados Xela')
            ->assertDontSee('Por confirmar');

        $this->assertSame(EstadoDeSolicitud::Rechazada, $solicitud->refresh()->solicitud_estado);
        $this->assertSame('No recibimos el depósito', $solicitud->solicitud_motivo);
    }

    public function test_volver_del_rechazo_no_cierra_la_ventana(): void
    {
        $solicitud = $this->solicitud();

        $this->lista()
            ->call('gestionarSolicitud', $solicitud->uuid)
            ->call('empezarRechazo')
            ->set('motivo', 'Algo')
            ->call('volverDelRechazo')
            ->assertSet('rechazando', false)
            ->assertSet('motivo', '')
            ->assertSet('solicitando', $solicitud->uuid);
    }

    public function test_soporte_recibe_403_en_la_pantalla_aunque_llame_a_los_metodos_a_mano(): void
    {
        $solicitud = $this->solicitud();
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $this->lista($soporte)->assertForbidden();
        $this->entrarComo($soporte)->get('/admin/planes/suscripciones')->assertForbidden();

        $this->assertSame(EstadoDeSolicitud::Abierta, $solicitud->refresh()->solicitud_estado);
    }

    public function test_quien_puede_ver_pero_no_gestionar_no_ve_ni_usa_las_acciones(): void
    {
        $solicitud = $this->solicitud();
        $this->darPermisosASoporte('admin.inicio.ver', 'admin.planes.ver');
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $this->lista($soporte)
            ->assertSee('Bordados Xela')
            ->assertDontSee('Revisar la solicitud de plan de')
            ->call('gestionarSolicitud', $solicitud->uuid)->assertForbidden();

        foreach (['empezarRechazo', 'activarSolicitud', 'rechazarSolicitud'] as $accion) {
            $this->lista($soporte)->call($accion)->assertForbidden();
        }

        $this->assertSame(EstadoDeSolicitud::Abierta, $solicitud->refresh()->solicitud_estado);
        $this->assertFalse($solicitud->vigente);
    }

    public function test_el_uuid_de_una_suscripcion_vigente_no_abre_la_ventana_de_solicitud(): void
    {
        $vigente = $this->tallerCon('Mono Branding', $this->pro)->suscripcionVigente()->firstOrFail();

        $this->lista()->call('gestionarSolicitud', $vigente->uuid)->assertNotFound();
        $this->lista()->call('gestionarSolicitud', 'no-es-un-uuid')->assertNotFound();
    }

    public function test_el_numero_de_consultas_no_crece_con_la_cantidad_de_solicitudes(): void
    {
        $this->solicitud('Primero');
        $pantalla = $this->lista();

        DB::enableQueryLog();
        $pantalla->call('$refresh');
        $consultas = count(DB::getQueryLog());

        foreach (range(1, 6) as $i) {
            $this->solicitud("Taller {$i}");
        }

        DB::flushQueryLog();
        $pantalla->call('$refresh');

        $this->assertSame($consultas, count(DB::getQueryLog()));
    }
}
