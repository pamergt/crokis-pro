<?php

namespace Tests\Feature\Entregas;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Livewire\Taller\Pedidos\Entregas;
use App\Models\Logistica\Envio;
use App\Models\Logistica\EnvioHistorial;
use App\Models\Ventas\Pedido;
use App\Services\Logistica\GestorDeEnvios;
use App\Services\Logistica\Tablero;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLazyLoading\SupportLazyLoading;
use Livewire\Livewire;

/**
 * La pestaña Entregas: qué pedidos aparecen, en qué fase, las cifras de la
 * cabecera y cómo se mueven las tarjetas. Las fechas se fijan en el martes
 * 1 de diciembre de 2026 (la semana va del lunes 30 de noviembre al domingo 6).
 */
class EntregasTableroTest extends PruebaDeEntregas
{
    private GestorDeEnvios $envios;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
        $this->envios = app(GestorDeEnvios::class);
    }

    /**
     * Abre el envío del pedido en la fase y con el modo que se pidan.
     *
     * @param  array<string, mixed>  $cambios
     */
    private function envio(Pedido $pedido, string $fase, array $cambios = []): Envio
    {
        $this->contexto()->usarTaller($this->taller);

        return $this->envios->guardar($pedido, $this->formulario(['fase' => $fase, ...$cambios]), $this->duenio);
    }

    private function tablero(): Tablero
    {
        $this->trabajarEn($this->taller, $this->duenio);

        return Livewire::withoutLazyLoading()->test(Entregas::class)->viewData('tablero');
    }

    /**
     * @return list<string>
     */
    private function numeros(Tablero $tablero, FaseDeEnvio $fase): array
    {
        return array_map(fn ($tarjeta) => $tarjeta->numero, $tablero->columnas[$fase->value]);
    }

    // --- Qué pedidos aparecen -------------------------------------------------

    public function test_aparecen_los_pedidos_a_domicilio_listos_para_entregar_en_por_empacar(): void
    {
        $listo = $this->pedido();
        $this->pedido(['estado' => EstadoPedido::EnProduccion]);
        $this->pedido(['estado' => EstadoPedido::Listo]);
        $this->pedido(['estado' => EstadoPedido::Borrador]);
        $this->pedido(['forma_entrega' => 'taller']);

        $tablero = $this->tablero();

        $this->assertSame(['PD-'.$listo->numero], $this->numeros($tablero, FaseDeEnvio::PorEmpacar));
        $this->assertFalse($tablero->columnas['por_empacar'][0]->registrado);
        $this->assertSame(1, $tablero->porSalir);
    }

    public function test_un_pedido_con_envio_sigue_visible_aunque_cambie_su_estado(): void
    {
        $pedido = $this->pedido();
        $this->envio($pedido, 'recolectado');
        $pedido->forceFill(['estado' => EstadoPedido::EntregadoEnTaller])->save();

        $tablero = $this->tablero();

        $this->assertSame(['PD-'.$pedido->numero], $this->numeros($tablero, FaseDeEnvio::Recolectado));
        $this->assertTrue($tablero->columnas['recolectado'][0]->registrado);
    }

    public function test_un_pedido_eliminado_ya_no_aparece(): void
    {
        $pedido = $this->pedido();
        $this->envio($pedido, 'empacado');
        $this->contexto()->usarTaller($this->taller);
        $pedido->delete();

        $this->assertTrue($this->tablero()->estaVacio());
    }

    public function test_los_cerrados_se_ven_hasta_que_termina_la_semana(): void
    {
        $esta = $this->pedido(['cliente' => 'Esta semana']);
        $devuelto = $this->pedido(['cliente' => 'Devuelto']);
        $pasada = $this->pedido(['cliente' => 'Semana pasada']);

        foreach ([[$esta, 'entregado'], [$devuelto, 'devuelto'], [$pasada, 'entregado']] as [$pedido, $fase]) {
            $this->envio($pedido, $fase);
        }
        // El lunes a primera hora cuenta; el domingo a última hora, no.
        Envio::query()->where('pedido_id', $esta->id)->update(['cerrado_at' => '2026-11-30 06:00:00']);
        Envio::query()->where('pedido_id', $pasada->id)->update(['cerrado_at' => '2026-11-29 23:00:00']);

        $tablero = $this->tablero();

        $this->assertSame(["PD-{$esta->numero}"], $this->numeros($tablero, FaseDeEnvio::Entregado));
        $this->assertSame(["PD-{$devuelto->numero}"], $this->numeros($tablero, FaseDeEnvio::Devuelto));
        $this->assertSame(2, $tablero->cerradosEstaSemana);
    }

    public function test_cada_taller_ve_solo_sus_entregas(): void
    {
        $mio = $this->pedido();
        $this->envio($mio, 'empacado');

        $this->contexto()->usarPlataforma();
        $otro = $this->crearTaller();
        $ajeno = $this->pedido(['taller' => $otro]);
        $this->contexto()->usarTaller($otro);
        $this->envios->mover($ajeno, FaseDeEnvio::EnTransito, $this->duenoDe($otro));

        $tablero = $this->tablero();

        $this->assertSame(["PD-{$mio->numero}"], $this->numeros($tablero, FaseDeEnvio::Empacado));
        $this->assertSame([], $this->numeros($tablero, FaseDeEnvio::EnTransito));
    }

    // --- Cifras y tarjetas ----------------------------------------------------

    public function test_las_cifras_de_la_cabecera(): void
    {
        $this->envio($this->pedido(['cliente' => 'A']), 'por_empacar');
        $this->envio($this->pedido(['cliente' => 'B']), 'empacado');
        $this->envio($this->pedido(['cliente' => 'C']), 'guia_generada', ['modo' => 'nacional', 'transportista' => 'forza', 'guia' => 'FZ-1']);
        $this->envio($this->pedido(['cliente' => 'D']), 'recolectado');
        $this->envio($this->pedido(['cliente' => 'E']), 'en_transito');
        $this->envio($this->pedido(['cliente' => 'F']), 'entregado');
        $this->envio($this->pedido(['cliente' => 'G']), 'devuelto');
        // Nacional sin guía, esperando en Por empacar.
        $this->envio($this->pedido(['cliente' => 'H']), 'por_empacar', ['modo' => 'nacional', 'transportista' => 'cargo']);

        $tablero = $this->tablero();

        $this->assertSame(4, $tablero->porSalir);
        $this->assertSame(2, $tablero->enCamino);
        $this->assertSame(1, $tablero->nacionalesSinGuia);
        $this->assertSame(2, $tablero->cerradosEstaSemana);
        $this->assertCount(7, $tablero->columnas);
    }

    public function test_la_tarjeta_trae_lo_que_se_ve_en_el_tablero(): void
    {
        $pedido = $this->pedido(['cliente' => 'Maratón Xela', 'fecha_entrega' => '2026-11-29']);
        $this->envio($pedido, 'en_transito', [
            'modo' => 'nacional', 'transportista' => 'cargo', 'guia' => 'CE-884120', 'destino' => 'Quetzaltenango, zona 3 · Ana Recinos', 'llegada' => '2 dic',
        ]);

        $tarjeta = $this->tablero()->columnas['en_transito'][0];

        $this->assertSame($pedido->uuid, $tarjeta->pedido);
        $this->assertSame('Maratón Xela', $tarjeta->cliente);
        $this->assertSame('Quetzaltenango, zona 3 · Ana Recinos', $tarjeta->destino);
        $this->assertSame('Cargo Expreso', $tarjeta->transportista);
        $this->assertSame('CE-884120', $tarjeta->guia);
        $this->assertSame('2 dic', $tarjeta->llega);
        $this->assertFalse($tarjeta->sinGuia());
        // El pedido venció el 29 de noviembre y el paquete todavía no llega.
        $this->assertTrue($tarjeta->atrasada);
    }

    public function test_un_envio_cerrado_o_con_el_pedido_a_tiempo_no_cuenta_como_atrasado(): void
    {
        $aTiempo = $this->pedido(['cliente' => 'A tiempo', 'fecha_entrega' => '2026-12-03']);
        $entregado = $this->pedido(['cliente' => 'Entregado', 'fecha_entrega' => '2026-11-28']);
        $this->envio($aTiempo, 'empacado');
        $this->envio($entregado, 'entregado');

        $tablero = $this->tablero();

        $this->assertFalse($tablero->columnas['empacado'][0]->atrasada);
        $this->assertFalse($tablero->columnas['entregado'][0]->atrasada);
    }

    public function test_dentro_de_una_fase_van_primero_los_que_llegan_antes_y_los_cerrados_mas_recientes_primero(): void
    {
        $tarde = $this->pedido(['cliente' => 'Tarde']);
        $pronto = $this->pedido(['cliente' => 'Pronto']);
        $this->envio($tarde, 'empacado', ['llegada' => '20 dic']);
        $this->envio($pronto, 'empacado', ['llegada' => '5 dic']);

        $viejo = $this->pedido(['cliente' => 'Viejo']);
        $nuevo = $this->pedido(['cliente' => 'Nuevo']);
        $this->envio($viejo, 'entregado');
        $this->envio($nuevo, 'entregado');
        Envio::query()->where('pedido_id', $viejo->id)->update(['cerrado_at' => '2026-11-30 09:00:00']);
        Envio::query()->where('pedido_id', $nuevo->id)->update(['cerrado_at' => '2026-12-01 09:00:00']);

        $tablero = $this->tablero();

        $this->assertSame(["PD-{$pronto->numero}", "PD-{$tarde->numero}"], $this->numeros($tablero, FaseDeEnvio::Empacado));
        $this->assertSame(["PD-{$nuevo->numero}", "PD-{$viejo->numero}"], $this->numeros($tablero, FaseDeEnvio::Entregado));
    }

    // --- Estados de la pantalla -----------------------------------------------

    public function test_con_datos_dibuja_las_siete_fases_las_cifras_y_la_nota(): void
    {
        $this->envio($this->pedido(['cliente' => 'Gimnasio Titán']), 'guia_generada', ['modo' => 'nacional', 'transportista' => 'forza', 'guia' => 'FZ-70518']);

        $this->trabajarEn($this->taller, $this->duenio);

        Livewire::withoutLazyLoading()->test(Entregas::class)
            ->assertSeeInOrder(['Por salir del taller', 'En camino con transportista', 'Envíos nacionales sin guía', 'Cerrados esta semana'])
            ->assertSeeInOrder(['Por empacar', 'Empacado', 'Guía generada', 'Recolectado', 'En tránsito', 'Entregado', 'Devuelto o rechazado'])
            ->assertSee('Gimnasio Titán')
            ->assertSee('FZ-70518')
            ->assertSee('Forza Delivery')
            ->assertSee('Nada esperando empaque')
            ->assertSee('Sin entregas esta semana')
            ->assertSee('Ninguna devolución')
            ->assertSee('Acá solo caen los pedidos con entrega a domicilio')
            ->assertDontSee('Ningún pedido va a domicilio');
    }

    public function test_sin_pedidos_a_domicilio_avisa_pero_deja_el_tablero_a_la_vista(): void
    {
        $this->pedido(['forma_entrega' => 'taller']);
        $this->trabajarEn($this->taller, $this->duenio);

        Livewire::withoutLazyLoading()->test(Entregas::class)
            ->assertSee('Ningún pedido va a domicilio')
            ->assertSee('Nada en camino')
            ->assertSee('Nada empacado todavía');
    }

    public function test_si_falla_la_consulta_muestra_el_error_con_reintento(): void
    {
        $this->trabajarEn($this->taller, $this->duenio);
        // La base deja de responder: la consulta del tablero falla.
        DB::statement('alter table logistica.envios rename to envios_caida');

        Livewire::withoutLazyLoading()->test(Entregas::class)
            ->assertSee('No pudimos cargar tus pedidos')
            ->assertSee('Volver a intentar')
            ->assertSee('Contactar soporte');
    }

    public function test_el_skeleton_sale_antes_que_el_tablero(): void
    {
        SupportLazyLoading::$disableWhileTesting = false;
        $this->pedido();

        $this->entrarComo($this->duenio, $this->taller)
            ->get(route('taller.pedidos.entregas.solo'))
            ->assertOk()
            ->assertSee('Cargando las entregas')
            ->assertDontSee('Por salir del taller');
    }

    // --- Mover fases ----------------------------------------------------------

    public function test_mover_una_tarjeta_cambia_la_fase_y_el_tablero_se_redibuja(): void
    {
        $pedido = $this->pedido();
        $this->trabajarEn($this->taller, $this->duenio);

        $prueba = Livewire::withoutLazyLoading()->test(Entregas::class)
            ->call('mover', $pedido->uuid, 'en_transito')
            ->assertSet('aviso', null);

        $this->assertSame(['PD-'.$pedido->numero], $this->numeros($prueba->viewData('tablero'), FaseDeEnvio::EnTransito));
        $this->assertSame(FaseDeEnvio::EnTransito, Envio::query()->sole()->fase);
        $this->assertSame('Movido a mano en el tablero', EnvioHistorial::query()->orderByDesc('id')->value('nota'));
    }

    public function test_un_movimiento_que_el_servidor_rechaza_se_explica_y_no_cambia_nada(): void
    {
        $pedido = $this->pedido();
        $this->envio($pedido, 'por_empacar', ['modo' => 'nacional', 'transportista' => 'cargo']);
        $this->trabajarEn($this->taller, $this->duenio);

        Livewire::withoutLazyLoading()->test(Entregas::class)
            ->assertSet('revision', 0)
            ->call('mover', $pedido->uuid, 'guia_generada')
            ->assertSet('aviso', "El envío de PD-{$pedido->numero} es nacional: poné su número de guía antes de pasarlo a «Guía generada».")
            ->assertSet('revision', 1)
            ->assertSee('poné su número de guía antes de pasarlo');

        $this->assertSame(FaseDeEnvio::PorEmpacar, Envio::query()->sole()->fase);
    }

    public function test_ignora_un_uuid_o_una_fase_que_no_existen(): void
    {
        $pedido = $this->pedido();
        $this->trabajarEn($this->taller, $this->duenio);

        Livewire::withoutLazyLoading()->test(Entregas::class)
            ->call('mover', 'no-es-un-uuid', 'empacado')
            ->call('mover', '00000000-0000-7000-8000-000000000000', 'empacado')
            ->call('mover', $pedido->uuid, 'volando')
            ->call('mover', "{$pedido->uuid}' or 1=1 --", 'empacado');

        $this->assertSame(0, Envio::query()->count());
    }

    public function test_no_mueve_el_pedido_de_otro_taller_ni_uno_que_no_esta_en_entregas(): void
    {
        $this->contexto()->usarPlataforma();
        $otro = $this->crearTaller();
        $ajeno = $this->pedido(['taller' => $otro]);
        $this->contexto()->usarTaller($this->taller);
        $enProduccion = $this->pedido(['estado' => EstadoPedido::EnProduccion]);
        $enTaller = $this->pedido(['forma_entrega' => 'taller']);
        $this->trabajarEn($this->taller, $this->duenio);

        Livewire::withoutLazyLoading()->test(Entregas::class)
            ->call('mover', $ajeno->uuid, 'empacado')
            ->call('mover', $enProduccion->uuid, 'empacado')
            ->assertSet('aviso', 'Este pedido todavía no está listo para entregar.')
            ->call('mover', $enTaller->uuid, 'empacado')
            ->assertSet('aviso', 'Este pedido lo recoge el cliente en el taller: no pasa por Entregas.');

        $this->assertSame(0, Envio::query()->count());
    }

    // --- Permisos -------------------------------------------------------------

    public function test_ventas_ve_el_tablero_pero_no_puede_moverlo(): void
    {
        $pedido = $this->pedido();
        $ventas = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $this->trabajarEn($this->taller, $ventas);

        Livewire::withoutLazyLoading()->test(Entregas::class)
            ->assertSee('Cervecería Zona 4')
            ->assertDontSeeHtml('data-tarjeta')
            ->assertDontSeeHtml('data-columna')
            ->assertDontSeeHtml('<select')
            ->call('mover', $pedido->uuid, 'empacado')
            ->assertForbidden();

        $this->assertSame(0, Envio::query()->count());
    }

    public function test_gerente_y_dueno_mueven_con_arrastre_y_con_selector(): void
    {
        $this->pedido();
        $gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);

        foreach ([$this->duenio, $gerente] as $persona) {
            $this->trabajarEn($this->taller, $persona);

            Livewire::withoutLazyLoading()->test(Entregas::class)
                ->assertSeeHtml('x-data="tableroArrastrable(\'mover\')"')
                ->assertSeeHtml('data-columna="por_empacar"')
                ->assertSeeHtml('data-tarjeta=')
                ->assertSeeHtml('aria-label="Fase del envío de PD-');
        }
    }

    public function test_el_operario_no_entra_a_entregas(): void
    {
        $this->pedido();
        $operario = $this->crearMiembro($this->taller, ClaveRol::Operario);
        $this->trabajarEn($this->taller, $operario);

        Livewire::withoutLazyLoading()->test(Entregas::class)->assertForbidden();
    }
}
