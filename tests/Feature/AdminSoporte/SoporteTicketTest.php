<?php

namespace Tests\Feature\AdminSoporte;

use App\Enums\CanalDeTicket;
use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Enums\OrigenDeMensaje;
use App\Enums\PrioridadDeTicket;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Seguridad\Usuario;
use App\Services\Soporte\RespuestasRapidas;

/**
 * La pantalla de un ticket: el hilo, la ficha del taller, los datos y los
 * otros tickets. Fechas fijas: martes 1 de diciembre de 2026, 10:00.
 */
class SoporteTicketTest extends PruebaDeSoporte
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
    }

    public function test_muestra_el_encabezado_el_hilo_y_los_datos_del_ticket(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $paolo = $this->duenoDe($taller);
        $paolo->forceFill(['nombre' => 'Paolo López'])->save();
        $julio = Usuario::factory()->interno()->create(['nombre' => 'Julio Mendoza']);

        $ticket = $this->antiguedad($this->ticket($taller, $paolo, [
            'asunto' => 'No me deja agregar la bordadora nueva',
            'prioridad' => PrioridadDeTicket::Alta,
            'asignado_a_id' => $julio->getKey(),
        ]), '2026-12-01 07:00:00');
        $this->mensaje($ticket, OrigenDeMensaje::Taller, "Buenos días.\nNo me deja guardar.", $paolo, '2026-12-01 07:00:00');
        $this->mensaje($ticket, OrigenDeMensaje::Crokis, 'Ya lo estoy revisando.', $julio, '2026-11-30 07:30:00');

        $this->detalle($this->crearInterno(), $ticket)
            ->assertSee($ticket->numeroVisible())
            ->assertSee('No me deja agregar la bordadora nueva')
            ->assertSee('Prioridad alta')
            ->assertSee('Mono Branding · Paolo López · abierto hace 3 horas')
            ->assertSee('Conversación')
            ->assertSee('2 mensajes')
            ->assertSeeInOrder(['Paolo López', 'Hoy, 7:00 AM', 'Buenos días.', 'Julio Mendoza', 'Ayer, 7:30 AM', 'Ya lo estoy revisando.'])
            ->assertSee('Datos del ticket')
            ->assertSee('Hilo de soporte')
            ->assertSee('Hace 3 horas')
            ->assertSeeHtml('Ticket '.$ticket->numeroVisible());
    }

    public function test_un_ticket_por_correo_lo_dice_y_un_solo_mensaje_va_en_singular(): void
    {
        $ticket = $this->ticket($this->crearTaller(), null, ['canal' => CanalDeTicket::Correo]);
        $this->mensaje($ticket, OrigenDeMensaje::Taller, 'Una sola consulta');

        $this->detalle($this->crearInterno(), $ticket)->assertSee('Correo')->assertSee('1 mensaje')->assertDontSee('1 mensajes');
    }

    public function test_el_texto_de_un_mensaje_se_escapa(): void
    {
        $ticket = $this->ticket($this->crearTaller());
        $this->mensaje($ticket, OrigenDeMensaje::Taller, '<script>alert(1)</script>');

        $this->detalle($this->crearInterno(), $ticket)
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertSee('<script>alert(1)</script>', false === true);
    }

    public function test_la_ficha_del_taller_dice_su_estado_plan_usuarios_y_uso(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding', 'departamento' => 'Guatemala', 'municipio_zona' => 'Zona 9']);
        $this->crearMiembro($taller, ClaveRol::Gerente);
        $this->crearMiembro($taller, ClaveRol::Ventas, EstadoMembresia::Pendiente);
        $this->crearMiembro($taller, ClaveRol::Ventas, EstadoMembresia::Desactivado);
        $this->pedidos($taller, 3, '2026-12-01 08:00:00');
        $this->pedidos($taller, 2, '2026-11-20 08:00:00');
        $this->cambiarPlan($taller, 'pro', 'mensual');

        $this->detalle($this->crearInterno(), $this->ticket($taller))
            ->assertSee('MB')
            ->assertSee('Guatemala · Zona 9')
            ->assertSeeInOrder(['Estado del taller', 'Activo', 'Plan', 'Crokis Pro · Taller', 'Usuarios', '3', 'Uso', '3 pedidos este mes', 'Quien escribe'])
            ->assertSee('Ver el taller en el panel')
            ->assertSee('Entrar como este taller');
    }

    public function test_la_ficha_distingue_plan_gratis_prueba_y_taller_sin_ingresar(): void
    {
        $gratis = $this->crearTaller(['nombre' => 'Textiles Mixco']);
        $this->cambiarPlan($gratis, 'gratis', 'sin_cobro');
        $prueba = $this->crearTaller(['nombre' => 'Bordados Xela']);
        $this->cambiarPlan($prueba, 'pro', 'prueba');
        $pendiente = $this->crearTaller(['nombre' => 'Taller Nuevo', 'estado' => EstadoTaller::Pendiente]);
        $agente = $this->crearInterno();

        $this->detalle($agente, $this->ticket($gratis))->assertSee('Plan gratis')->assertSee('0 pedidos este mes');
        $this->detalle($agente, $this->ticket($prueba))->assertSee('Crokis Pro · Taller (prueba 30 días)');
        $this->detalle($agente, $this->ticket($pendiente))->assertSee('Invitación pendiente')->assertSee('Sin ingresar');
    }

    public function test_otros_tickets_son_solo_los_del_mismo_taller(): void
    {
        $mono = $this->crearTaller(['nombre' => 'Mono Branding']);
        $sur = $this->crearTaller(['nombre' => 'Uniformes del Sur']);

        $actual = $this->ticket($mono, null, ['asunto' => 'Este es el ticket']);
        $this->ticket($mono, null, ['asunto' => 'Otro de Mono', 'estado' => EstadoDeTicket::Resuelto]);
        $this->ticket($sur, null, ['asunto' => 'De otro taller']);

        $this->detalle($this->crearInterno(), $actual)
            ->assertSee('Otros tickets de este taller')
            ->assertSee('Otro de Mono')
            ->assertSee('Resuelto')
            ->assertDontSee('De otro taller');
    }

    public function test_sin_otros_tickets_no_dibuja_la_tarjeta(): void
    {
        $this->detalle($this->crearInterno(), $this->ticket($this->crearTaller()))
            ->assertDontSee('Otros tickets de este taller');
    }

    public function test_ofrece_las_respuestas_rapidas_del_diseno(): void
    {
        $this->assertCount(4, RespuestasRapidas::todas());

        $this->detalle($this->crearInterno(), $this->ticket($this->crearTaller()))
            ->assertSee('Responder al taller')
            ->assertSee('Saludo')
            ->assertSee('Lo estamos viendo')
            ->assertSee('Pedir más datos')
            ->assertSee('Resuelto')
            ->assertSee('Buen día, gracias por escribirnos.')
            ->assertSee('Enviar respuesta')
            ->assertSee('Responder y resolver')
            ->assertSee('Al responder, el ticket pasa a En progreso y queda a tu nombre.');
    }

    public function test_los_selects_ofrecen_los_estados_y_a_quienes_pueden_atender(): void
    {
        $julio = Usuario::factory()->interno()->create(['nombre' => 'Julio Mendoza']);
        $carlos = Usuario::factory()->interno(ClaveRol::Soporte)->create(['nombre' => 'Carlos Batz']);
        Usuario::factory()->interno(ClaveRol::Soporte)->desactivado()->create(['nombre' => 'Diego Solís']);
        $ticket = $this->ticket($this->crearTaller(), null, ['asignado_a_id' => $carlos->getKey()]);

        $pantalla = $this->detalle($julio, $ticket)
            ->assertSee('Cambiar estado del ticket')
            ->assertSee('Asignar el ticket')
            ->assertSee('Sin asignar')
            ->assertSee('Julio Mendoza')
            ->assertSee('Carlos Batz')
            ->assertDontSee('Diego Solís');

        $this->assertSame(['', $julio->uuid, $carlos->uuid], array_keys($pantalla->viewData('opcionesDeAsignacion')));
    }

    public function test_quien_atiende_y_ya_no_puede_sigue_apareciendo_como_asignado(): void
    {
        $ex = Usuario::factory()->interno(ClaveRol::Soporte)->desactivado()->create(['nombre' => 'Diego Solís']);
        $ticket = $this->ticket($this->crearTaller(), null, ['asignado_a_id' => $ex->getKey()]);

        $this->detalle($this->crearInterno(), $ticket)->assertSee('Diego Solís');
    }

    public function test_el_buscador_de_la_topbar_lleva_a_la_bandeja_con_ese_texto(): void
    {
        $ticket = $this->ticket($this->crearTaller());

        $this->detalle($this->crearInterno(), $ticket)
            ->call('buscarEnLaBandeja', '  anticipo ')
            ->assertRedirect(route('admin.soporte', ['q' => 'anticipo']));

        $this->detalle($this->crearInterno(), $ticket)
            ->call('buscarEnLaBandeja', '   ')
            ->assertRedirect(route('admin.soporte'));
    }

    public function test_el_uuid_del_ticket_no_se_puede_cambiar_desde_el_navegador(): void
    {
        $taller = $this->crearTaller();
        $suyo = $this->ticket($taller);
        $otro = $this->ticket($taller);

        $this->expectException(\Livewire\Exceptions\CannotUpdateLockedPropertyException::class);

        $this->detalle($this->crearInterno(), $suyo)->set('ticket', $otro->uuid);
    }

    private function pedidos(\App\Models\Plataforma\Taller $taller, int $cantidad, string $creado): void
    {
        $cliente = \App\Models\Ventas\Cliente::query()->create(['taller_id' => $taller->getKey(), 'nombre' => 'Cliente '.$creado.$cantidad]);

        for ($n = 0; $n < $cantidad; $n++) {
            $pedido = \App\Models\Ventas\Pedido::query()->create([
                'taller_id' => $taller->getKey(),
                'cliente_id' => $cliente->getKey(),
                'forma_entrega' => 'recoge',
                'fecha_entrega' => '2026-12-20',
            ]);
            $pedido->forceFill(['created_at' => $creado])->save();
        }
    }

    private function cambiarPlan(\App\Models\Plataforma\Taller $taller, string $clave, string $ciclo): void
    {
        Suscripcion::query()->where('taller_id', $taller->getKey())->delete();

        Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => Plan::query()->where('clave', $clave)->value('id') ?? Plan::query()->create(['clave' => $clave, 'nombre' => $clave === 'pro' ? 'Crokis Pro · Taller' : 'Gratis'])->getKey(),
            'ciclo' => $ciclo,
            'estado' => EstadoSuscripcion::AlDia,
            'inicia_el' => now(),
        ]);
    }
}
