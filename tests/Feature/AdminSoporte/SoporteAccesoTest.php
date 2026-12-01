<?php

namespace Tests\Feature\AdminSoporte;

use App\Enums\ClaveRol;
use App\Livewire\Admin\SoporteBandeja;
use App\Livewire\Admin\SoporteTicket;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * Quién entra a Soporte del panel y quién recibe 403 o 404.
 */
class SoporteAccesoTest extends PruebaDeSoporte
{
    public function test_super_admin_y_soporte_ven_la_bandeja_y_un_ticket(): void
    {
        $ticket = $this->ticket($this->crearTaller(['nombre' => 'Mono Branding']), null, ['asunto' => 'Error al guardar']);

        foreach ([ClaveRol::SuperAdmin, ClaveRol::Soporte] as $rol) {
            $usuario = $this->crearInterno($rol);

            // La bandeja responde de una vez con el skeleton; la lista llega en una segunda petición.
            $this->entrarComo($usuario)->get('/admin/soporte')
                ->assertOk()
                ->assertSee('Bandeja de tickets')
                ->assertSee('Cargando los tickets');

            $this->entrarComo($usuario)->get("/admin/soporte/{$ticket->uuid}")
                ->assertOk()
                ->assertSee('Ticket #'.$ticket->numero)
                ->assertSee('Error al guardar');
        }
    }

    public function test_el_menu_lleva_a_la_bandeja_y_marca_soporte(): void
    {
        $this->entrarComo($this->crearInterno(ClaveRol::Soporte))->get('/admin/soporte')
            ->assertOk()
            ->assertSee(route('admin.soporte'));
    }

    public function test_sin_el_permiso_de_ver_recibe_403_en_las_dos_rutas_y_en_los_componentes(): void
    {
        $ticket = $this->ticket($this->crearTaller());
        $this->darPermisosASoporte('admin.inicio.ver');
        $sinPermiso = $this->crearInterno(ClaveRol::Soporte);

        $this->entrarComo($sinPermiso)->get('/admin/soporte')->assertForbidden();
        $this->entrarComo($sinPermiso)->get("/admin/soporte/{$ticket->uuid}")->assertForbidden();

        $this->actingAs($sinPermiso);
        Livewire::withoutLazyLoading()->test(SoporteBandeja::class)->assertForbidden();
        Livewire::test(SoporteTicket::class, ['ticket' => $ticket->uuid])->assertForbidden();
    }

    public function test_una_persona_de_taller_recibe_404_y_un_visitante_va_al_ingreso(): void
    {
        $taller = $this->crearTaller();
        $ticket = $this->ticket($taller);

        $this->get('/admin/soporte')->assertRedirect('/ingresar');
        $this->get("/admin/soporte/{$ticket->uuid}")->assertRedirect('/ingresar');

        $this->entrarComo($this->duenoDe($taller))->get('/admin/soporte')->assertNotFound();
        $this->entrarComo($this->duenoDe($taller))->get("/admin/soporte/{$ticket->uuid}")->assertNotFound();
    }

    public function test_un_ticket_que_no_existe_o_una_ruta_que_no_es_uuid_dan_404(): void
    {
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $this->entrarComo($soporte)->get('/admin/soporte/'.Str::uuid())->assertNotFound();
        $this->entrarComo($soporte)->get('/admin/soporte/482')->assertNotFound();
        $this->entrarComo($soporte)->get('/admin/soporte/no-es-un-uuid')->assertNotFound();
    }

    public function test_quien_solo_puede_ver_no_puede_responder_cambiar_el_estado_ni_asignar(): void
    {
        $this->soloVer();
        $ticket = $this->ticket($this->crearTaller());
        $otro = $this->crearInterno();
        $soloVe = $this->crearInterno(ClaveRol::Soporte);

        $this->detalle($soloVe, $ticket)
            ->assertOk()
            ->assertSee('Solo lectura')
            ->assertDontSee('Responder al taller')
            ->assertDontSee('Enviar respuesta');

        // Cada intento parte de una pantalla recién cargada: tras un 403 el componente no sigue.
        $this->detalle($soloVe, $ticket)->set('borrador', 'Hola')->call('responder', false)->assertForbidden();
        $this->detalle($soloVe, $ticket)->set('borrador', 'Hola')->call('responder', true)->assertForbidden();
        $this->detalle($soloVe, $ticket)->call('cambiarEstado', 'resuelto')->assertForbidden();
        $this->detalle($soloVe, $ticket)->call('asignar', $otro->uuid)->assertForbidden();

        $ticket->refresh();
        $this->assertSame('abierto', $ticket->estado->value);
        $this->assertNull($ticket->asignado_a_id);
        $this->assertSame(0, $ticket->mensajes()->count());
    }
}
