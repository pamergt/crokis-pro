<?php

namespace Tests\Feature\AdminConfiguracion;

use App\Livewire\Admin\Configuracion\Correos;
use App\Models\Comunicacion\EnvioCorreo;
use App\Models\Comunicacion\PlantillaCorreo;
use App\Services\Plataforma\Configuracion\Ajustes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class ConfiguracionCorreosTest extends PruebaDeConfiguracionAdmin
{
    public function test_lista_los_seis_correos_con_su_estado_y_el_remitente(): void
    {
        $this->pantalla(Correos::class)
            ->assertSee('Remitente')
            ->assertSee('Todos los correos salen como "Crokis Pro &lt;no-responder@crokis.com&gt;". Las respuestas de los talleres llegan a soporte@crokis.com.', false)
            ->assertSee('6 de 6 activos')
            ->assertSeeInOrder(['Activación de cuenta', 'Recuperar contraseña', 'Invitación a un taller', 'Aviso de stock bajo', 'Pedido próximo a entregar', 'Respuesta de soporte'])
            ->assertSee('{nombre}')
            ->assertSee('Solo un super-admin puede cambiar la configuración global.');
    }

    public function test_los_envios_del_mes_cuentan_solo_envios_reales_de_este_mes(): void
    {
        $stock = PlantillaCorreo::query()->where('clave', 'stock')->firstOrFail();

        foreach ([[false, 'enviado', 0], [false, 'enviado', 2], [true, 'enviado', 1], [false, 'fallido', 1]] as [$prueba, $estado, $dias]) {
            $envio = EnvioCorreo::query()->create(['plantilla_id' => $stock->getKey(), 'clave' => 'stock', 'destinatario' => 'a@b.gt', 'estado' => $estado, 'es_prueba' => $prueba]);
            DB::table('comunicacion.envios_correo')->where('id', $envio->getKey())->update(['created_at' => now()->startOfMonth()->addMinute()->addDays($dias)]);
        }

        // Uno del mes pasado no cuenta.
        $viejo = EnvioCorreo::query()->create(['plantilla_id' => $stock->getKey(), 'clave' => 'stock', 'destinatario' => 'a@b.gt']);
        DB::table('comunicacion.envios_correo')->where('id', $viejo->getKey())->update(['created_at' => now()->startOfMonth()->subDay()]);

        $this->pantalla(Correos::class)->assertSee('2 este mes')->assertSee('0 este mes');
    }

    public function test_editar_y_guardar_cambia_asunto_y_texto_y_deja_bitacora(): void
    {
        $this->pantalla(Correos::class)
            ->call('editar')
            ->assertSet('editando', true)
            ->set('plantillas.stock.asunto', 'Quedan pocas {existencia} de {insumo}')
            ->set('plantillas.stock.cuerpo', 'Hola {nombre}, revisá {insumo}.')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', false);

        $stock = PlantillaCorreo::query()->where('clave', 'stock')->firstOrFail();

        $this->assertSame('Quedan pocas {existencia} de {insumo}', $stock->asunto);
        $this->assertSame('Hola {nombre}, revisá {insumo}.', $stock->cuerpo);

        $registro = $this->bitacora('configuracion.correo')->sole();

        $this->assertSame('Cambió el correo «Aviso de stock bajo»', $registro->descripcion);
        $this->assertSame('Cambió: el asunto, el texto.', $registro->detalle);
        $this->assertCount(0, $this->bitacora('configuracion.correos'));
    }

    public function test_solo_se_pueden_usar_las_variables_de_la_lista(): void
    {
        $this->pantalla(Correos::class)
            ->call('editar')
            ->set('plantillas.recuperar.asunto', 'Hola {nombre} de {taller}')
            ->set('plantillas.recuperar.cuerpo', 'Entrá a {enlace} o a {sitio}')
            ->call('guardar')
            ->assertHasErrors(['plantillas.recuperar.asunto', 'plantillas.recuperar.cuerpo'])
            ->assertSee('Usá solo las variables de la lista: {nombre}, {enlace}. No existe {taller}.')
            ->assertSee('No existe {sitio}.')
            ->assertSet('editando', true);

        $this->assertSame('Restablecé tu contraseña de Crokis Pro', PlantillaCorreo::query()->where('clave', 'recuperar')->value('asunto'));
    }

    public function test_asunto_y_texto_no_pueden_quedar_vacios_ni_pasarse_de_largo(): void
    {
        $this->pantalla(Correos::class)
            ->call('editar')
            ->set('plantillas.entrega.asunto', '')
            ->set('plantillas.entrega.cuerpo', str_repeat('a', 2001))
            ->call('guardar')
            ->assertHasErrors(['plantillas.entrega.asunto' => 'required', 'plantillas.entrega.cuerpo' => 'max'])
            ->assertSee('El asunto no puede quedar vacío.');
    }

    public function test_un_correo_no_critico_se_apaga_y_se_vuelve_a_activar(): void
    {
        $pantalla = $this->pantalla(Correos::class)
            ->call('editar')
            ->call('alternar', 'entrega')
            ->assertSee('5 de 6 activos')
            ->assertSee('Volver a activar');

        // Mientras no se guarda, sigue activo en la base.
        $this->assertTrue(PlantillaCorreo::query()->where('clave', 'entrega')->value('activo'));

        $pantalla->call('guardar')->assertSet('editando', false)->assertSee('5 de 6 activos')->assertSee('Apagado');

        $this->assertFalse(PlantillaCorreo::query()->where('clave', 'entrega')->value('activo'));
        $this->assertSame('Cambió: lo apagó.', $this->bitacora('configuracion.correo')->sole()->detalle);

        $pantalla->call('editar')->call('alternar', 'entrega')->call('guardar');

        $this->assertTrue(PlantillaCorreo::query()->where('clave', 'entrega')->value('activo'));
    }

    public function test_un_correo_critico_no_se_apaga_ni_aunque_se_manipule_la_peticion(): void
    {
        $pantalla = $this->pantalla(Correos::class)->call('editar')->call('alternar', 'activacion');

        $this->assertTrue($pantalla->get('plantillas')['activacion']['activo']);

        $pantalla->set('plantillas.recuperar.activo', false)->call('guardar')->assertHasErrors('plantillas.recuperar.activo');

        $this->assertTrue(PlantillaCorreo::query()->where('clave', 'recuperar')->value('activo'));
        $this->assertCount(0, $this->bitacora('configuracion.correo'));
        $this->assertTrue(PlantillaCorreo::query()->where('clave', 'activacion')->value('activo'));
    }

    public function test_el_remitente_se_guarda_y_se_valida(): void
    {
        $this->pantalla(Correos::class)
            ->call('editar')
            ->set('remitenteNombre', '')
            ->set('remitenteCorreo', 'no es un correo')
            ->call('guardar')
            ->assertHasErrors(['remitenteNombre' => 'required', 'remitenteCorreo' => 'email'])
            ->set('remitenteNombre', 'Crokis Avisos')
            ->set('remitenteCorreo', 'Avisos@Crokis.com')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSee('Todos los correos salen como "Crokis Avisos &lt;avisos@crokis.com&gt;"', false);

        $this->assertSame('avisos@crokis.com', app(Ajustes::class)->get(Ajustes::REMITENTE_CORREO));
        $this->assertSame('Cambió: nombre del remitente, correo del remitente.', $this->bitacora('configuracion.correos')->sole()->detalle);
    }

    public function test_cancelar_descarta_el_borrador(): void
    {
        $this->pantalla(Correos::class)
            ->call('editar')
            ->set('plantillas.stock.asunto', 'Otro asunto')
            ->call('alternar', 'stock')
            ->call('cancelar')
            ->assertSet('editando', false)
            ->assertSet('plantillas.stock.asunto', 'Se está acabando {insumo} en {taller}')
            ->assertSet('plantillas.stock.activo', true);
    }

    public function test_la_busqueda_filtra_los_correos(): void
    {
        $this->pantalla(Correos::class)
            ->set('busqueda', 'contraseña')
            ->assertSee('Recuperar contraseña')
            ->assertDontSee('Aviso de stock bajo')
            ->set('busqueda', 'zzz')
            ->assertSee('Ningún correo coincide')
            ->set('busqueda', '')
            ->assertSee('Aviso de stock bajo');
    }

    public function test_enviar_prueba_manda_el_correo_con_datos_de_ejemplo_a_quien_lo_pide_y_lo_registra(): void
    {
        $pantalla = $this->pantalla(Correos::class)
            ->call('editar')
            ->set('plantillas.stock.asunto', 'Quedan pocas {existencia} de {insumo} en {taller}')
            ->call('enviarPrueba', 'stock')
            ->assertSet('pruebaDe', 'stock')
            ->assertSet('pruebaA', $this->admin->correo)
            ->assertSee('Te mandamos una prueba a '.$this->admin->correo.'.');

        $mensajes = app('mailer')->getSymfonyTransport()->messages();

        $this->assertCount(1, $mensajes);

        $correo = $mensajes->first()->getOriginalMessage();

        $this->assertSame('[Prueba] Quedan pocas 3 galones de Tinta blanca plastisol en Mono Branding', $correo->getSubject());
        $this->assertSame($this->admin->correo, $correo->getTo()[0]->getAddress());
        $this->assertStringContainsString("Hola {$this->admin->primerNombre()}, Tinta blanca plastisol llegó a su punto de reorden", (string) $correo->getHtmlBody());

        $envio = EnvioCorreo::query()->sole();

        $this->assertSame('stock', $envio->clave);
        $this->assertSame(PlantillaCorreo::query()->where('clave', 'stock')->value('id'), $envio->plantilla_id);
        $this->assertSame($this->admin->correo, $envio->destinatario);
        $this->assertTrue($envio->es_prueba);

        // La prueba no cuenta en «envíos este mes».
        $pantalla->assertSee('0 este mes');
    }

    public function test_la_prueba_valida_lo_que_se_esta_editando_y_solo_se_manda_editando(): void
    {
        $this->pantalla(Correos::class)->call('enviarPrueba', 'stock');
        $this->assertSame(0, EnvioCorreo::query()->count());

        $this->pantalla(Correos::class)
            ->call('editar')
            ->set('plantillas.stock.cuerpo', 'Hola {desconocida}')
            ->call('enviarPrueba', 'stock')
            ->assertHasErrors('plantillas.stock.cuerpo')
            ->assertSet('pruebaDe', null);
        $this->assertSame(0, EnvioCorreo::query()->count());

        $this->pantalla(Correos::class)->call('editar')->call('enviarPrueba', 'no-existe')->assertNotFound();
    }

    public function test_las_pruebas_tienen_limite_por_minuto(): void
    {
        RateLimiter::clear('prueba-de-correo:'.$this->admin->getKey());

        $pantalla = $this->pantalla(Correos::class)->call('editar');

        foreach (range(1, 5) as $n) {
            $pantalla->call('enviarPrueba', 'stock')->assertSet('avisoDePrueba', null);
        }

        $pantalla->call('enviarPrueba', 'stock')
            ->assertSet('avisoDePrueba', 'Mandaste varias pruebas seguidas. Esperá un minuto y volvé a probar.')
            ->assertSet('pruebaDe', null);

        $this->assertSame(5, EnvioCorreo::query()->count());
    }
}
