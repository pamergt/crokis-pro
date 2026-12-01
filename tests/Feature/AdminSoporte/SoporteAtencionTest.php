<?php

namespace Tests\Feature\AdminSoporte;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Enums\EstadoUsuario;
use App\Enums\OrigenDeMensaje;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\Notificacion;
use App\Models\Comunicacion\PlantillaCorreo;
use App\Models\Comunicacion\PreferenciaNotificacion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\Ticket;
use App\Notifications\Soporte\RespuestaDeSoporte;
use App\Services\Auditoria\Bitacora;
use App\Services\Soporte\AtencionDeTickets;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Lo que el equipo hace con un ticket: responder, resolver, cambiar el estado
 * y asignar, con sus reglas, su bitácora y los avisos al taller. Fechas
 * fijas: martes 1 de diciembre de 2026, 10:00.
 */
class SoporteAtencionTest extends PruebaDeSoporte
{
    private Taller $taller;

    private Usuario $autor;

    private Usuario $agente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
        Notification::fake();

        $this->taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $this->autor = $this->duenoDe($this->taller);
        $this->agente = $this->crearInterno(ClaveRol::Soporte);
    }

    // --- Responder -----------------------------------------------------------

    public function test_responder_agrega_el_mensaje_pasa_a_en_progreso_y_queda_a_nombre_de_quien_responde(): void
    {
        $ticket = $this->ticketDelTaller();

        $this->detalle($this->agente, $ticket)
            ->set('borrador', '  Ya lo estamos revisando.  ')
            ->call('responder', false)
            ->assertHasNoErrors()
            ->assertSet('borrador', '')
            ->assertSee('Ya lo estamos revisando.')
            ->assertSee('2 mensajes');

        $ticket->refresh();
        $this->assertSame(EstadoDeTicket::EnProgreso, $ticket->estado);
        $this->assertSame($this->agente->getKey(), $ticket->asignado_a_id);
        $this->assertEquals(now(), $ticket->primera_respuesta_at);
        $this->assertNull($ticket->resuelto_at);

        $mensaje = $ticket->mensajes()->get()->last();
        $this->assertSame(OrigenDeMensaje::Crokis, $mensaje->origen);
        $this->assertSame($this->agente->getKey(), $mensaje->autor_id);
        $this->assertSame($this->taller->getKey(), $mensaje->taller_id);
        $this->assertSame('Ya lo estamos revisando.', $mensaje->texto);
    }

    public function test_responder_no_le_quita_el_ticket_a_quien_ya_lo_atiende_ni_repite_la_primera_respuesta(): void
    {
        $otro = $this->crearInterno();
        $ticket = $this->ticketDelTaller(['asignado_a_id' => $otro->getKey()]);

        $this->detalle($this->agente, $ticket)->set('borrador', 'Primera')->call('responder', false);
        $primera = $ticket->refresh()->primera_respuesta_at;

        $this->travel(2)->hours();
        $this->detalle($this->agente, $ticket)->set('borrador', 'Segunda')->call('responder', false);

        $ticket->refresh();
        $this->assertSame($otro->getKey(), $ticket->asignado_a_id);
        $this->assertEquals($primera, $ticket->primera_respuesta_at);
        $this->assertSame(3, $ticket->mensajes()->count());
    }

    public function test_responder_y_resolver_deja_el_ticket_resuelto(): void
    {
        $ticket = $this->ticketDelTaller();

        $this->detalle($this->agente, $ticket)
            ->set('borrador', 'Ya quedó corregido.')
            ->call('responder', true)
            ->assertSet('borrador', '');

        $ticket->refresh();
        $this->assertSame(EstadoDeTicket::Resuelto, $ticket->estado);
        $this->assertEquals(now(), $ticket->resuelto_at);
        $this->assertEquals(now(), $ticket->primera_respuesta_at);
        $this->assertSame($this->agente->getKey(), $ticket->asignado_a_id);
    }

    public function test_responder_a_un_ticket_resuelto_sin_resolverlo_lo_reabre_en_progreso(): void
    {
        $ticket = $this->ticketDelTaller(['estado' => EstadoDeTicket::Resuelto, 'resuelto_at' => now()->subDay()]);

        $this->detalle($this->agente, $ticket)->set('borrador', 'Una cosa más.')->call('responder', false);

        $ticket->refresh();
        $this->assertSame(EstadoDeTicket::EnProgreso, $ticket->estado);
        $this->assertNull($ticket->resuelto_at);
    }

    public function test_una_respuesta_vacia_o_muy_larga_no_se_envia(): void
    {
        $ticket = $this->ticketDelTaller();
        $pantalla = $this->detalle($this->agente, $ticket);

        $pantalla->set('borrador', "  \n  ")->call('responder', false)
            ->assertHasErrors('respuesta')
            ->assertSee('Escribí la respuesta antes de enviarla.');

        $pantalla->set('borrador', str_repeat('a', AtencionDeTickets::LARGO_MAXIMO_DE_LA_RESPUESTA + 1))->call('responder', true)
            ->assertHasErrors('respuesta')
            ->assertSee('La respuesta no puede tener más de 5000 caracteres.');

        $ticket->refresh();
        $this->assertSame(EstadoDeTicket::Abierto, $ticket->estado);
        $this->assertNull($ticket->asignado_a_id);
        $this->assertSame(1, $ticket->mensajes()->count());
        Notification::assertNothingSent();
    }

    public function test_responder_deja_la_bitacora_del_equipo_interno_con_el_taller_del_ticket(): void
    {
        $ticket = $this->ticketDelTaller();

        $this->detalle($this->agente, $ticket)->set('borrador', 'Respuesta')->call('responder', true);

        $registro = RegistroAuditoria::query()->where('evento', AtencionDeTickets::EVENTO_RESPONDIDO)->sole();
        $this->assertSame(Bitacora::CATEGORIA_INTERNO, $registro->categoria);
        $this->assertSame($this->agente->getKey(), $registro->usuario_id);
        $this->assertSame($this->taller->getKey(), $registro->taller_id);
        $this->assertSame($ticket->getKey(), $registro->sujeto_id);
        $this->assertStringContainsString($ticket->numeroVisible(), $registro->descripcion);
        $this->assertSame('abierto', $registro->datos['estado_antes']);
        $this->assertSame('resuelto', $registro->datos['estado_despues']);
        // El texto de la respuesta no se copia a la bitácora.
        $this->assertStringNotContainsString('Respuesta', json_encode($registro->datos));
    }

    // --- Avisos al taller ----------------------------------------------------

    public function test_al_responder_le_llega_el_correo_y_el_aviso_de_la_campana_a_quien_escribio(): void
    {
        $ticket = $this->ticketDelTaller();
        $otraPersona = $this->crearMiembro($this->taller, ClaveRol::Gerente);

        $this->detalle($this->agente, $ticket)->set('borrador', 'Respuesta')->call('responder', false);

        // Sin plantilla activa, sale el texto de siempre.
        Notification::assertSentTo($this->autor, RespuestaDeSoporte::class, function (RespuestaDeSoporte $aviso) use ($ticket): bool {
            $correo = $aviso->toMail($this->autor);

            return $correo->subject === "Respondimos tu consulta #{$ticket->numero}"
                && in_array("Respondimos tu consulta #{$ticket->numero}. Podés seguir la conversación desde tu panel.", $correo->introLines, true)
                && $aviso->claveDeCorreo() === 'soporte'
                && $aviso->tallerDeCorreo() === $this->taller->getKey();
        });
        Notification::assertSentToTimes($this->autor, RespuestaDeSoporte::class, 1);
        Notification::assertNotSentTo($otraPersona, RespuestaDeSoporte::class);

        $campana = Notificacion::query()->where('usuario_id', $this->autor->getKey())->sole();
        $this->assertSame('soporte.respuesta', $campana->tipo);
        $this->assertSame("Respondimos tu consulta #{$ticket->numero}", $campana->titulo);
        $this->assertSame(route('taller.ayuda'), $campana->url);
        $this->assertSame($this->taller->getKey(), $campana->taller_id);
        $this->assertSame($ticket->uuid, $campana->datos['ticket']);
        $this->assertSame(0, Notificacion::query()->where('usuario_id', $otraPersona->getKey())->count());
    }

    public function test_el_correo_usa_la_plantilla_soporte_cuando_esta_activa(): void
    {
        PlantillaCorreo::query()->create([
            'clave' => 'soporte',
            'nombre' => 'Respuesta de soporte',
            'asunto' => 'Te contestamos la consulta #{ticket}',
            'cuerpo' => 'Hola {nombre}, esto fue lo que respondimos: {respuesta}',
            'variables' => ['{nombre}', '{ticket}', '{respuesta}'],
            'critico' => false,
            'activo' => true,
        ]);
        $this->autor->forceFill(['nombre' => 'Paolo López'])->save();
        $ticket = $this->ticketDelTaller();

        $this->detalle($this->agente, $ticket)->set('borrador', 'Ya quedó listo.')->call('responder', false);

        Notification::assertSentTo($this->autor, RespuestaDeSoporte::class, function (RespuestaDeSoporte $aviso) use ($ticket): bool {
            $correo = $aviso->toMail($this->autor->refresh());

            return $correo->subject === "Te contestamos la consulta #{$ticket->numero}"
                && $correo->greeting === 'Hola Paolo,'
                && str_starts_with($correo->introLines[0], 'Esto fue lo que respondimos: Ya quedó');
        });
    }

    public function test_la_campana_respeta_la_preferencia_pero_el_correo_siempre_sale(): void
    {
        $ticket = $this->ticketDelTaller();
        PreferenciaNotificacion::query()->create([
            'usuario_id' => $this->autor->getKey(),
            'aviso' => AtencionDeTickets::AVISO_RESPUESTA,
            'en_app' => false,
            'por_correo' => false,
        ]);

        $this->detalle($this->agente, $ticket)->set('borrador', 'Respuesta')->call('responder', false);

        $this->assertSame(0, Notificacion::query()->where('usuario_id', $this->autor->getKey())->count());
        Notification::assertSentTo($this->autor, RespuestaDeSoporte::class);
    }

    public function test_a_una_cuenta_desactivada_no_se_le_manda_correo(): void
    {
        $ticket = $this->ticketDelTaller();
        $this->autor->forceFill(['estado' => EstadoUsuario::Desactivado])->save();

        $this->detalle($this->agente, $ticket)->set('borrador', 'Respuesta')->call('responder', false);

        Notification::assertNothingSent();
        $this->assertSame(1, $ticket->mensajes()->where('origen', OrigenDeMensaje::Crokis)->count());
    }

    public function test_si_el_aviso_falla_la_respuesta_queda_guardada_y_el_correo_sale(): void
    {
        $ticket = $this->ticketDelTaller();
        Notificacion::creating(static fn () => throw new RuntimeException('Sin conexión'));

        try {
            $this->detalle($this->agente, $ticket)->set('borrador', 'Respuesta')->call('responder', false)->assertOk();
        } finally {
            Notificacion::flushEventListeners();
        }

        $this->assertSame(1, $ticket->mensajes()->where('origen', OrigenDeMensaje::Crokis)->count());
        $this->assertSame(0, Notificacion::query()->where('usuario_id', $this->autor->getKey())->count());
        Notification::assertSentTo($this->autor, RespuestaDeSoporte::class);
    }

    // --- Cambiar el estado ---------------------------------------------------

    public function test_cambiar_el_estado_a_resuelto_fija_cuando_y_reabrir_lo_borra(): void
    {
        $ticket = $this->ticketDelTaller();
        $pantalla = $this->detalle($this->agente, $ticket);

        $pantalla->call('cambiarEstado', 'resuelto');
        $ticket->refresh();
        $this->assertSame(EstadoDeTicket::Resuelto, $ticket->estado);
        $this->assertEquals(now(), $ticket->resuelto_at);

        $this->travel(1)->hours();
        $this->detalle($this->agente, $ticket)->call('cambiarEstado', 'abierto');
        $ticket->refresh();
        $this->assertSame(EstadoDeTicket::Abierto, $ticket->estado);
        $this->assertNull($ticket->resuelto_at);

        $this->detalle($this->agente, $ticket)->call('cambiarEstado', 'en_progreso');
        $this->assertSame(EstadoDeTicket::EnProgreso, $ticket->refresh()->estado);
    }

    public function test_cambiar_el_estado_queda_en_la_bitacora_y_repetirlo_no_hace_nada(): void
    {
        $ticket = $this->ticketDelTaller();

        $this->detalle($this->agente, $ticket)->call('cambiarEstado', 'en_progreso');
        $this->detalle($this->agente, $ticket)->call('cambiarEstado', 'en_progreso');

        $registro = RegistroAuditoria::query()->where('evento', AtencionDeTickets::EVENTO_ESTADO)->sole();
        $this->assertSame(Bitacora::CATEGORIA_INTERNO, $registro->categoria);
        $this->assertSame($this->taller->getKey(), $registro->taller_id);
        $this->assertEquals(['numero' => $ticket->numero, 'antes' => 'abierto', 'despues' => 'en_progreso'], $registro->datos);
        $this->assertStringContainsString('de Abierto a En progreso', $registro->descripcion);
    }

    public function test_un_estado_que_no_existe_se_rechaza_con_un_aviso_y_no_cambia_nada(): void
    {
        $ticket = $this->ticketDelTaller();

        $this->detalle($this->agente, $ticket)
            ->call('cambiarEstado', 'cerrado')
            ->assertSee('Ese estado no existe.');

        $this->assertSame(EstadoDeTicket::Abierto, $ticket->refresh()->estado);
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', AtencionDeTickets::EVENTO_ESTADO)->count());
    }

    // --- Asignar -------------------------------------------------------------

    public function test_asignar_el_ticket_a_alguien_que_atiende_y_dejarlo_sin_asignar(): void
    {
        $ana = Usuario::factory()->interno()->create(['nombre' => 'Ana Ruano']);
        $ticket = $this->ticketDelTaller();

        $this->detalle($this->agente, $ticket)->call('asignar', $ana->uuid)->assertSee('Ana Ruano');
        $this->assertSame($ana->getKey(), $ticket->refresh()->asignado_a_id);

        $this->detalle($this->agente, $ticket)->call('asignar', '');
        $this->assertNull($ticket->refresh()->asignado_a_id);

        $registros = RegistroAuditoria::query()->where('evento', AtencionDeTickets::EVENTO_ASIGNADO)->oldest('id')->get();
        $this->assertCount(2, $registros);
        $this->assertStringContainsString('a Ana Ruano', $registros[0]->descripcion);
        $this->assertSame(Bitacora::CATEGORIA_INTERNO, $registros[0]->categoria);
        $this->assertSame($this->taller->getKey(), $registros[0]->taller_id);
        $this->assertStringContainsString('Dejó sin asignar', $registros[1]->descripcion);
    }

    public function test_asignar_a_la_misma_persona_no_deja_otra_entrada_en_la_bitacora(): void
    {
        $ticket = $this->ticketDelTaller(['asignado_a_id' => $this->agente->getKey()]);

        $this->detalle($this->agente, $ticket)->call('asignar', $this->agente->uuid);

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', AtencionDeTickets::EVENTO_ASIGNADO)->count());
    }

    public function test_solo_se_asigna_a_cuentas_internas_activas_que_pueden_atender(): void
    {
        $ticket = $this->ticketDelTaller();
        $desactivado = Usuario::factory()->interno(ClaveRol::Soporte)->desactivado()->create();
        $pendiente = Usuario::factory()->interno(ClaveRol::Soporte)->pendiente()->create();
        $deTaller = $this->crearMiembro($this->taller, ClaveRol::Gerente);

        $this->darPermisosASoporte('admin.soporte.ver');
        $soloVe = $this->crearInterno(ClaveRol::Soporte);

        foreach ([$desactivado->uuid, $pendiente->uuid, $deTaller->uuid, $soloVe->uuid, '8c4b0a1e-0000-4000-8000-000000000000', 'no-es-un-uuid'] as $intento) {
            $this->detalle($this->crearInterno(), $ticket)
                ->call('asignar', $intento)
                ->assertSee('Esa persona no puede atender tickets.');
        }

        $this->assertNull($ticket->refresh()->asignado_a_id);
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', AtencionDeTickets::EVENTO_ASIGNADO)->count());
    }

    // --- Aislamiento ---------------------------------------------------------

    public function test_actuar_sobre_un_ticket_no_toca_los_de_otros_talleres(): void
    {
        $otroTaller = $this->crearTaller(['nombre' => 'Uniformes del Sur']);
        $ticket = $this->ticketDelTaller();
        $ajeno = $this->ticket($otroTaller);

        $this->detalle($this->agente, $ticket)->set('borrador', 'Respuesta')->call('responder', true);
        $this->detalle($this->agente, $ticket)->call('asignar', $this->agente->uuid);

        $ajeno->refresh();
        $this->assertSame(EstadoDeTicket::Abierto, $ajeno->estado);
        $this->assertNull($ajeno->asignado_a_id);
        $this->assertSame(0, $ajeno->mensajes()->count());
        $this->assertSame(0, Notificacion::query()->where('usuario_id', $this->duenoDe($otroTaller)->getKey())->count());
    }

    public function test_actuar_sobre_un_ticket_que_ya_no_existe_es_un_404(): void
    {
        $uuid = $this->ticketDelTaller()->uuid;
        Ticket::query()->where('uuid', $uuid)->delete();

        // Una petición lo traduce a 404 (ver SoporteAccesoTest); acá, la excepción que lo origina.
        foreach ([
            fn () => app(AtencionDeTickets::class)->responder($uuid, $this->agente, 'Respuesta', false),
            fn () => app(AtencionDeTickets::class)->cambiarEstado($uuid, $this->agente, EstadoDeTicket::Resuelto),
            fn () => app(AtencionDeTickets::class)->asignar($uuid, $this->agente, null),
        ] as $accion) {
            try {
                $accion();
                $this->fail('Debió lanzar ModelNotFoundException.');
            } catch (ModelNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }

        Notification::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function ticketDelTaller(array $atributos = []): Ticket
    {
        $ticket = $this->ticket($this->taller, $this->autor, ['asunto' => 'No me deja agregar la bordadora', ...$atributos]);
        $this->mensaje($ticket, OrigenDeMensaje::Taller, 'Buenos días, me sale error.', $this->autor);

        return $ticket;
    }
}
