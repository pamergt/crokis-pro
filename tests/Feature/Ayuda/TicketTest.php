<?php

namespace Tests\Feature\Ayuda;

use App\Enums\EstadoDeTicket;
use App\Enums\OrigenDeMensaje;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\Ticket;
use Tests\TestCase;

/**
 * La API de los modelos de soporte: lo que el panel admin usará después.
 */
class TicketTest extends TestCase
{
    public function test_el_numero_lo_asigna_la_secuencia_y_el_hilo_viene_en_orden(): void
    {
        $taller = $this->crearTaller();
        $autor = $this->duenoDe($taller);

        $ticket = Ticket::query()->create(['taller_id' => $taller->id, 'autor_id' => $autor->id, 'asunto' => 'Primero']);
        $ticket->refresh();
        $siguiente = Ticket::query()->create(['taller_id' => $taller->id, 'autor_id' => $autor->id, 'asunto' => 'Segundo']);
        $siguiente->refresh();

        $this->assertGreaterThanOrEqual(1001, $ticket->numero);
        $this->assertSame($ticket->numero + 1, $siguiente->numero);
        $this->assertTrue(str($ticket->uuid)->isUuid());
        $this->assertSame($ticket->uuid, $ticket->getRouteKey());

        (new MensajeTicket)->forceFill(['taller_id' => $taller->id, 'ticket_id' => $ticket->id, 'origen' => OrigenDeMensaje::Crokis, 'texto' => 'Segundo mensaje', 'created_at' => now()])->save();
        (new MensajeTicket)->forceFill(['taller_id' => $taller->id, 'ticket_id' => $ticket->id, 'origen' => OrigenDeMensaje::Taller, 'autor_id' => $autor->id, 'texto' => 'Primer mensaje', 'created_at' => now()->subMinute()])->save();

        $this->assertSame(['Primer mensaje', 'Segundo mensaje'], $ticket->mensajes()->pluck('texto')->all());
        $this->assertTrue($ticket->mensajes()->first()->esDelTaller());
    }

    public function test_los_valores_por_defecto_son_los_de_un_ticket_nuevo_del_taller(): void
    {
        $taller = $this->crearTaller();

        $ticket = Ticket::query()->create(['taller_id' => $taller->id, 'asunto' => 'Sin autor']);
        $ticket->refresh();

        $this->assertSame('otro', $ticket->tema->value);
        $this->assertSame(EstadoDeTicket::Abierto, $ticket->estado);
        $this->assertSame('media', $ticket->prioridad->value);
        $this->assertSame('hilo', $ticket->canal->value);
        $this->assertNull($ticket->autor_id);
    }

    public function test_los_que_estan_en_curso_no_incluyen_los_resueltos_y_se_ordenan_del_mas_nuevo(): void
    {
        $taller = $this->crearTaller();

        foreach (['abierto' => 'Viejo', 'resuelto' => 'Cerrado', 'en_progreso' => 'Nuevo'] as $estado => $asunto) {
            (new Ticket)->forceFill([
                'taller_id' => $taller->id,
                'asunto' => $asunto,
                'estado' => $estado,
                'created_at' => now()->subMinutes(match ($estado) {
                    'abierto' => 30, 'resuelto' => 20, default => 10,
                }),
            ])->save();
        }

        $this->assertSame(['Nuevo', 'Viejo'], Ticket::query()->enCurso()->recientes()->pluck('asunto')->all());
        $this->assertSame(['en_progreso', 'resuelto', 'abierto'], Ticket::query()->recientes()->get()->map(fn (Ticket $t): string => $t->estado->value)->all());
        $this->assertSame(['Abierto', 'En progreso', 'Resuelto'], array_map(fn (EstadoDeTicket $e): string => $e->etiqueta(), EstadoDeTicket::cases()));
        $this->assertFalse(EstadoDeTicket::Resuelto->estaEnCurso());
    }
}
