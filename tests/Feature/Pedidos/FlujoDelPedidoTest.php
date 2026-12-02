<?php

namespace Tests\Feature\Pedidos;

use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Enums\ModoDeEnvio;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Servicio;
use App\Models\Logistica\Envio;
use App\Models\Plataforma\Transportista;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Services\Pedidos\FlujoDelPedido;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FlujoDelPedidoTest extends TestCase
{
    use PruebaDePedidos;

    private FlujoDelPedido $flujo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedidos();
        $this->flujo = app(FlujoDelPedido::class);
    }

    public function test_un_pedido_que_retira_el_cliente_avanza_un_paso_a_la_vez_hasta_cerrarse(): void
    {
        $pedido = $this->pedido();
        $this->como($this->dueno);

        foreach ([EstadoPedido::Aprobado, EstadoPedido::EnProduccion, EstadoPedido::Listo, EstadoPedido::ListoParaEntregar] as $destino) {
            $pedido = $this->flujo->mover($pedido, $destino, $this->dueno);

            $this->assertSame($destino, $pedido->fresh()->estado);
            $this->assertNull($pedido->fresh()->entregado_at, 'solo el cierre fija la entrega');
        }

        $pedido = $this->flujo->mover($pedido, EstadoPedido::EntregadoEnTaller, $this->dueno)->fresh();

        $this->assertSame(EstadoPedido::EntregadoEnTaller, $pedido->estado);
        $this->assertNotNull($pedido->entregado_at);
        $this->assertSame(
            ['Pedido recibido', 'Cotizado y aprobado', 'En producción', 'Pedido listo', 'Listo para entregar', 'Entregado en taller'],
            $pedido->historial()->pluck('etiqueta')->all(),
        );
        $this->assertSame($this->dueno->id, $pedido->historial()->get()->last()->usuario_id);
    }

    public function test_no_se_salta_pasos_ni_se_pasa_al_mismo_estado(): void
    {
        $pedido = $this->pedido();
        $this->como($this->dueno);

        $this->assertNoSePuede($pedido, EstadoPedido::Listo, 'un paso a la vez');
        $this->assertNoSePuede($pedido, EstadoPedido::EntregadoEnTaller, 'un paso a la vez');
        $this->assertNoSePuede($pedido, EstadoPedido::Recibido, 'ya está en');
        $this->assertNoSePuede($pedido, EstadoPedido::Borrador, 'un paso a la vez');
        $this->assertSame(EstadoPedido::Recibido, $pedido->fresh()->estado);
        $this->assertSame(1, $pedido->historial()->count(), 'un intento fallido no deja líneas de historial');
    }

    public function test_un_pedido_a_domicilio_no_se_cierra_desde_el_tablero(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::ListoParaEntregar, 'forma_entrega' => 'domicilio']);
        $this->como($this->dueno);

        $this->assertNoSePuede($pedido, EstadoPedido::EntregadoEnTaller, 'Entregas');
        $this->assertSame([EstadoPedido::Listo], $this->flujo->destinos($pedido, $this->dueno), 'solo puede volver un paso');
    }

    public function test_un_recibido_se_rechaza_y_solo_un_recibido(): void
    {
        $this->como($this->dueno);

        $rechazado = $this->flujo->mover($this->pedido(), EstadoPedido::Rechazado, $this->dueno)->fresh();
        $this->assertSame(EstadoPedido::Rechazado, $rechazado->estado);
        $this->assertSame('Pedido rechazado', $rechazado->historial()->get()->last()->etiqueta);

        $this->assertNoSePuede($this->pedido(['estado' => EstadoPedido::Aprobado]), EstadoPedido::Rechazado, 'recién recibido');
        $this->assertNoSePuede($rechazado, EstadoPedido::Recibido, 'rechazado');
        $this->assertNoSePuede($rechazado, EstadoPedido::Aprobado, 'rechazado');
    }

    public function test_un_borrador_y_un_pedido_entregado_no_se_mueven(): void
    {
        $this->como($this->dueno);
        $borrador = $this->pedido(['estado' => EstadoPedido::Borrador]);
        $entregado = $this->pedido(['estado' => EstadoPedido::EntregadoEnTaller]);

        $this->assertNoSePuede($borrador, EstadoPedido::Recibido, 'borrador');
        $this->assertNoSePuede($borrador, EstadoPedido::Rechazado, 'borrador');
        $this->assertNoSePuede($entregado, EstadoPedido::ListoParaEntregar, 'ya se entregó');
        $this->assertSame([], $this->flujo->destinos($borrador, $this->dueno));
        $this->assertSame([], $this->flujo->destinos($entregado, $this->dueno));
    }

    public function test_un_pedido_entregado_a_domicilio_por_entregas_tampoco_se_mueve(): void
    {
        $this->como($this->dueno);
        $pedido = $this->pedido(['estado' => EstadoPedido::ListoParaEntregar, 'forma_entrega' => 'domicilio']);
        $pedido->forceFill(['entregado_at' => now()])->save();

        $this->assertNoSePuede($pedido->refresh(), EstadoPedido::Listo, 'ya se entregó');
    }

    public function test_se_puede_devolver_un_paso_y_queda_registro_en_el_historial_y_la_bitacora(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::Listo]);
        $this->como($this->gerente);

        $pedido = $this->flujo->mover($pedido, EstadoPedido::EnProduccion, $this->gerente)->fresh();

        $this->assertSame(EstadoPedido::EnProduccion, $pedido->estado);

        $linea = $pedido->historial()->get()->last();
        $this->assertSame('Regresó a «En producción»', $linea->etiqueta);
        $this->assertSame('Corrección: estaba en «Listo»', $linea->detalle);
        $this->assertSame([$this->gerente->id, 'listo', 'en_produccion'], [$linea->usuario_id, $linea->estado_anterior, $linea->estado_nuevo]);

        $registro = RegistroAuditoria::query()->where('evento', 'pedido.retroceso')->sole();
        $this->assertSame($this->gerente->id, $registro->usuario_id);
        $this->assertSame($this->taller->id, $registro->taller_id);

        $this->assertNoSePuede($this->pedido(['estado' => EstadoPedido::Listo]), EstadoPedido::Aprobado, 'un paso a la vez');
        $this->assertNoSePuede($this->pedido(), EstadoPedido::Borrador, 'un paso a la vez');
    }

    public function test_cerrar_y_rechazar_tambien_quedan_en_la_bitacora(): void
    {
        $this->como($this->dueno);

        $this->flujo->mover($this->pedido(), EstadoPedido::Rechazado, $this->dueno);
        $this->flujo->mover($this->pedido(['estado' => EstadoPedido::ListoParaEntregar]), EstadoPedido::EntregadoEnTaller, $this->dueno);

        $this->assertSame(['pedido.entregado', 'pedido.rechazado'], RegistroAuditoria::query()->where('categoria', 'pedido')->orderBy('evento')->pluck('evento')->all());
    }

    public function test_ventas_cotiza_y_rechaza_pero_no_mueve_el_resto_del_flujo(): void
    {
        $this->como($this->ventas);

        $this->assertSame(EstadoPedido::Aprobado, $this->flujo->mover($this->pedido(), EstadoPedido::Aprobado, $this->ventas)->fresh()->estado);
        $this->assertSame(EstadoPedido::Rechazado, $this->flujo->mover($this->pedido(), EstadoPedido::Rechazado, $this->ventas)->fresh()->estado);

        $aprobado = $this->pedido(['estado' => EstadoPedido::Aprobado]);
        $this->assertNoSePuede($aprobado, EstadoPedido::EnProduccion, 'permiso');
        $this->assertNoSePuede($aprobado, EstadoPedido::Recibido, 'permiso');
        $this->assertSame([], $this->flujo->destinos($aprobado, $this->ventas));
        $this->assertEqualsCanonicalizing([EstadoPedido::Aprobado, EstadoPedido::Rechazado], $this->flujo->destinos($this->pedido(), $this->ventas));
    }

    public function test_el_operario_solo_marca_listo_lo_que_tiene_asignado(): void
    {
        $suyo = $this->pedido(['estado' => EstadoPedido::EnProduccion, 'asignado' => $this->operario]);
        $ajeno = $this->pedido(['estado' => EstadoPedido::EnProduccion]);
        $this->como($this->operario);

        $this->assertSame([EstadoPedido::Listo], $this->flujo->destinos($suyo, $this->operario));
        $this->assertSame(EstadoPedido::Listo, $this->flujo->mover($suyo, EstadoPedido::Listo, $this->operario)->fresh()->estado);

        $this->assertNoSePuede($ajeno, EstadoPedido::Listo, 'acceso');
        $this->assertSame(EstadoPedido::EnProduccion, $ajeno->fresh()->estado);

        // Ni retrocede ni avanza lo que no es terminar su trabajo.
        $otro = $this->pedido(['estado' => EstadoPedido::Aprobado, 'asignado' => $this->operario]);
        $this->assertNoSePuede($otro, EstadoPedido::EnProduccion, 'permiso');
        $this->assertNoSePuede($suyo->refresh(), EstadoPedido::EnProduccion, 'permiso');
    }

    public function test_no_se_manda_a_producion_lo_que_el_cliente_no_aprobo(): void
    {
        $this->como($this->dueno);
        $esperando = $this->pedido(['estado' => EstadoPedido::Aprobado, 'mockup' => EstadoMockup::EsperandoAprobacion]);
        $aprobado = $this->pedido(['estado' => EstadoPedido::Aprobado, 'mockup' => EstadoMockup::Aprobado]);

        $this->assertNoSePuede($esperando, EstadoPedido::EnProduccion, 'no aprobó el mockup');
        $this->assertSame(EstadoPedido::EnProduccion, $this->flujo->mover($aprobado, EstadoPedido::EnProduccion, $this->dueno)->fresh()->estado);
    }

    public function test_un_servicio_que_requiere_mockup_no_entra_a_produccion_sin_uno_aprobado(): void
    {
        $this->como($this->dueno);
        $pedido = $this->pedido(['estado' => EstadoPedido::Aprobado]);

        // Sin mockup y con el servicio exigiéndolo: no entra, y el motivo dice cómo resolverlo.
        Servicio::query()->whereKey($pedido->items()->firstOrFail()->servicio_id)->update(['requiere_mockup' => true]);
        $this->assertNoSePuede($pedido, EstadoPedido::EnProduccion, 'necesita un mockup aprobado');
        $this->assertStringContainsString('necesita un mockup aprobado', (string) $this->flujo->motivoParaEntrarAProduccion($pedido));

        // Si el servicio no lo pide, entra sin mockup.
        Servicio::query()->whereKey($pedido->items()->firstOrFail()->servicio_id)->update(['requiere_mockup' => false]);
        $this->assertNull($this->flujo->motivoParaEntrarAProduccion($pedido->refresh()));
        $this->assertSame(EstadoPedido::EnProduccion, $this->flujo->mover($pedido, EstadoPedido::EnProduccion, $this->dueno)->fresh()->estado);
    }

    public function test_programar_un_pedido_aprobado_lo_manda_a_produccion_una_sola_vez(): void
    {
        $this->como($this->dueno);
        $pedido = $this->pedido(['estado' => EstadoPedido::Aprobado]);

        $this->flujo->entrarAProduccionAlProgramar($pedido, $this->dueno);

        $this->assertSame(EstadoPedido::EnProduccion, $pedido->fresh()->estado);
        $this->assertSame(EstadoPedido::EnProduccion, $pedido->estado, 'el modelo que se pasó queda al día');

        $this->flujo->entrarAProduccionAlProgramar($pedido->refresh(), $this->dueno);
        $this->assertSame(1, PedidoHistorial::query()->where('pedido_id', $pedido->getKey())->where('evento', 'pedido.en_produccion')->count());

        // Lo que no está aprobado no cambia.
        $recibido = $this->pedido();
        $this->flujo->entrarAProduccionAlProgramar($recibido, $this->dueno);
        $this->assertSame(EstadoPedido::Recibido, $recibido->fresh()->estado);
    }

    public function test_los_destinos_ofrecidos_dependen_del_estado_y_del_permiso(): void
    {
        $this->como($this->dueno);

        $this->assertEqualsCanonicalizing([EstadoPedido::Aprobado, EstadoPedido::Rechazado], $this->flujo->destinos($this->pedido(), $this->dueno));
        $this->assertEqualsCanonicalizing([EstadoPedido::EnProduccion, EstadoPedido::Recibido], $this->flujo->destinos($this->pedido(['estado' => EstadoPedido::Aprobado]), $this->dueno));
        $this->assertEqualsCanonicalizing(
            [EstadoPedido::EntregadoEnTaller, EstadoPedido::Listo],
            $this->flujo->destinos($this->pedido(['estado' => EstadoPedido::ListoParaEntregar]), $this->dueno),
        );
    }

    public function test_dos_personas_moviendo_el_mismo_pedido_la_segunda_ve_el_estado_ya_cambiado(): void
    {
        $pedido = $this->pedido();
        $this->como($this->dueno);

        $this->flujo->mover($pedido, EstadoPedido::Aprobado, $this->dueno);

        // El modelo de la segunda persona quedó viejo (recibido): el flujo vuelve a leer el estado real.
        $this->assertNoSePuede($pedido, EstadoPedido::Aprobado, 'ya está en');
        $this->assertSame(2, $pedido->historial()->count());
    }

    public function test_un_pedido_a_domicilio_se_cierra_por_entrega_cuando_su_envio_llego(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::ListoParaEntregar, 'forma_entrega' => 'domicilio']);
        $this->como($this->gerente);
        $this->envio($pedido, FaseDeEnvio::Entregado);

        $this->flujo->cerrarPorEntrega($pedido, $this->gerente);

        $cerrado = $pedido->fresh();
        $this->assertSame(EstadoPedido::EntregadoEnTaller, $cerrado->estado);
        $this->assertNotNull($cerrado->entregado_at);
        $this->assertSame('Entregado', $cerrado->etiquetaDeEstado());
        $this->assertSame('Entregado al cliente', $cerrado->historial()->get()->last()->etiqueta);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'pedido.entregado')->count());

        // Idempotente: Entregas puede avisar dos veces sin duplicar el cierre.
        $this->flujo->cerrarPorEntrega($cerrado, $this->gerente);

        $this->assertSame(2, $cerrado->historial()->count());
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'pedido.entregado')->count());
    }

    public function test_cerrar_por_entrega_solo_vale_para_domicilio_con_el_envio_entregado(): void
    {
        $this->como($this->gerente);

        $retira = $this->pedido(['estado' => EstadoPedido::ListoParaEntregar]);
        $sinEnvio = $this->pedido(['estado' => EstadoPedido::ListoParaEntregar, 'forma_entrega' => 'domicilio']);
        $enCamino = $this->pedido(['estado' => EstadoPedido::ListoParaEntregar, 'forma_entrega' => 'domicilio']);
        $this->envio($enCamino, FaseDeEnvio::EnTransito);
        $enProduccion = $this->pedido(['estado' => EstadoPedido::EnProduccion, 'forma_entrega' => 'domicilio']);
        $this->envio($enProduccion, FaseDeEnvio::Entregado);

        foreach ([[$retira, 'a domicilio'], [$sinEnvio, 'Entregado'], [$enCamino, 'Entregado'], [$enProduccion, 'En producción']] as [$pedido, $fragmento]) {
            try {
                $this->flujo->cerrarPorEntrega($pedido, $this->gerente);
                $this->fail('Se cerró un pedido que no se podía cerrar.');
            } catch (ValidationException $excepcion) {
                $this->assertStringContainsString($fragmento, $excepcion->errors()['estado'][0]);
            }

            $this->assertNull($pedido->fresh()->entregado_at);
        }
    }

    private function envio(Pedido $pedido, FaseDeEnvio $fase): Envio
    {
        $transportista = Transportista::query()->firstOrCreate(['clave' => 'propio'], ['nombre' => 'Mensajero propio', 'activo' => true, 'es_base' => true, 'es_fijo' => true, 'orden' => 0]);

        $envio = new Envio(['taller_id' => $this->taller->getKey(), 'pedido_id' => $pedido->getKey(), 'modo' => ModoDeEnvio::Mensajero, 'transportista_id' => $transportista->getKey(), 'paga' => 'cliente']);
        $envio->forceFill(['fase' => $fase, 'entregado_at' => $fase === FaseDeEnvio::Entregado ? now() : null])->save();

        return $envio;
    }

    public function test_el_operario_no_cierra_el_pedido_mientras_queden_tareas_sin_terminar(): void
    {
        $pedido = $this->pedido(['estado' => EstadoPedido::EnProduccion, 'asignado' => $this->operario]);
        $this->como($this->operario);
        $suya = $this->tarea($pedido, EstadoDeProgramacion::Pendiente, $this->operario);
        $deOtro = $this->tarea($pedido, EstadoDeProgramacion::Pendiente);

        $this->assertNoSePuede($pedido, EstadoPedido::Listo, 'permiso');
        $this->assertSame([], $this->flujo->destinos($pedido, $this->operario));
        $this->assertSame(EstadoPedido::EnProduccion, $pedido->fresh()->estado);

        $deOtro->forceFill(['estado' => EstadoDeProgramacion::Terminada])->save();

        $this->assertSame(EstadoPedido::Listo, $this->flujo->mover($pedido->refresh(), EstadoPedido::Listo, $this->operario)->fresh()->estado);
        $this->assertTrue($suya->refresh()->estado->estaTerminada(), 'al cerrar el pedido termina también su propio trabajo');
    }

    private function tarea(Pedido $pedido, EstadoDeProgramacion $estado, ?Usuario $responsable = null): Programacion
    {
        $tarea = new Programacion(['taller_id' => $pedido->taller_id, 'pedido_id' => $pedido->getKey(), 'responsable_id' => $responsable?->getKey(), 'horas' => 4]);
        $tarea->forceFill(['estado' => $estado])->save();

        return $tarea;
    }

    private function assertNoSePuede(Pedido $pedido, EstadoPedido $destino, string $fragmento, ?Usuario $actor = null): void
    {
        try {
            $this->flujo->mover($pedido, $destino, $actor ?? auth()->user());
            $this->fail("Se movió el pedido a {$destino->value} y no debía.");
        } catch (ValidationException $excepcion) {
            $this->assertStringContainsStringIgnoringCase($fragmento, $excepcion->errors()['estado'][0]);
        }
    }
}
