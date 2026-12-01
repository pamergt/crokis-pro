<?php

namespace Tests\Feature\Admin;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Models\Seguridad\Usuario;
use App\Services\Plataforma\Dashboard\AltasPorMes;
use App\Services\Plataforma\Dashboard\CifrasDeSoporte;
use App\Services\Plataforma\Dashboard\CifrasDeTalleres;
use App\Services\Plataforma\Dashboard\InvitacionesPendientes;
use App\Services\Plataforma\Dashboard\PresentadorDeInicio;

/**
 * Los números del dashboard salen de la base real: cada indicador se prueba
 * con datos conocidos, incluidos los bordes (el límite de «con uso», el cambio
 * de mes en la hora de Guatemala, el inicio de la semana).
 */
class InicioCifrasTest extends PruebaDeInicio
{
    // --- Talleres ----------------------------------------------------------------

    public function test_los_talleres_se_cuentan_por_estado_y_por_uso_reciente(): void
    {
        $this->taller('Activo A', ['created_at' => '2026-09-02 10:00', 'ultima_actividad_at' => '-2 days']);
        // Justo hace 14 días: todavía cuenta como «con uso».
        $this->taller('Activo B', ['created_at' => '2026-05-10 10:00', 'ultima_actividad_at' => '-14 days']);
        $this->taller('Activo viejo', ['created_at' => '2026-03-01 10:00', 'ultima_actividad_at' => '-15 days']);
        $this->taller('Nunca entró', ['created_at' => '2026-03-01 10:00']);
        $this->pendiente('Pendiente', ['created_at' => '2026-09-01 00:30']);
        // El 31 de agosto a las 11:30 PM en Guatemala ya es septiembre en UTC, pero no en el taller.
        $this->taller('Suspendido', ['estado' => EstadoTaller::Suspendido, 'created_at' => '2026-08-31 23:30', 'ultima_actividad_at' => '-1 day']);
        $this->taller('Eliminado', ['created_at' => '2026-09-03 10:00', 'ultima_actividad_at' => 'now'])->delete();

        $cifras = app(CifrasDeTalleres::class)->calcular($this->ahora());

        $this->assertSame(6, $cifras->totales);
        $this->assertSame(2, $cifras->nuevosEsteMes);
        $this->assertSame(2, $cifras->activos);

        $this->pantalla($this->crearInterno())
            ->assertSee('6 talleres')
            ->assertSee('+2 este mes')
            ->assertSee('Con uso en los últimos 14 días');
    }

    public function test_cada_persona_cuenta_una_vez_y_solo_si_tiene_acceso_activo(): void
    {
        $mono = $this->taller('Mono Branding');
        $xela = $this->taller('Bordados Xela');
        $suspendido = $this->taller('Serigrafía La Ceiba', ['estado' => EstadoTaller::Suspendido]);
        $eliminado = $this->taller('Eliminado');

        $this->crearMiembro($mono, ClaveRol::Dueno, principal: true);
        $this->crearMiembro($mono, ClaveRol::Ventas);
        $this->crearMiembro($mono, ClaveRol::Operario, EstadoMembresia::Pendiente);
        $this->crearMiembro($mono, ClaveRol::Operario, EstadoMembresia::Desactivado);
        $this->crearMiembro($mono, ClaveRol::Operario, usuario: Usuario::factory()->desactivado()->create()->refresh());

        // Sofía está en dos talleres y cuenta una sola vez.
        $sofia = $this->crearMiembro($xela, ClaveRol::Dueno, principal: true);
        $this->crearMiembro($mono, ClaveRol::Gerente, usuario: $sofia);
        $this->crearMiembro($xela, ClaveRol::Ventas);

        // Un taller suspendido sigue teniendo a su gente.
        $this->crearMiembro($suspendido, ClaveRol::Dueno, principal: true);

        // El de un taller eliminado no cuenta.
        $this->crearMiembro($eliminado, ClaveRol::Dueno, principal: true);
        $eliminado->delete();

        $cifras = app(CifrasDeTalleres::class)->calcular($this->ahora());

        // Mono: dueño, ventas y Sofía · Xela: Sofía (ya contada) y ventas · La Ceiba: su dueño.
        $this->assertSame(5, $cifras->usuarios);
        $this->assertSame(3, $cifras->totales);

        $this->pantalla($this->crearInterno())->assertSee('En los 3 talleres');
    }

    // --- Altas por mes -----------------------------------------------------------

    public function test_las_altas_se_cortan_por_mes_en_la_hora_de_guatemala(): void
    {
        foreach ([
            'Fuera de la gráfica' => '2026-01-31 23:30',
            'Primero de febrero' => '2026-02-01 00:10',
            'Marzo uno' => '2026-03-15 10:00',
            'Marzo dos' => '2026-03-20 10:00',
            'Agosto uno' => '2026-08-10 10:00',
            'Agosto dos (31 por la noche)' => '2026-08-31 23:30',
            'Septiembre uno' => '2026-09-01 00:30',
            'Septiembre dos' => '2026-09-05 10:00',
            'Septiembre tres' => '2026-09-08 10:00',
        ] as $nombre => $alta) {
            $this->taller($nombre, ['created_at' => $alta]);
        }
        $this->taller('Eliminado de agosto', ['created_at' => '2026-08-15 10:00'])->delete();

        $serie = app(AltasPorMes::class)->calcular($this->ahora());

        $this->assertCount(8, $serie->meses);
        $this->assertSame('2026-02', $serie->meses[0]->mes->format('Y-m'));
        $this->assertSame('2026-09', $serie->actual()->mes->format('Y-m'));
        $this->assertSame([1, 2, 0, 0, 0, 0, 2, 3], array_map(fn ($mes) => $mes->altas, $serie->meses));
        $this->assertSame(8, $serie->acumulado());
        $this->assertSame(1, $serie->promedio());
        $this->assertSame('2026-09', $serie->mejor()->mes->format('Y-m'));
        $this->assertSame(50, $serie->variacion());

        $grafica = app(PresentadorDeInicio::class)->grafica($serie, $this->ahora());

        $this->assertSame('Últimos 8 meses · septiembre va por el día 9', $grafica['subtitulo']);
        $this->assertSame('3 en sep', $grafica['total']);
        $this->assertSame('+50%', $grafica['variacion']);
        $this->assertSame([33, 67, 6, 6, 6, 6, 67, 100], array_column($grafica['barras'], 'altura'));
        $this->assertSame('sep · 3', $grafica['pies'][1]['valor']);

        $this->pantalla($this->crearInterno())
            ->assertSee('Talleres nuevos por mes')
            ->assertSee('3 en sep')
            ->assertSee('+50%')
            ->assertSee('8 talleres')
            ->assertSee('sep · 3')
            ->assertSee('1 por mes');
    }

    public function test_la_variacion_no_se_calcula_contra_un_mes_sin_altas(): void
    {
        $this->taller('Solo septiembre', ['created_at' => '2026-09-02 10:00']);

        $serie = app(AltasPorMes::class)->calcular($this->ahora());

        $this->assertNull($serie->variacion());
        $this->assertSame('Nuevo', app(PresentadorDeInicio::class)->grafica($serie, $this->ahora())['variacion']);
    }

    // --- Invitaciones pendientes -----------------------------------------------------

    public function test_las_invitaciones_pendientes_se_cuentan_desde_el_ultimo_envio(): void
    {
        $vieja = $this->pendiente('Pendiente vieja', ['created_at' => '2026-08-15 10:00']);
        $dueno = $this->duenoPendiente($vieja);
        // Se reenvió: la espera cuenta desde el último envío, no desde el primero.
        $this->invitar($vieja, $dueno, '2026-08-20 10:00')->forceFill(['revocada_at' => '2026-08-30 09:00'])->save();
        $this->invitar($vieja, $dueno, '2026-08-30 09:00');

        // Siete días de calendario justos ya es espera larga; seis, no.
        $siete = $this->pendiente('Siete días');
        $this->invitar($siete, $this->duenoPendiente($siete), '2026-09-02 23:59');
        $seis = $this->pendiente('Seis días');
        $this->invitar($seis, $this->duenoPendiente($seis), '2026-09-03 00:01');

        $ayer = $this->pendiente('Invitada ayer');
        $this->invitar($ayer, $this->duenoPendiente($ayer), '2026-09-08 09:00');

        // Sin registro del envío: cuenta desde que se creó el taller, con el correo del taller.
        $this->pendiente('Sin registro de envío', ['created_at' => '2026-09-09 08:00', 'correo' => 'info@sinregistro.gt']);

        $hoy = $this->pendiente('Invitada hoy');
        $this->invitar($hoy, $this->duenoPendiente($hoy), '2026-09-09 14:00');

        // Ni los activos, ni los suspendidos, ni los eliminados esperan una invitación.
        $this->taller('Activo');
        $this->taller('Suspendido', ['estado' => EstadoTaller::Suspendido]);
        $this->pendiente('Eliminado')->delete();

        $resumen = app(InvitacionesPendientes::class)->consultar($this->ahora());

        $this->assertSame(6, $resumen->total);
        $this->assertSame(2, $resumen->conEsperaLarga);
        $this->assertCount(InvitacionesPendientes::LIMITE, $resumen->lista);

        // Los que más llevan esperando, primero; el sexto no cabe.
        $this->assertSame(
            ['Pendiente vieja', 'Siete días', 'Seis días', 'Invitada ayer', 'Sin registro de envío'],
            array_map(fn ($pendiente) => $pendiente->nombre, $resumen->lista),
        );
        $this->assertSame([10, 7, 6, 1, 0], array_map(fn ($pendiente) => $pendiente->dias, $resumen->lista));
        $this->assertSame([true, true, false, false, false], array_map(fn ($pendiente) => $pendiente->esperaLarga, $resumen->lista));
        $this->assertSame($dueno->correo, $resumen->lista[0]->correo);
        $this->assertSame('info@sinregistro.gt', $resumen->lista[4]->correo);
        $this->assertSame('PV', $resumen->lista[0]->iniciales);

        $this->pantalla($this->crearInterno())
            ->assertSee('6 esperan activación')
            ->assertSee('2 llevan más de una semana')
            ->assertSee('hace 10 días')
            ->assertSee('hace 1 día')
            ->assertSee('hoy')
            ->assertSee('info@sinregistro.gt');
    }

    public function test_sin_pendientes_la_tarjeta_lo_dice(): void
    {
        $this->taller('Mono Branding');

        $this->pantalla($this->crearInterno())
            ->assertSee('Ninguna espera activación')
            ->assertSee('Todos los talleres ya activaron su cuenta.');
    }

    // --- Soporte ---------------------------------------------------------------------

    public function test_los_tickets_de_todos_los_talleres_se_cuentan_y_se_dice_quien_espera(): void
    {
        $a = $this->taller('Taller A');
        $b = $this->taller('Taller B');
        $c = $this->taller('Taller C');
        $interno = $this->crearInterno();

        // Abiertos: dos sin respuesta hace más de un día, uno con respuesta y uno de hace 23 horas.
        $this->ticket($a, creado: '2026-09-07 15:00');
        $this->ticket($a, creado: '2026-09-08 09:00', atributos: ['primera_respuesta_at' => '2026-09-08 11:00']);
        $this->ticket($b, creado: '2026-09-08 03:00');
        $this->ticket($c, creado: '2026-09-08 16:00');

        // En proceso: uno sin asignar y uno asignado.
        $this->ticket($b, EstadoDeTicket::EnProgreso, '2026-09-06 15:00', ['primera_respuesta_at' => '2026-09-06 19:00']);
        $this->ticket($c, EstadoDeTicket::EnProgreso, '2026-09-04 15:00', ['asignado_a_id' => $interno->getKey()]);

        // Cerrados: dos esta semana (la semana empieza el lunes 7 a las 00:00) y uno la anterior.
        $this->ticket($c, EstadoDeTicket::Resuelto, '2026-09-05 10:00', ['resuelto_at' => '2026-09-08 10:00']);
        $this->ticket($c, EstadoDeTicket::Resuelto, '2026-09-05 10:00', ['resuelto_at' => '2026-09-07 00:00']);
        $this->ticket($c, EstadoDeTicket::Resuelto, '2026-09-01 10:00', ['resuelto_at' => '2026-09-04 10:00']);

        // Fuera del promedio: lo escribieron hace más de 30 días.
        $this->ticket($c, EstadoDeTicket::Resuelto, '2026-07-01 10:00', ['primera_respuesta_at' => '2026-07-05 14:00', 'resuelto_at' => '2026-07-06 10:00']);

        $cifras = app(CifrasDeSoporte::class)->calcular($this->ahora());

        $this->assertSame(10, $cifras->registrados);
        $this->assertSame(4, $cifras->abiertos);
        $this->assertSame(2, $cifras->enProceso);
        $this->assertSame(1, $cifras->enProcesoSinAsignar);
        $this->assertSame(2, $cifras->cerradosEstaSemana);
        $this->assertSame(2, $cifras->sinRespuesta);
        $this->assertSame(['Taller A', 'Taller B'], $cifras->talleresSinRespuesta);
        $this->assertFalse($cifras->hayMasTalleresSinRespuesta);
        // 2 h y 4 h de dos tickets de los últimos 30 días: 3 h.
        $this->assertSame(180, $cifras->respuestaPromedioMinutos);

        $this->pantalla($interno)
            ->assertSee('4 tickets abiertos')
            ->assertSee('2 sin respuesta desde ayer')
            ->assertSee('Cerrados esta semana')
            ->assertSee('1 sin asignar')
            ->assertSee('3 h')
            ->assertSee('Meta: menos de 6 h')
            ->assertSee('Los dos tickets sin respuesta son de Taller A y Taller B. Conviene contestarlos hoy.');
    }

    public function test_el_aviso_nombra_hasta_tres_talleres_y_dice_si_hay_mas(): void
    {
        foreach (['Uno', 'Dos', 'Tres', 'Cuatro'] as $indice => $nombre) {
            $this->ticket($this->taller("Taller {$nombre}"), creado: '2026-09-0'.(1 + $indice).' 10:00');
        }

        $cifras = app(CifrasDeSoporte::class)->calcular($this->ahora());

        $this->assertSame(['Taller Uno', 'Taller Dos', 'Taller Tres'], $cifras->talleresSinRespuesta);
        $this->assertTrue($cifras->hayMasTalleresSinRespuesta);
        $this->assertSame(
            'Los 4 tickets sin respuesta son de Taller Uno, Taller Dos, Taller Tres y otros. Conviene contestarlos hoy.',
            app(PresentadorDeInicio::class)->notaDeSoporte($cifras),
        );
    }

    public function test_el_aviso_de_soporte_cambia_segun_lo_que_haya(): void
    {
        $presentador = app(PresentadorDeInicio::class);
        $calcular = fn () => app(CifrasDeSoporte::class)->calcular($this->ahora());

        $this->assertStringContainsString('Todavía no llegó ningún ticket', $presentador->notaDeSoporte($calcular()));

        $taller = $this->taller('Taller A');
        $this->ticket($taller, creado: '2026-09-08 09:00', atributos: ['primera_respuesta_at' => '2026-09-08 10:00']);

        $this->assertStringContainsString('Ningún ticket lleva más de un día esperando respuesta', $presentador->notaDeSoporte($calcular()));

        $this->ticket($taller, creado: '2026-09-07 09:00');

        $this->assertSame(
            'El ticket sin respuesta es de Taller A. Conviene contestarlo hoy.',
            $presentador->notaDeSoporte($calcular()),
        );
    }

    public function test_el_tono_de_los_indicadores_solo_alerta_si_hay_algo_que_atender(): void
    {
        $this->taller('Mono Branding');

        $sinAlertas = $this->pantalla($this->crearInterno());
        $sinAlertas->assertDontSee('bg-[#FFFAF8] border-coral-borde text-coral-fuerte gap-2', false);
        $sinAlertas->assertDontSee('bg-[#FFFDF8] border-ambar-borde text-ambar-fuerte gap-2', false);

        $dueno = $this->pendiente('Pendiente');
        $this->invitar($dueno, $this->duenoPendiente($dueno), '-2 days');
        $this->ticket($this->taller('Con ticket'));

        $this->pantalla($this->crearInterno())
            ->assertSee('bg-[#FFFAF8] border-coral-borde text-coral-fuerte hover:', false)
            ->assertSee('bg-[#FFFDF8] border-ambar-borde text-ambar-fuerte hover:', false);
    }
}
