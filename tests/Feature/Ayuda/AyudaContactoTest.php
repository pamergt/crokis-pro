<?php

namespace Tests\Feature\Ayuda;

use App\Enums\CanalDeTicket;
use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoUsuario;
use App\Enums\OrigenDeMensaje;
use App\Enums\PrioridadDeTicket;
use App\Enums\TemaDeTicket;
use App\Livewire\Taller\AyudaContacto;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\Notificacion;
use App\Models\Plataforma\Suscripcion;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\Ticket;
use App\Services\Soporte\RegistradorDeTickets;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * El panel «Escribir a soporte»: abrir, validar, crear el ticket con su primer
 * mensaje, avisar al equipo, el límite por hora y el aislamiento entre talleres.
 */
class AyudaContactoTest extends TestCase
{
    use PruebaDeAyuda;

    /**
     * @return array<string, array{ClaveRol}>
     */
    public static function roles(): array
    {
        return AyudaAccesoTest::roles();
    }

    public function test_un_taller_con_soporte_prioritario_en_su_plan_entra_con_prioridad_alta(): void
    {
        $taller = $this->crearTaller();
        $taller->suscripcionVigente()->with('plan')->firstOrFail()->plan->forceFill(['incluye_soporte_prioritario' => true])->save();
        $this->como($taller);

        Livewire::test(AyudaContacto::class)
            ->set('tema', 'catalogo')
            ->set('asunto', 'Necesito ayuda con las escalas')
            ->set('detalle', 'Intento guardar y no pasa nada.')
            ->call('enviar')
            ->assertHasNoErrors();

        $this->assertSame(PrioridadDeTicket::Alta, Ticket::query()->sole()->prioridad);
    }

    public function test_el_boton_abre_el_panel_con_el_taller_y_la_persona_y_cerrar_lo_deja_en_blanco(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $usuario = $this->como($taller);

        $componente = Livewire::test(AyudaContacto::class)
            ->assertSee('¿No resolviste tu duda?')
            ->assertSee('Escribinos y te respondemos de lunes a viernes, de 8:00 AM a 6:00 PM.')
            ->assertDontSee('¿Sobre qué es?')
            ->call('abrir')
            ->assertSet('abierto', true)
            ->assertSee('Escribir a soporte')
            ->assertSee("Mono Branding · {$usuario->nombre}")
            ->assertSee('Mandamos con tu mensaje el taller, tu usuario y la pantalla en que estabas')
            ->assertSet('tema', 'pedidos');

        $this->assertEnOrden(['¿Sobre qué es?', 'Pedidos y entregas', 'Catálogo y precios', 'Producción', 'Cobros', 'Otra cosa', 'Asunto', 'Contanos qué pasó'], $componente->html());

        $componente
            ->set('asunto', 'Algo')
            ->set('detalle', 'Más')
            ->set('tema', 'cobros')
            ->call('cerrar')
            ->assertSet('abierto', false)
            ->assertSet('asunto', '')
            ->assertSet('detalle', '')
            ->assertSet('tema', 'pedidos')
            ->assertSet('enviado', false)
            ->assertDontSee('¿Sobre qué es?');
    }

    public function test_envia_el_ticket_con_su_primer_mensaje_y_muestra_la_confirmacion(): void
    {
        $taller = $this->crearTaller();
        $usuario = $this->como($taller, ClaveRol::Gerente);

        Livewire::test(AyudaContacto::class)
            ->call('abrir')
            ->set('tema', 'catalogo')
            ->set('asunto', '  No me deja cambiar la escala de precios  ')
            ->set('detalle', 'Intento guardar y se queda pensando.')
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSet('enviado', true)
            ->assertSee('Listo, ya lo recibimos. Te contestamos al correo de tu cuenta.')
            ->assertSee('Mensaje enviado');

        $ticket = Ticket::query()->with('mensajes')->sole();

        $this->assertSame($taller->id, $ticket->taller_id);
        $this->assertSame($usuario->id, $ticket->autor_id);
        $this->assertSame('No me deja cambiar la escala de precios', $ticket->asunto);
        $this->assertSame(TemaDeTicket::Catalogo, $ticket->tema);
        $this->assertSame('ayuda', $ticket->pantalla_origen);
        $this->assertSame(EstadoDeTicket::Abierto, $ticket->estado);
        $this->assertSame(PrioridadDeTicket::Media, $ticket->prioridad);
        $this->assertSame(CanalDeTicket::Hilo, $ticket->canal);
        $this->assertNull($ticket->asignado_a_id);
        $this->assertGreaterThanOrEqual(1001, $ticket->numero);
        $this->assertSame('#'.$ticket->numero, $ticket->numeroVisible());

        $this->assertCount(1, $ticket->mensajes);
        $mensaje = $ticket->mensajes->sole();
        $this->assertSame(OrigenDeMensaje::Taller, $mensaje->origen);
        $this->assertSame($usuario->id, $mensaje->autor_id);
        $this->assertSame($taller->id, $mensaje->taller_id);
        $this->assertSame('Intento guardar y se queda pensando.', $mensaje->texto);
    }

    public function test_sin_detalle_el_ticket_no_lleva_mensaje(): void
    {
        $this->como($this->crearTaller());

        Livewire::test(AyudaContacto::class)
            ->set('asunto', 'Solo el asunto')
            ->set('detalle', "  \n ")
            ->call('enviar')
            ->assertHasNoErrors();

        $this->assertSame(1, Ticket::query()->count());
        $this->assertSame(0, MensajeTicket::query()->count());
    }

    #[DataProvider('roles')]
    public function test_todos_los_roles_pueden_escribir_a_soporte(ClaveRol $rol): void
    {
        $taller = $this->crearTaller();
        $usuario = $this->como($taller, $rol);

        Livewire::test(AyudaContacto::class)->set('asunto', 'Una duda')->call('enviar')->assertHasNoErrors();

        $this->assertSame($usuario->id, Ticket::query()->sole()->autor_id);
    }

    public function test_con_un_pago_pendiente_se_puede_escribir_a_soporte(): void
    {
        $taller = $this->crearTaller();
        Suscripcion::query()->where('taller_id', $taller->id)->update(['estado' => EstadoSuscripcion::Pendiente]);
        $this->como($taller);

        Livewire::test(AyudaContacto::class)->set('asunto', 'No me deja pagar')->call('enviar')->assertHasNoErrors();

        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_el_asunto_es_obligatorio_y_no_se_crea_nada(): void
    {
        $this->como($this->crearTaller());

        Livewire::test(AyudaContacto::class)
            ->call('abrir')
            ->set('asunto', '   ')
            ->set('detalle', 'Hay detalle pero falta el asunto')
            ->call('enviar')
            ->assertHasErrors(['asunto'])
            ->assertSet('enviado', false)
            ->assertSee('Escribí el asunto para saber de qué se trata.');

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_el_asunto_y_el_detalle_tienen_un_largo_maximo(): void
    {
        $this->como($this->crearTaller());

        Livewire::test(AyudaContacto::class)
            ->call('abrir')
            ->set('asunto', str_repeat('a', RegistradorDeTickets::LARGO_MAXIMO_DEL_ASUNTO + 1))
            ->set('detalle', str_repeat('b', RegistradorDeTickets::LARGO_MAXIMO_DEL_DETALLE + 1))
            ->call('enviar')
            ->assertHasErrors(['asunto', 'detalle'])
            ->assertSee('El asunto no puede tener más de 200 caracteres.')
            ->assertSee('El detalle no puede tener más de 5000 caracteres.');

        $this->assertSame(0, Ticket::query()->count());

        Livewire::test(AyudaContacto::class)
            ->set('asunto', str_repeat('a', RegistradorDeTickets::LARGO_MAXIMO_DEL_ASUNTO))
            ->call('enviar')
            ->assertHasNoErrors();
    }

    public function test_el_tema_tiene_que_ser_uno_de_la_lista(): void
    {
        $this->como($this->crearTaller());

        Livewire::test(AyudaContacto::class)
            ->call('abrir')
            ->set('tema', 'hackeo')
            ->set('asunto', 'Algo')
            ->call('enviar')
            ->assertHasErrors(['tema'])
            ->assertSee('Elegí sobre qué es tu consulta.');

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_los_cinco_temas_se_guardan_con_su_valor(): void
    {
        $this->como($this->crearTaller());

        foreach (TemaDeTicket::cases() as $tema) {
            Livewire::test(AyudaContacto::class)->set('tema', $tema->value)->set('asunto', $tema->etiqueta())->call('enviar')->assertHasNoErrors();
        }

        $this->assertSame(
            ['pedidos', 'catalogo', 'produccion', 'cobros', 'otro'],
            Ticket::query()->orderBy('numero')->get()->map(fn (Ticket $ticket): string => $ticket->tema->value)->all(),
        );
        $this->assertSame(['Pedidos y entregas', 'Catálogo y precios', 'Producción', 'Cobros', 'Otra cosa'], array_map(fn (TemaDeTicket $tema): string => $tema->etiqueta(), TemaDeTicket::cases()));
    }

    public function test_enviar_dos_veces_no_duplica_el_ticket(): void
    {
        $this->como($this->crearTaller());

        Livewire::test(AyudaContacto::class)->set('asunto', 'Una sola vez')->call('enviar')->call('enviar');

        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_el_numero_es_correlativo_entre_talleres(): void
    {
        $uno = $this->crearTaller();
        $otro = $this->crearTaller();

        $this->como($uno);
        Livewire::test(AyudaContacto::class)->set('asunto', 'Primero')->call('enviar');
        $this->como($otro);
        Livewire::test(AyudaContacto::class)->set('asunto', 'Segundo')->call('enviar');

        $this->contexto()->usarPlataforma();
        $numeros = Ticket::query()->orderBy('numero')->pluck('numero')->all();

        $this->assertCount(2, $numeros);
        $this->assertSame($numeros[0] + 1, $numeros[1]);
    }

    public function test_un_ticket_es_solo_de_su_taller_y_la_plataforma_los_ve_todos(): void
    {
        $uno = $this->crearTaller();
        $otro = $this->crearTaller();

        $this->como($uno);
        Livewire::test(AyudaContacto::class)->set('asunto', 'Del uno')->set('detalle', 'Detalle del uno')->call('enviar');
        $this->como($otro);
        Livewire::test(AyudaContacto::class)->set('asunto', 'Del otro')->set('detalle', 'Detalle del otro')->call('enviar');

        $this->contexto()->usarTaller($uno);
        $this->assertSame(['Del uno'], Ticket::query()->pluck('asunto')->all());
        $this->assertSame(['Detalle del uno'], MensajeTicket::query()->pluck('texto')->all());

        $this->contexto()->usarTaller($otro);
        $this->assertSame(['Del otro'], Ticket::query()->pluck('asunto')->all());

        $this->contexto()->usarPlataforma();
        $this->assertSame(2, Ticket::query()->count());
        $this->assertSame(2, MensajeTicket::query()->count());
    }

    public function test_avisa_a_las_cuentas_internas_activas_que_atienden_soporte(): void
    {
        $superAdmin = $this->crearInterno(ClaveRol::SuperAdmin);
        $soporte = $this->crearInterno(ClaveRol::Soporte);
        $desactivado = $this->crearInterno(ClaveRol::Soporte);
        $desactivado->forceFill(['estado' => EstadoUsuario::Desactivado])->save();
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $duenio = $this->duenoDe($taller);

        $this->como($taller);
        Livewire::test(AyudaContacto::class)->set('asunto', 'No me deja agregar la bordadora')->call('enviar');

        $this->contexto()->usarPlataforma();
        $ticket = Ticket::query()->sole();
        $avisos = Notificacion::query()->where('tipo', RegistradorDeTickets::AVISO_TICKET_NUEVO)->get();

        $this->assertEqualsCanonicalizing([$superAdmin->id, $soporte->id], $avisos->pluck('usuario_id')->all());
        $this->assertNotContains($desactivado->id, $avisos->pluck('usuario_id')->all());
        $this->assertNotContains($duenio->id, $avisos->pluck('usuario_id')->all(), 'el taller no recibe el aviso del equipo');

        $aviso = $avisos->first();
        $this->assertNull($aviso->taller_id, 'son cuentas internas: sin taller');
        $this->assertSame("Ticket #{$ticket->numero} de Mono Branding: No me deja agregar la bordadora", $aviso->titulo);
        $this->assertSame($ticket->uuid, $aviso->datos['ticket']);
        $this->assertNotNull($aviso->url);
    }

    public function test_deja_constancia_en_la_bitacora(): void
    {
        $taller = $this->crearTaller();
        $usuario = $this->como($taller);

        Livewire::test(AyudaContacto::class)->set('tema', 'cobros')->set('asunto', 'Mi factura')->call('enviar');

        $this->contexto()->usarPlataforma();
        $ticket = Ticket::query()->sole();
        $registro = RegistroAuditoria::query()->where('evento', 'soporte.ticket_creado')->sole();

        $this->assertSame($taller->id, $registro->taller_id);
        $this->assertSame($usuario->id, $registro->usuario_id);
        $this->assertSame('soporte', $registro->categoria);
        $this->assertSame("Escribió a soporte: #{$ticket->numero} Mi factura", $registro->descripcion);
        $this->assertEquals(['numero' => $ticket->numero, 'tema' => 'cobros', 'pantalla' => 'ayuda'], $registro->datos);
    }

    public function test_cada_persona_puede_abrir_cinco_tickets_por_hora(): void
    {
        $taller = $this->crearTaller();
        $this->como($taller);

        foreach (range(1, RegistradorDeTickets::LIMITE_POR_HORA) as $numero) {
            Livewire::test(AyudaContacto::class)->set('asunto', "Consulta {$numero}")->call('enviar')->assertHasNoErrors();
        }

        Livewire::test(AyudaContacto::class)
            ->call('abrir')
            ->set('asunto', 'La sexta')
            ->call('enviar')
            ->assertHasErrors(['limite'])
            ->assertSet('enviado', false)
            ->assertSee('Ya enviaste 5 consultas en la última hora.')
            ->assertSee('Podés escribir otra en 60 minutos');

        $this->assertSame(5, Ticket::query()->count());
    }

    public function test_el_limite_es_por_persona_y_no_por_taller(): void
    {
        $taller = $this->crearTaller();
        $otro = $this->crearTaller();
        $ana = $this->como($taller, ClaveRol::Gerente);

        foreach (range(1, 5) as $numero) {
            Livewire::test(AyudaContacto::class)->set('asunto', "Ana {$numero}")->call('enviar');
        }

        // Otra persona del mismo taller no comparte el límite.
        $this->como($taller, ClaveRol::Ventas);
        Livewire::test(AyudaContacto::class)->set('asunto', 'De otra persona')->call('enviar')->assertHasNoErrors();

        // Ana, con otro taller, sigue en su límite: es por persona.
        $this->contexto()->usarPlataforma();
        $this->crearMiembro($otro, ClaveRol::Dueno, usuario: $ana);
        $this->trabajarEn($otro, $ana);
        Livewire::test(AyudaContacto::class)->set('asunto', 'Ana desde otro taller')->call('enviar')->assertHasErrors(['limite']);

        $this->contexto()->usarPlataforma();
        $this->assertSame(6, Ticket::query()->count());
    }

    public function test_un_envio_invalido_no_gasta_el_limite(): void
    {
        $this->como($this->crearTaller());

        foreach (range(1, 8) as $intento) {
            Livewire::test(AyudaContacto::class)->set('asunto', '')->call('enviar')->assertHasErrors(['asunto']);
        }

        Livewire::test(AyudaContacto::class)->set('asunto', 'Ahora sí')->call('enviar')->assertHasNoErrors();
    }

    public function test_una_cuenta_interna_no_puede_escribir_desde_el_taller(): void
    {
        $this->actingAs($this->crearInterno());

        Livewire::test(AyudaContacto::class)->call('abrir')->assertForbidden();
        Livewire::test(AyudaContacto::class)->set('asunto', 'Hola')->call('enviar')->assertForbidden();

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_sin_taller_en_el_contexto_no_se_abre_ningun_ticket(): void
    {
        $usuario = $this->crearMiembro($this->crearTaller(), ClaveRol::Dueno);
        $this->contexto()->limpiar();

        $this->expectException(LogicException::class);

        app(RegistradorDeTickets::class)->abrir($usuario, 'otro', 'Hola', null, 'ayuda');
    }
}
