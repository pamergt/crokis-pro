<?php

namespace Tests\Feature\Pedidos;

use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Enums\ModoDeEnvio;
use App\Livewire\Taller\Pedidos\Detalle;
use App\Livewire\Taller\Pedidos\EntregasEnvio;
use App\Models\Comunicacion\Notificacion;
use App\Models\Finanzas\Pago;
use App\Models\Logistica\Envio;
use App\Models\Plataforma\Transportista;
use App\Models\Ventas\ArchivoArte;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PedidoDetalleTest extends TestCase
{
    use PruebaDePedidos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedidos();
        Storage::fake('local');
    }

    // --- Acceso ----------------------------------------------------------------

    public function test_entran_al_detalle_quienes_ven_pedidos_y_el_operario_solo_el_que_tiene_asignado(): void
    {
        $pedido = $this->pedido(['producto' => 'Camisas del detalle']);
        $asignado = $this->pedido(['asignado' => $this->operario, 'estado' => EstadoPedido::EnProduccion]);

        foreach ([$this->dueno, $this->gerente, $this->ventas] as $persona) {
            $this->entrarComo($persona, $this->taller)->get(route('taller.pedidos.detalle', $pedido))->assertOk()->assertSee('PD-1001')->assertSee('Camisas del detalle');
        }

        $this->entrarComo($this->operario, $this->taller)->get(route('taller.pedidos.detalle', $asignado))->assertOk()->assertSee('PD-1002');
        $this->entrarComo($this->operario, $this->taller)->get(route('taller.pedidos.detalle', $pedido))->assertNotFound();
    }

    public function test_el_pedido_de_otro_taller_es_404(): void
    {
        $ajeno = $this->crearTaller()->refresh();
        [$clienteAjeno] = $this->clienteYServicio($ajeno, 'Cliente Ajeno');
        $delAjeno = $this->pedido(['taller' => $ajeno, 'cliente' => $clienteAjeno]);

        $this->entrarComo($this->dueno, $this->taller)->get(route('taller.pedidos.detalle', $delAjeno->uuid))->assertNotFound();

        $this->como($this->dueno);
        Livewire::test(Detalle::class, ['pedido' => $delAjeno->uuid])->assertNotFound();
    }

    public function test_el_detalle_solo_se_abre_por_uuid(): void
    {
        $pedido = $this->pedido();

        $this->entrarComo($this->dueno, $this->taller)->get('/pedidos/'.$pedido->getKey())->assertNotFound();
    }

    // --- Datos -----------------------------------------------------------------

    public function test_muestra_la_especificacion_las_tallas_en_su_orden_y_las_tarjetas_del_cliente(): void
    {
        $pedido = $this->pedido(['cantidad' => 300, 'tallas' => ['XL' => 30, 'M' => 120, 'S' => 60, 'L' => 90]]);

        $this->como($this->gerente);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])
            ->assertSee('Serigrafía · 2 tintas')
            ->assertSee('Camisas cuello redondo')
            ->assertSee('300 piezas')
            ->assertSee('S 60 · M 120 · L 90 · XL 30')
            ->assertSee('Colegio Belén')
            ->assertSee('Ana Gómez · 5548 2210')
            ->assertSee('50% de anticipo')
            ->assertSee('Creado el')
            ->assertSee('Lo retiran en el taller')
            ->assertSee('Todavía no hay arte para este pedido.')
            ->assertSee('Sin asignar');
    }

    public function test_muestra_costos_y_margen_solo_con_pedidos_ver_precios(): void
    {
        $pedido = $this->pedido(['cantidad' => 1, 'precio' => 1_400_000, 'costos' => [540_000, 310_000]]);
        Pago::query()->create(['taller_id' => $this->taller->getKey(), 'pedido_id' => $pedido->getKey(), 'tipo' => 'anticipo', 'monto_centavos' => 400_000, 'fecha' => now()->toDateString(), 'forma' => 'efectivo', 'concepto' => 'Anticipo']);

        foreach ([$this->dueno, $this->gerente, $this->ventas] as $persona) {
            $this->como($persona);
            Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])
                ->assertSee('Costos')
                ->assertSee('Q 5,400.00')
                ->assertSee('Q 3,100.00')
                ->assertSee('Q 14,000.00')
                ->assertSee('Q 5,500.00 · 39%')
                ->assertSee('Saldo pendiente')
                ->assertSee('Q 10,000.00');
        }

        $conAsignacion = $this->pedido(['asignado' => $this->operario, 'cantidad' => 1, 'precio' => 1_400_000, 'costos' => [540_000, 310_000], 'estado' => EstadoPedido::EnProduccion]);
        $this->como($this->operario);
        Livewire::test(Detalle::class, ['pedido' => $conAsignacion->uuid])
            ->assertDontSee('Costos')
            ->assertDontSee('Margen')
            ->assertDontSee('Q 14,000.00')
            ->assertDontSee('Saldo pendiente')
            ->assertDontSee('Ana Gómez')
            ->assertSee('Estación 2')
            ->assertSee($this->operario->nombre);
    }

    public function test_sin_costos_cargados_muestra_una_raya_y_no_inventa_el_margen(): void
    {
        $pedido = $this->pedido();

        $this->como($this->dueno);
        $costos = Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->viewData('datos')['costos'];

        $this->assertSame(['—', '—', 'Q 3,840.00', '—'], array_column($costos, 'valor'));
    }

    public function test_el_ultimo_paso_del_pedido_abierto_es_el_actual_y_el_cerrado_no_tiene_paso_pendiente(): void
    {
        $abierto = $this->pedido(['estado' => EstadoPedido::Aprobado]);
        $vencido = $this->pedido(['fecha_entrega' => CarbonImmutable::now()->subDays(5)->toDateString()]);
        $cerrado = $this->pedido(['estado' => EstadoPedido::EntregadoEnTaller]);

        $this->como($this->dueno);

        $pasos = Livewire::test(Detalle::class, ['pedido' => $abierto->uuid])->viewData('datos')['historial'];
        $this->assertSame(['actual', 'pendiente'], array_column($pasos, 'estado'));
        $this->assertStringStartsWith('Programada para', $pasos[1]['meta']);

        $pasos = Livewire::test(Detalle::class, ['pedido' => $vencido->uuid])->viewData('datos')['historial'];
        $this->assertStringStartsWith('Debía entregarse el', $pasos[1]['meta']);

        $pasos = Livewire::test(Detalle::class, ['pedido' => $cerrado->uuid])->viewData('datos')['historial'];
        $this->assertSame(['hecho'], array_column($pasos, 'estado'));
    }

    public function test_un_pedido_a_domicilio_cerrado_se_lee_entregado(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::EntregadoEnTaller, 'forma_entrega' => 'domicilio']);

        $this->como($this->dueno);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->assertSee('Entregado')->assertDontSee('Entregado en taller')->assertSee('Sale a domicilio');
    }

    // --- Acciones del flujo ----------------------------------------------------

    public function test_las_acciones_dependen_del_estado_y_del_permiso(): void
    {
        $casos = [
            [$this->dueno, ['estado' => EstadoPedido::Recibido], ['Cotizar', 'Rechazar']],
            [$this->ventas, ['estado' => EstadoPedido::Recibido], ['Cotizar', 'Rechazar']],
            [$this->gerente, ['estado' => EstadoPedido::Aprobado, 'mockup' => EstadoMockup::Aprobado], ['Mandar a producción', 'Volver a «Recibido»']],
            [$this->ventas, ['estado' => EstadoPedido::Aprobado], []],
            [$this->gerente, ['estado' => EstadoPedido::EnProduccion], ['Marcar como listo', 'Volver a «Aprobado»']],
            [$this->operario, ['estado' => EstadoPedido::EnProduccion, 'asignado' => $this->operario], ['Marcar como listo']],
            [$this->gerente, ['estado' => EstadoPedido::Listo], ['Marcar listo para entregar', 'Volver a «En producción»']],
            [$this->gerente, ['estado' => EstadoPedido::ListoParaEntregar], ['Entregado en taller', 'Volver a «Listo»']],
            [$this->gerente, ['estado' => EstadoPedido::EntregadoEnTaller], []],
            [$this->ventas, ['estado' => EstadoPedido::Borrador], ['Registrar pedido']],
            [$this->gerente, ['estado' => EstadoPedido::Borrador], ['Registrar pedido']],
            [$this->gerente, ['estado' => EstadoPedido::Rechazado], []],
        ];

        foreach ($casos as $posicion => [$persona, $atributos, $esperadas]) {
            $pedido = $this->pedido($atributos);
            $this->como($persona);

            $acciones = Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->viewData('acciones');

            $this->assertSame($esperadas, array_column($acciones, 'etiqueta'), "caso {$posicion}");
        }
    }

    public function test_un_pedido_a_domicilio_listo_para_entregar_abre_el_panel_del_envio_en_vez_de_cerrarse(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::ListoParaEntregar, 'forma_entrega' => 'domicilio']);
        $this->como($this->gerente);

        $prueba = Livewire::test(Detalle::class, ['pedido' => $pedido->uuid]);

        $this->assertSame(['Registrar guía', 'Volver a «Listo»'], array_column($prueba->viewData('acciones'), 'etiqueta'));
        $prueba->assertSeeLivewire(EntregasEnvio::class)->assertSeeHtml('abrir-envio');

        // Con la guía registrada el botón dice «Ver envío».
        $transportista = Transportista::query()->firstOrCreate(['clave' => 'cargo'], ['nombre' => 'Cargo Expreso', 'activo' => true, 'es_base' => true, 'es_fijo' => false, 'orden' => 0]);
        (new Envio(['taller_id' => $this->taller->getKey(), 'pedido_id' => $pedido->getKey(), 'modo' => ModoDeEnvio::Nacional, 'transportista_id' => $transportista->getKey(), 'guia' => 'CE-884120', 'paga' => 'cliente']))->forceFill(['fase' => FaseDeEnvio::GuiaGenerada])->save();

        $this->assertSame('Ver envío', Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->viewData('acciones')[0]['etiqueta']);

        // Los que retira el cliente no llevan el panel.
        $retira = $this->pedido(['estado' => EstadoPedido::ListoParaEntregar]);
        Livewire::test(Detalle::class, ['pedido' => $retira->uuid])->assertDontSeeLivewire(EntregasEnvio::class);
    }

    public function test_cambia_el_estado_desde_el_detalle_y_el_servidor_decide(): void
    {
        $pedido = $this->pedido();
        $this->como($this->dueno);
        $prueba = Livewire::test(Detalle::class, ['pedido' => $pedido->uuid]);

        $prueba->call('cambiarEstado', 'aprobado')->assertHasNoErrors()->assertSee('Cotizado y aprobado')->assertSee('Mandar a producción');
        $this->assertSame(EstadoPedido::Aprobado, $pedido->fresh()->estado);

        // Un botón viejo o un valor inventado no mueven nada y dicen por qué.
        $prueba->call('cambiarEstado', 'listo')->assertHasErrors('estado')->assertSee('un paso a la vez');
        $prueba->call('cambiarEstado', 'volando')->assertStatus(422);
        $this->assertSame(EstadoPedido::Aprobado, $pedido->fresh()->estado);
    }

    public function test_ventas_no_manda_a_produccion_aunque_llame_a_la_accion(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::Aprobado]);
        $this->como($this->ventas);

        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->call('cambiarEstado', 'en_produccion')->assertHasErrors('estado')->assertSee('No tenés permiso');

        $this->assertSame(EstadoPedido::Aprobado, $pedido->fresh()->estado);
    }

    public function test_devolver_un_paso_deja_una_linea_en_la_linea_de_tiempo(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::Listo]);
        $this->como($this->gerente);

        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])
            ->call('cambiarEstado', 'en_produccion')
            ->assertSee('Regresó a «En producción»')
            ->assertSee('Corrección: estaba en «Listo»');
    }

    public function test_un_borrador_se_registra_y_pasa_a_recibido(): void
    {
        $borrador = $this->pedido(['estado' => EstadoPedido::Borrador]);
        $this->como($this->ventas);

        Livewire::test(Detalle::class, ['pedido' => $borrador->uuid])
            ->assertSee('Borrador')
            ->call('registrar')
            ->assertSee('quedó registrado')
            ->assertSee('Recibido');

        $this->assertSame(EstadoPedido::Recibido, $borrador->fresh()->estado);

        // Ya registrado, «registrar» no hace nada más.
        Livewire::test(Detalle::class, ['pedido' => $borrador->uuid])->call('registrar')->assertHasErrors('estado');
    }

    // --- Mockup ------------------------------------------------------------------

    public function test_sube_envia_y_aprueba_el_mockup_y_avisa_al_equipo(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::Aprobado]);
        $this->como($this->ventas);
        $prueba = Livewire::test(Detalle::class, ['pedido' => $pedido->uuid]);

        $prueba->assertSee('Sin mockup')->assertSee('Subir mockup');

        $prueba->set('mockupNuevo', UploadedFile::fake()->image('mockup.png'))->assertHasNoErrors()->assertSee('Esperando aprobación')->assertSee('Subir nueva versión');

        $version = Mockup::query()->where('pedido_id', $pedido->id)->sole();
        $this->assertSame([1, EstadoMockup::EsperandoAprobacion, null], [$version->version, $version->estado, $version->enviado_at]);
        Storage::disk('local')->assertExists($version->archivo_ruta);
        $this->assertStringStartsWith("pedidos/{$pedido->uuid}/mockups/", $version->archivo_ruta);

        $prueba->call('enviarMockup')->assertSee('Se lo mandaste al cliente');
        $this->assertNotNull($version->fresh()->enviado_at);

        $prueba->call('aprobarMockup')->assertSee('Aprobado por el cliente')->assertSee('Arte y mockup listos')->assertDontSee('Marcar como aprobado');
        $this->assertSame(EstadoMockup::Aprobado, $version->fresh()->estado);
        $this->assertNotNull($version->fresh()->aprobado_at);

        // Les llega a quien mueve el flujo y no a quien lo registró.
        $avisados = Notificacion::query()->where('tipo', 'pedido.mockup_aprobado')->pluck('usuario_id')->all();
        $this->assertEqualsCanonicalizing([$this->dueno->id, $this->gerente->id], $avisados);

        $prueba->call('aprobarMockup')->assertHasErrors('mockup');
    }

    public function test_una_version_nueva_vuelve_a_esperar_aprobacion(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::Aprobado, 'mockup' => EstadoMockup::Aprobado]);
        $this->como($this->ventas);

        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])
            ->assertSee('Aprobado por el cliente')
            ->set('mockupNuevo', UploadedFile::fake()->image('v2.jpg'))
            ->assertSee('Esperando aprobación');

        $this->assertSame([1, 2], Mockup::query()->where('pedido_id', $pedido->id)->orderBy('version')->pluck('version')->all());
        $this->assertSame(EstadoMockup::Aprobado, Mockup::query()->where('version', 1)->first()->estado, 'la versión vieja conserva lo que respondió el cliente');
    }

    public function test_el_mockup_solo_acepta_imagenes_y_solo_a_quien_gestiona(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::Aprobado, 'asignado' => $this->operario]);

        $this->como($this->ventas);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])
            ->set('mockupNuevo', UploadedFile::fake()->create('mockup.svg', 10, 'image/svg+xml'))->assertSee('imagen PNG, JPG o WebP')
            ->set('mockupNuevo', UploadedFile::fake()->create('mockup.exe', 10))->assertSee('imagen PNG, JPG o WebP')
            ->set('mockupNuevo', UploadedFile::fake()->create('mockup.png', 21_000, 'image/png'))->assertSee('La imagen puede pesar hasta 20 MB.');
        $this->assertSame(0, Mockup::query()->count());

        $this->como($this->operario);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->assertDontSee('Subir mockup');
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->set('mockupNuevo', UploadedFile::fake()->image('x.png'))->assertForbidden();
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->call('enviarMockup')->assertForbidden();
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->call('aprobarMockup')->assertForbidden();
        $this->assertSame(0, Mockup::query()->count());
    }

    public function test_el_mockup_de_un_pedido_cerrado_no_se_toca(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::EntregadoEnTaller, 'mockup' => EstadoMockup::Aprobado]);
        $this->como($this->dueno);

        $prueba = Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->assertDontSee('Subir nueva versión');
        $prueba->call('enviarMockup')->assertHasErrors('mockup');
        $prueba->set('mockupNuevo', UploadedFile::fake()->image('tarde.png'))->assertHasErrors('mockup');

        $this->assertSame(1, Mockup::query()->where('pedido_id', $pedido->id)->count());
    }

    // --- Arte ---------------------------------------------------------------------

    public function test_sube_arte_al_disco_privado_bajo_el_uuid_del_pedido(): void
    {
        $pedido = $this->pedido();
        $this->como($this->ventas);

        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])
            ->set('arteNuevo', [UploadedFile::fake()->create('logo final.pdf', 120, 'application/pdf'), UploadedFile::fake()->create('escudo.svg', 5, 'image/svg+xml')])
            ->assertHasNoErrors()
            ->assertSee('logo final.pdf')
            ->assertSee('escudo.svg')
            ->assertSee('Subir otro archivo')
            ->assertSee('Arte subido (2 archivos)');

        $archivos = ArchivoArte::query()->orderBy('id')->get();
        $this->assertCount(2, $archivos);

        foreach ($archivos as $archivo) {
            $this->assertStringStartsWith("pedidos/{$pedido->uuid}/", $archivo->ruta);
            $this->assertStringNotContainsString($archivo->nombre, $archivo->ruta, 'el nombre en disco es aleatorio');
            Storage::disk('local')->assertExists($archivo->ruta);
            Storage::disk('public')->assertMissing($archivo->ruta);
        }

        $this->assertSame(['logo final.pdf', 'escudo.svg'], $archivos->pluck('nombre')->all());
        $this->assertSame($this->ventas->id, $archivos->first()->subido_por_id);
    }

    public function test_el_arte_valida_tipo_y_cantidad_y_solo_lo_sube_quien_gestiona(): void
    {
        $pedido = $this->pedido(['asignado' => $this->operario]);

        $this->como($this->ventas);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])
            ->set('arteNuevo', [UploadedFile::fake()->create('virus.exe', 10)])->assertSee('vector')
            ->set('arteNuevo', [UploadedFile::fake()->create('pagina.html', 10, 'text/html')])->assertSee('vector')
            ->set('arteNuevo', array_map(fn (int $n) => UploadedFile::fake()->create("a{$n}.pdf", 1), range(1, 11)))->assertSee('hasta 10 archivos');
        $this->assertSame(0, ArchivoArte::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->como($this->operario);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->assertDontSee('Subir arte')
            ->set('arteNuevo', [UploadedFile::fake()->create('logo.pdf', 10)])->assertForbidden();
        $this->assertSame(0, ArchivoArte::query()->count());
    }

    public function test_se_quita_un_archivo_de_arte_y_sale_del_disco(): void
    {
        $pedido = $this->pedido();
        $this->como($this->ventas);
        $prueba = Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->set('arteNuevo', [UploadedFile::fake()->create('logo.pdf', 10)]);
        $archivo = ArchivoArte::query()->sole();

        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->call('quitarArte', 'no-es-uuid')->assertNotFound();
        $prueba->call('quitarArte', $archivo->uuid)->assertSee('Todavía no hay arte para este pedido.');

        $this->assertSame(0, ArchivoArte::query()->count());
        Storage::disk('local')->assertMissing($archivo->ruta);
    }

    // --- Descarga ----------------------------------------------------------------

    public function test_el_arte_se_descarga_solo_por_la_ruta_autorizada_y_como_adjunto(): void
    {
        $pedido = $this->pedido(['asignado' => $this->operario, 'estado' => EstadoPedido::EnProduccion]);
        $otro = $this->pedido(['estado' => EstadoPedido::EnProduccion]);
        $this->como($this->ventas);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->set('arteNuevo', [UploadedFile::fake()->createWithContent('logo-belen.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')]);
        $archivo = ArchivoArte::query()->sole();

        $url = route('taller.pedidos.arte', [$pedido->uuid, $archivo->uuid]);
        $this->assertStringNotContainsString('storage', $url);

        $respuesta = $this->entrarComo($this->dueno, $this->taller)->get($url)->assertOk()->assertDownload('logo-belen.svg');
        $this->assertSame('nosniff', $respuesta->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('attachment', $respuesta->headers->get('Content-Disposition'));
        $this->entrarComo($this->operario, $this->taller)->get($url)->assertOk();

        // No se llega al archivo por el pedido equivocado, por un id numérico ni sin el permiso del pedido.
        $this->entrarComo($this->dueno, $this->taller)->get(route('taller.pedidos.arte', [$otro->uuid, $archivo->uuid]))->assertNotFound();
        $this->entrarComo($this->dueno, $this->taller)->get('/pedidos/'.$pedido->uuid.'/arte/'.$archivo->getKey())->assertNotFound();
    }

    public function test_un_operario_sin_el_pedido_asignado_y_otro_taller_no_descargan_el_arte(): void
    {
        $otroTaller = $this->crearTaller()->refresh();
        $pedido = $this->pedido(['estado' => EstadoPedido::EnProduccion]);
        $this->como($this->ventas);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->set('arteNuevo', [UploadedFile::fake()->create('logo.pdf', 10)]);
        $archivo = ArchivoArte::query()->sole();
        $url = route('taller.pedidos.arte', [$pedido->uuid, $archivo->uuid]);

        $this->entrarComo($this->operario, $this->taller)->get($url)->assertNotFound();

        $this->entrarComo($this->duenoDe($otroTaller), $otroTaller)->get($url)->assertNotFound();
    }

    public function test_el_archivo_que_ya_no_esta_en_el_disco_da_404(): void
    {
        $pedido = $this->pedido();
        $this->como($this->ventas);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->set('arteNuevo', [UploadedFile::fake()->create('logo.pdf', 10)]);
        $archivo = ArchivoArte::query()->sole();
        Storage::disk('local')->delete($archivo->ruta);

        $this->entrarComo($this->dueno, $this->taller)->get(route('taller.pedidos.arte', [$pedido->uuid, $archivo->uuid]))->assertNotFound();
    }

    public function test_la_imagen_del_mockup_se_muestra_por_su_ruta_autorizada(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::Aprobado]);
        $this->como($this->ventas);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->set('mockupNuevo', UploadedFile::fake()->image('mockup.png'));

        $url = route('taller.pedidos.mockup', [$pedido->uuid, 1]);

        $this->entrarComo($this->ventas, $this->taller)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->entrarComo($this->operario, $this->taller)->get($url)->assertNotFound();
        $this->entrarComo($this->dueno, $this->taller)->get(route('taller.pedidos.mockup', [$pedido->uuid, 2]))->assertNotFound();
        $this->como($this->dueno);
        Livewire::test(Detalle::class, ['pedido' => $pedido->uuid])->assertSeeHtml($url);
    }
}
