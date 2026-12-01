<?php

namespace Tests\Feature\Pedidos;

use App\Enums\EstadoPedido;
use App\Livewire\Taller\Pedidos;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Services\Pedidos\ConsultaDePedidos;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

class PedidosPaginaTest extends TestCase
{
    use PruebaDePedidos;

    private CarbonImmutable $hoy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedidos();
        $this->hoy = CarbonImmutable::now($this->taller->zona_horaria ?? config('app.timezone'))->startOfDay();
    }

    // --- Acceso ----------------------------------------------------------------

    public function test_entran_a_pedidos_todos_los_roles_del_taller_y_solo_crean_quienes_gestionan(): void
    {
        foreach ([$this->dueno, $this->gerente, $this->ventas, $this->operario] as $persona) {
            $this->entrarComo($persona, $this->taller)->get(route('taller.pedidos'))->assertOk()->assertSee('Cargando los pedidos');
            $this->entrarComo($persona, $this->taller)->get(route('taller.pedidos', 'tablero'))->assertOk();
        }

        foreach ([$this->dueno, $this->gerente, $this->ventas] as $persona) {
            $this->entrarComo($persona, $this->taller)->get(route('taller.pedidos.crear'))->assertOk();
        }

        $this->entrarComo($this->operario, $this->taller)->get(route('taller.pedidos.crear'))->assertForbidden();
    }

    public function test_quien_no_es_del_taller_no_entra_a_pedidos(): void
    {
        $this->como($this->operario);
        $this->assertTrue(Gate::forUser($this->operario)->allows('viewAny', Pedido::class));
        $interno = $this->crearInterno();
        $this->assertFalse(Gate::forUser($interno)->allows('viewAny', Pedido::class));
        $this->entrarComo($interno)->get(route('taller.pedidos'))->assertNotFound();
    }

    public function test_una_vista_que_no_existe_es_404(): void
    {
        $this->entrarComo($this->dueno, $this->taller)->get('/pedidos/otra')->assertNotFound();
    }

    public function test_la_pestana_entregas_se_ofrece_a_quien_ve_todos_los_pedidos(): void
    {
        $this->como($this->dueno);
        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])->assertViewHas('puedeVerEntregas', true)->assertSee('Entregas');

        $this->como($this->operario);
        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])->assertViewHas('puedeVerEntregas', false)->assertDontSee('Entregas');
        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'entregas'])->assertForbidden();
    }

    // --- Lista -----------------------------------------------------------------

    public function test_la_lista_muestra_los_pedidos_del_mas_nuevo_al_mas_viejo_con_su_fecha_y_su_estado(): void
    {
        $hoy = $this->pedido(['producto' => 'Camisas de hoy', 'fecha_entrega' => $this->hoy->toDateString(), 'hora' => '16:00:00', 'estado' => EstadoPedido::EnProduccion]);
        $vencido = $this->pedido(['producto' => 'Camisas vencidas', 'fecha_entrega' => $this->hoy->subDays(3)->toDateString()]);
        $manana = $this->pedido(['producto' => 'Camisas de mañana', 'fecha_entrega' => $this->hoy->addDay()->toDateString(), 'estado' => EstadoPedido::Aprobado]);

        $this->como($this->dueno);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])
            ->assertSeeInOrder(['PD-1003', 'PD-1002', 'PD-1001'])
            ->assertSee('Hoy, 4:00 PM')
            ->assertSee('Mañana')
            ->assertSee('Venció el '.$this->hoy->subDays(3)->day)
            ->assertSee('Cotizado / Aprobado')
            ->assertSee('Serigrafía · 2 tintas');

        $filas = collect($prueba->viewData('filas'));
        $this->assertSame([false, true, false], $filas->sortBy('numero')->pluck('vencido')->values()->all());
        $this->assertSame([$hoy->uuid, $vencido->uuid, $manana->uuid], $filas->sortBy('numero')->pluck('uuid')->values()->all());
    }

    public function test_los_chips_cuentan_cada_estado_y_los_borradores_y_rechazados_no_entran_en_todos(): void
    {
        $this->pedido();
        $this->pedido(['estado' => EstadoPedido::Aprobado]);
        $this->pedido(['estado' => EstadoPedido::Aprobado]);
        $this->pedido(['estado' => EstadoPedido::Listo]);
        $this->pedido(['estado' => EstadoPedido::Borrador]);
        $this->pedido(['estado' => EstadoPedido::Rechazado]);

        $this->como($this->dueno);
        $conteos = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])
            ->assertSee('Borradores')
            ->assertSee('Rechazados')
            ->viewData('conteos');

        $this->assertSame([4, 1, 2, 0, 1, 1, 1], [$conteos['todos'], $conteos['recibido'], $conteos['aprobado'], $conteos['en_produccion'], $conteos['listo'], $conteos['borrador'], $conteos['rechazado']]);
    }

    public function test_sin_borradores_ni_rechazados_esos_chips_no_aparecen(): void
    {
        $this->pedido();

        $this->como($this->dueno);
        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])->assertDontSee('Borradores')->assertDontSee('Rechazados');
    }

    public function test_filtra_por_estado_y_los_borradores_se_ven_con_su_chip(): void
    {
        $this->pedido(['estado' => EstadoPedido::Listo]);
        $this->pedido(['estado' => EstadoPedido::Borrador]);
        $this->pedido(['estado' => EstadoPedido::Recibido]);

        $this->como($this->dueno);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista']);

        $this->assertSame(['PD-1003', 'PD-1001'], $this->numeros($prueba));
        $this->assertSame(['PD-1001'], $this->numeros($prueba->set('estado', 'listo')));
        $this->assertSame(['PD-1002'], $this->numeros($prueba->set('estado', 'borrador')));
        $this->assertSame(['PD-1003', 'PD-1001'], $this->numeros($prueba->set('estado', 'que-no-existe')), 'un valor inventado vuelve a Todos');
    }

    public function test_filtra_por_fecha_de_entrega(): void
    {
        $this->pedido(['fecha_entrega' => $this->hoy->toDateString()]); // hoy
        $this->pedido(['fecha_entrega' => $this->hoy->subDays(2)->toDateString()]); // atrasado
        $this->pedido(['fecha_entrega' => $this->hoy->subDays(2)->toDateString(), 'estado' => EstadoPedido::EntregadoEnTaller]); // viejo pero ya entregado
        $this->pedido(['fecha_entrega' => $this->hoy->addMonths(2)->toDateString()]); // lejos

        $this->como($this->dueno);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista']);

        $this->assertSame(['PD-1001'], $this->numeros($prueba->set('rango', 'hoy')));
        $this->assertSame(['PD-1002'], $this->numeros($prueba->set('rango', 'atrasados')), 'lo ya entregado no está atrasado');
        $this->assertContains('PD-1001', $this->numeros($prueba->set('rango', 'semana')));
        $this->assertNotContains('PD-1004', $this->numeros($prueba->set('rango', 'semana')));
        $this->assertContains('PD-1001', $this->numeros($prueba->set('rango', 'mes')));
        $this->assertNotContains('PD-1004', $this->numeros($prueba->set('rango', 'mes')));
        $this->assertCount(4, $this->numeros($prueba->set('rango', 'todo')));
        $this->assertCount(4, $this->numeros($prueba->set('rango', 'cualquiera')), 'un rango inventado vuelve a Todas las fechas');
    }

    public function test_busca_por_cliente_numero_y_producto(): void
    {
        $otro = Cliente::query()->create(['taller_id' => $this->taller->getKey(), 'nombre' => 'Cafetería La Ceiba', 'telefono' => '5550 1111'])->refresh();
        $this->pedido(['producto' => 'Camisas cuello redondo']);
        $this->pedido(['producto' => 'Delantales bordados', 'cliente' => $otro]);
        $this->pedido(['producto' => 'Gorras con logo']);

        $this->como($this->dueno);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista']);

        $this->assertSame(['PD-1002'], $this->numeros($prueba->set('busqueda', 'ceiba')), 'cliente, sin importar mayúsculas');
        $this->assertSame(['PD-1002'], $this->numeros($prueba->set('busqueda', 'PD-1002')));
        $this->assertSame(['PD-1003'], $this->numeros($prueba->set('busqueda', '1003')));
        $this->assertSame(['PD-1003'], $this->numeros($prueba->set('busqueda', 'gorras')), 'producto');
        $this->assertSame([], $this->numeros($prueba->set('busqueda', 'nada de nada')));
        $this->assertSame(['PD-1002'], $this->numeros($prueba->set('busqueda', 'delantales')->set('estado', 'recibido')), 'se combina con el estado');
        $this->assertSame([], $this->numeros($prueba->set('estado', 'listo')));
        $this->assertCount(3, $this->numeros($prueba->set('busqueda', '%')->call('limpiarFiltros')), 'limpiar quita todos los filtros');
        $this->assertSame([], $this->numeros($prueba->set('busqueda', '%')), 'el comodín % se busca como texto');
    }

    public function test_pide_mas_pedidos_de_a_treinta(): void
    {
        foreach (range(1, 31) as $unused) {
            $this->pedido();
        }

        $this->como($this->dueno);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista']);

        $this->assertCount(30, $prueba->viewData('filas'));
        $prueba->assertViewHas('hayMas', true)->assertSee('Mostrar más pedidos');

        $prueba->call('mostrarMas');
        $this->assertCount(31, $prueba->viewData('filas'));
        $prueba->assertViewHas('hayMas', false)->assertDontSee('Mostrar más pedidos');
    }

    public function test_el_operario_solo_ve_los_pedidos_que_tiene_asignados(): void
    {
        $this->pedido(['producto' => 'Del Operario', 'asignado' => $this->operario, 'estado' => EstadoPedido::EnProduccion]);
        $this->pedido(['producto' => 'De otra persona', 'asignado' => $this->gerente, 'estado' => EstadoPedido::EnProduccion]);
        $this->pedido(['producto' => 'Sin asignar']);

        $this->como($this->operario);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])
            ->assertSee('Del Operario')
            ->assertDontSee('De otra persona')
            ->assertDontSee('Sin asignar')
            ->assertDontSee('Nuevo pedido');

        $this->assertSame(1, $prueba->viewData('conteos')['todos']);

        $this->como($this->gerente);
        $this->assertCount(3, Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])->viewData('filas'));
    }

    public function test_los_pedidos_de_otro_taller_no_se_ven(): void
    {
        $ajeno = $this->crearTaller()->refresh();
        [$clienteAjeno] = $this->clienteYServicio($ajeno, 'Cliente Ajeno');
        $this->pedido(['taller' => $ajeno, 'cliente' => $clienteAjeno, 'producto' => 'Pedido ajeno']);
        $propio = $this->pedido(['producto' => 'Pedido propio']);

        $this->como($this->dueno);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])->assertSee('Pedido propio')->assertDontSee('Pedido ajeno')->assertDontSee('Cliente Ajeno');

        $this->assertSame(1, $prueba->viewData('conteos')['todos']);
        $this->assertSame([$propio->uuid], collect($prueba->viewData('filas'))->pluck('uuid')->all());
    }

    // --- Estados de la pantalla ------------------------------------------------------

    public function test_estado_vacio_cuando_el_taller_no_tiene_pedidos(): void
    {
        $this->como($this->dueno);
        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])
            ->assertViewHas('vacio', true)
            ->assertSee('Todavía no hay pedidos')
            ->assertSee('Creá tu primer pedido')
            ->assertDontSee('Todos');

        $this->como($this->operario);
        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'tablero'])
            ->assertSee('Todavía no hay pedidos')
            ->assertDontSee('Creá tu primer pedido');
    }

    public function test_un_filtro_sin_resultados_no_es_el_estado_vacio(): void
    {
        $this->pedido();

        $this->como($this->dueno);
        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])
            ->set('busqueda', 'zzz')
            ->assertViewHas('vacio', false)
            ->assertSee('No hay pedidos con estos filtros')
            ->call('limpiarFiltros')
            ->assertDontSee('No hay pedidos con estos filtros')
            ->assertSee('PD-1001');
    }

    public function test_estado_de_error_cuando_falla_la_carga_y_se_puede_reintentar(): void
    {
        $this->pedido();
        $this->como($this->dueno);

        $this->mock(ConsultaDePedidos::class, function (MockInterface $consulta): void {
            $consulta->shouldReceive('conteos')->andThrow(new QueryException('pgsql', 'select 1', [], new \PDOException('se cortó la conexión')));
        });

        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])
            ->assertViewHas('error', true)
            ->assertSee('No pudimos cargar tus pedidos')
            ->assertSee('Volver a intentar')
            ->assertSee('Contactar soporte')
            ->assertDontSee('PD-1001')
            ->call('$refresh')
            ->assertSee('No pudimos cargar tus pedidos');

        $this->app->forgetInstance(ConsultaDePedidos::class);
        $this->app->offsetUnset(ConsultaDePedidos::class);

        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])->assertViewHas('error', false)->assertSee('PD-1001');
    }

    public function test_muestra_el_skeleton_mientras_llegan_los_pedidos(): void
    {
        $this->pedido();
        $this->como($this->dueno);

        $this->get(route('taller.pedidos'))->assertSee('Cargando los pedidos');

        Livewire::test(Pedidos::class, ['vista' => 'lista'])->assertSee('Cargando los pedidos')->assertDontSee('PD-1001');
    }

    public function test_un_pedido_a_domicilio_entregado_se_lee_entregado_y_no_entregado_en_taller(): void
    {
        $this->pedido(['estado' => EstadoPedido::EntregadoEnTaller, 'forma_entrega' => 'domicilio', 'producto' => 'Gorras a domicilio']);

        $this->como($this->dueno);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])->assertSee('Gorras a domicilio');

        $this->assertSame('Entregado', $prueba->viewData('filas')[0]->etiquetaDeEstado);

        $this->pedido(['estado' => EstadoPedido::EntregadoEnTaller, 'producto' => 'Gorras que retiran']);
        $this->assertSame('Entregado en taller', Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'lista'])->viewData('filas')[0]->etiquetaDeEstado);
    }

    // --- Tablero -----------------------------------------------------------------------

    public function test_el_tablero_tiene_una_columna_por_estado_con_su_conteo(): void
    {
        $this->pedido();
        $this->pedido();
        $this->pedido(['estado' => EstadoPedido::EnProduccion]);
        $this->pedido(['estado' => EstadoPedido::Borrador]);

        $this->como($this->dueno);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'tablero'])
            ->assertSee('Arrastrá un pedido acá')
            ->assertSee('Mover PD-1001 a otro estado');

        $columnas = collect($prueba->viewData('columnas'));
        $this->assertSame(['recibido', 'aprobado', 'en_produccion', 'listo', 'listo_para_entregar', 'entregado_en_taller'], $columnas->map(fn ($c) => $c['estado']->value)->all());
        $this->assertSame([2, 0, 1, 0, 0, 0], $columnas->pluck('total')->all());
        $this->assertSame(2, $columnas->first()['total']);

        // El estado elegido deja una sola columna; los borradores no son columnas.
        $this->assertCount(1, $prueba->set('estado', 'recibido')->viewData('columnas'));
        $this->assertCount(6, $prueba->set('estado', 'borrador')->viewData('columnas'));
    }

    public function test_la_tarjeta_de_listo_para_entregar_dice_como_sale(): void
    {
        $this->pedido(['estado' => EstadoPedido::ListoParaEntregar, 'forma_entrega' => 'domicilio']);
        $this->pedido(['estado' => EstadoPedido::ListoParaEntregar]);

        $this->como($this->dueno);
        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'tablero'])->assertSee('Sale a domicilio · ver Entregas')->assertSee('Lo retiran en el taller');
    }

    public function test_arrastrar_una_tarjeta_pide_el_cambio_al_servidor_y_este_lo_valida(): void
    {
        $pedido = $this->pedido();
        $this->como($this->dueno);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'tablero']);

        $prueba->call('mover', $pedido->uuid, 'aprobado')->assertHasNoErrors();
        $this->assertSame(EstadoPedido::Aprobado, $pedido->fresh()->estado);

        // Saltar a «Listo» no vale: la tarjeta se queda y se dice por qué.
        $prueba->call('mover', $pedido->uuid, 'listo')->assertHasErrors('estado')->assertSee('un paso a la vez');
        $this->assertSame(EstadoPedido::Aprobado, $pedido->fresh()->estado);

        // Una columna que no existe y un uuid que no es uuid no hacen nada.
        $prueba->call('mover', $pedido->uuid, 'volando')->assertHasErrors('estado');
        $prueba->call('mover', 'no-es-un-uuid', 'listo')->assertHasErrors('estado');
        $this->assertSame(EstadoPedido::Aprobado, $pedido->fresh()->estado);
    }

    public function test_no_se_mueve_un_pedido_de_otro_taller(): void
    {
        $ajeno = $this->crearTaller()->refresh();
        [$clienteAjeno] = $this->clienteYServicio($ajeno, 'Cliente Ajeno');
        $delAjeno = $this->pedido(['taller' => $ajeno, 'cliente' => $clienteAjeno]);

        $this->como($this->dueno);
        Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'tablero'])->call('mover', $delAjeno->uuid, 'aprobado')->assertHasErrors('estado');

        $this->contexto()->usarPlataforma();
        $this->assertSame(EstadoPedido::Recibido, $delAjeno->fresh()->estado);
    }

    public function test_ventas_cotiza_desde_el_tablero_pero_no_manda_a_produccion(): void
    {
        $recibido = $this->pedido();
        $aprobado = $this->pedido(['estado' => EstadoPedido::Aprobado]);

        $this->como($this->ventas);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'tablero']);

        $prueba->call('mover', $recibido->uuid, 'aprobado')->assertHasNoErrors();
        $prueba->call('mover', $aprobado->uuid, 'en_produccion')->assertHasErrors('estado')->assertSee('No tenés permiso');

        $this->assertSame([EstadoPedido::Aprobado, EstadoPedido::Aprobado], [$recibido->fresh()->estado, $aprobado->fresh()->estado]);
    }

    public function test_el_operario_marca_listo_lo_suyo_desde_el_tablero_y_nada_mas(): void
    {
        $suyo = $this->pedido(['estado' => EstadoPedido::EnProduccion, 'asignado' => $this->operario]);
        $ajeno = $this->pedido(['estado' => EstadoPedido::EnProduccion, 'asignado' => $this->gerente]);

        $this->como($this->operario);
        $prueba = Livewire::withoutLazyLoading()->test(Pedidos::class, ['vista' => 'tablero'])->assertSee('Mover PD-'.$suyo->numero.' a otro estado')->assertDontSee('PD-'.$ajeno->numero);

        $prueba->call('mover', $suyo->uuid, 'listo')->assertHasNoErrors();
        $prueba->call('mover', $ajeno->uuid, 'listo')->assertHasErrors('estado');
        $prueba->call('mover', $suyo->uuid, 'en_produccion')->assertHasErrors('estado');

        $this->assertSame([EstadoPedido::Listo, EstadoPedido::EnProduccion], [$suyo->fresh()->estado, $ajeno->fresh()->estado]);
    }

    public function test_filtra_por_cliente_con_su_uuid_y_el_chip_se_quita(): void
    {
        $ajeno = $this->crearTaller()->refresh();
        [$clienteAjeno] = $this->clienteYServicio($ajeno, 'Cliente Ajeno');
        $otro = Cliente::query()->create(['taller_id' => $this->taller->getKey(), 'nombre' => 'Cafetería La Ceiba', 'telefono' => '5550 1111'])->refresh();
        $this->pedido();
        $this->pedido(['cliente' => $otro]);
        $this->pedido(['cliente' => $otro, 'estado' => EstadoPedido::Listo]);

        $this->como($this->dueno);
        $prueba = Livewire::withoutLazyLoading()->withQueryParams(['cliente' => $otro->uuid])->test(Pedidos::class, ['vista' => 'lista'])
            ->assertSee('Quitar el filtro del cliente Cafetería La Ceiba');

        $this->assertSame(['PD-1003', 'PD-1002'], $this->numeros($prueba));
        $this->assertSame(2, $prueba->viewData('conteos')['todos'], 'los chips cuentan solo los pedidos del cliente');
        $this->assertSame(['PD-1003'], $this->numeros($prueba->set('estado', 'listo')));

        $prueba->set('estado', 'todos')->call('quitarCliente')->assertDontSee('Quitar el filtro del cliente');
        $this->assertCount(3, $this->numeros($prueba));
        $this->assertSame(3, $prueba->viewData('conteos')['todos']);

        // También en el tablero, y «Quitar filtros» lo quita.
        $tablero = Livewire::withoutLazyLoading()->withQueryParams(['cliente' => $this->cliente->uuid])->test(Pedidos::class, ['vista' => 'tablero']);
        $this->assertSame([1, 0, 0, 0, 0, 0], collect($tablero->viewData('columnas'))->pluck('total')->all());
        $tablero->call('limpiarFiltros');
        $this->assertSame([2, 0, 0, 1, 0, 0], collect($tablero->viewData('columnas'))->pluck('total')->all());

        // Un uuid de otro taller, inexistente o mal escrito da una lista vacía, no un error.
        foreach ([$clienteAjeno->uuid, '00000000-0000-7000-8000-000000000000', 'esto-no-es-un-uuid'] as $uuid) {
            $vacia = Livewire::withoutLazyLoading()->withQueryParams(['cliente' => $uuid])->test(Pedidos::class, ['vista' => 'lista']);

            $vacia->assertViewHas('error', false)->assertViewHas('vacio', false)->assertSee('No hay pedidos con estos filtros');
            $this->assertSame([], $this->numeros($vacia));
        }
    }

    /**
     * @param  Testable  $prueba
     * @return list<string>
     */
    private function numeros($prueba): array
    {
        return collect($prueba->viewData('filas'))->pluck('numero')->all();
    }
}
