<?php

namespace Tests\Feature\Entregas;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Livewire\Taller\Pedidos\EntregasEnvio;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\PlantillaMensaje;
use App\Models\Logistica\Envio;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Logistica\GestorDeEnvios;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * El panel «Envío»: abrirlo, llenarlo, guardarlo y avisar al cliente.
 * Las fechas se fijan en el martes 1 de diciembre de 2026.
 */
class EntregasEnvioTest extends PruebaDeEntregas
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
    }

    /**
     * @return Testable
     */
    private function panel(?Usuario $persona = null)
    {
        $this->trabajarEn($this->taller, $persona ?? $this->duenio);

        return Livewire::test(EntregasEnvio::class);
    }

    // --- Abrir ----------------------------------------------------------------

    public function test_un_pedido_sin_envio_abre_con_lo_que_se_propone(): void
    {
        $pedido = $this->pedido(['cliente' => 'Cervecería Zona 4', 'fecha_entrega' => '2026-12-18', 'producto' => 'Gorras con logo bordado']);

        $this->panel()
            ->assertSet('pedido', null)
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->assertSet('pedido', $pedido->uuid)
            ->assertSet('modo', 'mensajero')
            ->assertSet('transportista', 'propio')
            ->assertSet('destino', 'Zona 4, Ciudad de Guatemala')
            ->assertSet('llegada', '18 dic')
            ->assertSet('paga', 'cliente')
            ->assertSet('fase', 'por_empacar')
            ->assertSet('costoCentavos', 0)
            ->assertSee('Cervecería Zona 4')
            ->assertSee("PD-{$pedido->numero} · Gorras con logo bordado")
            ->assertSee('Forma de entrega')
            ->assertSee('Entrega local con mensajero propio')
            ->assertSee('Envío nacional con transportista')
            ->assertSee('Fase actual');

        // Abrirlo no crea nada: el envío nace al guardar o mover.
        $this->assertSame(0, Envio::query()->count());
    }

    public function test_un_pedido_con_envio_abre_con_lo_guardado(): void
    {
        $pedido = $this->pedido();
        $this->trabajarEn($this->taller, $this->duenio);
        app(GestorDeEnvios::class)->guardar($pedido, $this->formulario([
            'modo' => 'nacional', 'transportista' => 'cargo', 'guia' => 'CE-884120', 'destino' => 'Quetzaltenango, zona 3 · Ana Recinos',
            'llegada' => '18 dic', 'bultos' => '4', 'peso' => '32', 'costoCentavos' => 28_500, 'paga' => 'cliente', 'fase' => 'en_transito',
        ]), $this->duenio);

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->assertSet('modo', 'nacional')
            ->assertSet('transportista', 'cargo')
            ->assertSet('guia', 'CE-884120')
            ->assertSet('destino', 'Quetzaltenango, zona 3 · Ana Recinos')
            ->assertSet('llegada', '18 dic')
            ->assertSet('bultos', '4')
            ->assertSet('peso', '32')
            ->assertSet('costoCentavos', 28_500)
            ->assertSet('fase', 'en_transito')
            ->assertSee('Es el número que le vas a mandar al cliente para rastrear.');
    }

    public function test_no_abre_un_pedido_de_otro_taller_ni_uno_que_no_esta_en_entregas(): void
    {
        $this->contexto()->usarPlataforma();
        $otro = $this->crearTaller();
        $ajeno = $this->pedido(['taller' => $otro]);
        $enTaller = $this->pedido(['forma_entrega' => 'taller']);
        $enProduccion = $this->pedido(['estado' => EstadoPedido::EnProduccion]);

        foreach ([$ajeno, $enTaller, $enProduccion, null] as $pedido) {
            $this->panel()
                ->dispatch('abrir-envio', pedido: $pedido?->uuid ?? 'no-es-un-uuid')
                ->assertNotFound();
        }
    }

    public function test_el_panel_no_se_dibuja_si_no_se_abrio(): void
    {
        $this->panel()->assertDontSee('Forma de entrega')->assertDontSee('Guardar envío');
    }

    public function test_cerrar_limpia_el_formulario(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('guia', 'MP-1')
            ->call('cerrar')
            ->assertSet('pedido', null)
            ->assertSet('guia', '')
            ->assertDontSee('Guardar envío');
    }

    // --- Elegir y guardar -----------------------------------------------------

    public function test_al_elegir_el_modo_se_propone_su_transportista(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('modo', 'nacional')
            ->assertSet('transportista', 'cargo')
            ->assertSee('Poné la guía para poder enviarlo')
            ->set('transportista', 'guatex')
            ->set('modo', 'mensajero')
            ->assertSet('transportista', 'propio');
    }

    public function test_solo_se_ofrecen_los_transportistas_activos(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->assertSeeHtml('value="cargo"')
            ->assertSeeHtml('value="forza"')
            ->assertSeeHtml('value="guatex"')
            ->assertSeeHtml('value="moto"')
            ->assertSeeHtml('value="propio"')
            ->assertDontSeeHtml('value="servi"')
            ->assertDontSee('Servientrega');
    }

    public function test_guardar_crea_el_envio_cierra_el_panel_y_avisa_al_tablero(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('modo', 'nacional')
            ->set('guia', 'CE-884120')
            ->set('destino', 'Quetzaltenango, zona 3 · Ana Recinos')
            ->set('llegada', '18 dic')
            ->set('bultos', '4')
            ->set('peso', '32')
            ->set('costoCentavos', 28_500)
            ->set('fase', 'guia_generada')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertDispatched('envio-actualizado')
            ->assertSet('pedido', null);

        $envio = Envio::query()->with('transportista')->sole();
        $this->assertSame('cargo', $envio->transportista->clave);
        $this->assertSame('CE-884120', $envio->guia);
        $this->assertSame(28_500, $envio->costo_centavos);
        $this->assertSame(FaseDeEnvio::GuiaGenerada, $envio->fase);
        $this->assertSame($pedido->id, $envio->pedido_id);
    }

    public function test_los_errores_salen_en_su_campo_y_no_se_guarda_nada(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('modo', 'nacional')
            ->set('destino', '')
            ->set('llegada', 'pronto')
            ->set('bultos', 'tres')
            ->set('fase', 'guia_generada')
            ->call('guardar')
            ->assertHasErrors(['destino', 'llegada', 'bultos'])
            ->assertSee('Escribí la dirección y el contacto de quien recibe.')
            ->assertSee('Escribí la fecha como 18 sep o 18/09/2026.')
            ->assertSee('Escribí cuántos bultos son, en números enteros.')
            ->assertSet('pedido', $pedido->uuid);

        $this->assertSame(0, Envio::query()->count());
    }

    public function test_un_envio_nacional_sin_guia_no_se_guarda_desde_guia_generada(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('modo', 'nacional')
            ->set('fase', 'recolectado')
            ->call('guardar')
            ->assertHasErrors(['guia'])
            ->assertSee('Poné el número de guía: un envío nacional lo necesita desde «Guía generada».');

        $this->assertSame(0, Envio::query()->count());
    }

    public function test_un_transportista_inventado_se_rechaza(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('transportista', 'dron')
            ->call('guardar')
            ->assertHasErrors(['transportista']);

        $this->assertSame(0, Envio::query()->count());
    }

    public function test_un_uuid_alterado_no_guarda_el_envio_de_otro_taller(): void
    {
        $this->contexto()->usarPlataforma();
        $otro = $this->crearTaller();
        $ajeno = $this->pedido(['taller' => $otro]);
        $mio = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $mio->uuid)
            ->call('guardar');

        $this->assertSame([$mio->id], Envio::query()->pluck('pedido_id')->all());
        $this->assertSame(0, Envio::query()->withoutGlobalScopes()->where('pedido_id', $ajeno->id)->count());
    }

    // --- Permisos -------------------------------------------------------------

    public function test_ventas_ve_el_envio_pero_no_puede_cambiarlo_ni_avisar_al_cliente(): void
    {
        $pedido = $this->pedido();
        $ventas = $this->crearMiembro($this->taller, ClaveRol::Ventas);

        $this->panel($ventas)
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->assertSee('Forma de entrega')
            ->assertSee('Costo del envío')
            ->assertDontSee('Guardar envío')
            ->assertDontSee('Mensaje al cliente')
            ->assertSee('Cerrar')
            ->call('guardar')
            ->assertForbidden();

        $this->panel($ventas)
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->call('avisarCliente')
            ->assertForbidden();

        $this->assertSame(0, Envio::query()->count());
    }

    public function test_el_operario_no_ve_el_envio(): void
    {
        $pedido = $this->pedido();
        $operario = $this->crearMiembro($this->taller, ClaveRol::Operario);

        $this->panel($operario)
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->assertForbidden();
    }

    public function test_el_costo_solo_se_muestra_con_precios_o_con_gestion_de_entregas(): void
    {
        $pedido = $this->pedido();
        $this->trabajarEn($this->taller, $this->duenio);
        app(GestorDeEnvios::class)->guardar($pedido, $this->formulario(['costoCentavos' => 7_500]), $this->duenio);

        // A Ventas se le quita el permiso de ver precios: el costo ni sale del servidor.
        $ventas = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        Rol::porClave(ClaveRol::Ventas)->permisos()->detach(Permiso::query()->where('clave', 'pedidos.ver_precios')->value('id'));
        Cache::flush();

        $this->panel($ventas)
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->assertSet('costoCentavos', 0)
            ->assertDontSee('Costo del envío');

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->assertSet('costoCentavos', 7_500)
            ->assertSee('Costo del envío');
    }

    // --- Aviso por WhatsApp ---------------------------------------------------

    public function test_el_mensaje_parte_de_la_plantilla_listo_para_entrega_con_sus_variables(): void
    {
        $this->taller->forceFill(['nombre' => 'Mono Branding', 'formato_fecha' => 'DD/MM/AAAA'])->save();
        $pedido = $this->pedido(['cliente' => 'Maratón Xela', 'telefono' => '5550 1002', 'producto' => 'Playeras deportivas']);

        $panel = $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('modo', 'nacional')
            ->set('guia', 'CE-884120')
            ->set('llegada', '18 dic');

        $mensaje = "Hola Maratón Xela, tu pedido PD-{$pedido->numero} ya está listo. Podés pasar a recogerlo a Mono Branding o decinos si preferís que lo llevemos.\n\n"
            .'Salió del taller por Cargo Expreso. Tu número de guía es CE-884120 y la entrega está prevista para el 18/12/2026.';

        $panel->assertSet('guia', 'CE-884120')
            ->assertSeeHtml('href="https://wa.me/50255501002?text='.rawurlencode($mensaje).'"')
            ->assertSee('Enviar por WhatsApp')
            ->assertSee('Hola Maratón Xela, tu pedido PD-'.$pedido->numero.' ya está listo.');
    }

    public function test_usa_la_plantilla_que_el_taller_personalizo_y_su_formato_de_fecha(): void
    {
        $this->taller->forceFill(['nombre' => 'Mono Branding', 'formato_fecha' => 'D MMM AAAA'])->save();
        $this->contexto()->usarTaller($this->taller);
        PlantillaMensaje::query()->create([
            'taller_id' => $this->taller->getKey(), 'clave' => 'listo', 'etiqueta' => 'Listo para entrega',
            'texto' => '{taller}: {cliente}, tu pedido {pedido} ({producto}) va en camino. Fecha: {fecha}. {saldo}',
        ]);
        $pedido = $this->pedido(['cliente' => 'Ana Gómez', 'producto' => 'Camisas']);

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('llegada', '18 dic')
            ->assertSee("Mono Branding: Ana Gómez, tu pedido PD-{$pedido->numero} (Camisas) va en camino. Fecha: 18 de dic de 2026.")
            ->assertDontSee('{saldo}')
            ->assertDontSee('{fecha}');
    }

    public function test_la_variable_saldo_sale_en_el_formato_de_numero_del_taller_y_solo_para_quien_ve_cobros(): void
    {
        $this->taller->forceFill(['formato_numero' => '1.234,56'])->save();
        $this->contexto()->usarTaller($this->taller);
        PlantillaMensaje::query()->create([
            'taller_id' => $this->taller->getKey(), 'clave' => 'listo', 'etiqueta' => 'Listo para entrega',
            'texto' => 'Saldo: {saldo}.',
        ]);
        $pedido = $this->pedido();
        $esperado = 'Q '.number_format($pedido->total_centavos / 100, 2, ',', '.');

        $this->panel($this->duenio)->dispatch('abrir-envio', pedido: $pedido->uuid)->assertSee('Saldo: '.$esperado.'.');

        // Quien no ve cobros (un Operario) arma el mensaje sin el saldo: ni el número ni la llave suelta.
        $operario = $this->crearMiembro($this->taller, ClaveRol::Operario);
        $this->panel($operario)->dispatch('abrir-envio', pedido: $pedido->uuid)->assertDontSee($esperado)->assertDontSee('{saldo}');
    }

    public function test_un_envio_nacional_sin_guia_no_se_puede_enviar_por_whatsapp(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('modo', 'nacional')
            ->assertSee('Poné la guía para poder enviarlo')
            ->assertDontSee('Enviar por WhatsApp')
            ->assertDontSeeHtml('https://wa.me')
            ->set('guia', 'CE-1')
            ->assertSee('Enviar por WhatsApp')
            ->assertDontSee('Poné la guía para poder enviarlo');
    }

    public function test_el_envio_con_mensajero_se_puede_avisar_sin_guia(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->assertSee('Enviar por WhatsApp')
            ->assertSee('Opcional cuando entrega tu propio mensajero.');
    }

    public function test_un_cliente_sin_telefono_usable_no_recibe_el_enlace(): void
    {
        $pedido = $this->pedido(['telefono' => 'sin teléfono']);

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->assertSee('El cliente no tiene teléfono registrado')
            ->assertDontSeeHtml('https://wa.me');
    }

    public function test_avisar_al_cliente_guarda_el_envio_y_marca_la_hora(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('guia', 'MP-77')
            ->assertSee('Enviar por WhatsApp')
            ->call('avisarCliente')
            ->assertHasNoErrors()
            ->assertDispatched('envio-actualizado')
            ->assertSet('pedido', $pedido->uuid)
            ->assertSee('Mensaje enviado al cliente');

        $envio = Envio::query()->sole();
        $this->assertSame('MP-77', $envio->guia);
        $this->assertTrue($envio->cliente_avisado_at->equalTo(now()));
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'entrega.aviso')->count());
    }

    public function test_no_marca_el_aviso_si_el_formulario_tiene_errores(): void
    {
        $pedido = $this->pedido();

        $this->panel()
            ->dispatch('abrir-envio', pedido: $pedido->uuid)
            ->set('modo', 'nacional')
            ->call('avisarCliente')
            ->assertHasErrors(['guia'])
            ->set('fase', 'en_transito')
            ->call('avisarCliente')
            ->assertHasErrors(['guia']);

        $this->assertSame(0, Envio::query()->count());
    }
}
