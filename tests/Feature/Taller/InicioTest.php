<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Enums\SituacionEntrega;
use App\Livewire\Taller\Inicio;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Catalogo\Tecnica;
use App\Models\Finanzas\Pago;
use App\Models\Inventario\Insumo;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use App\Services\Taller\Resumen\EntregaProxima;
use App\Services\Taller\Resumen\Resumen;
use App\Services\Taller\ResumenDelTaller;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Inicio del workspace. Las fechas se fijan en el miércoles 9 de septiembre
 * de 2026 a las 3:00 PM (la semana va del lunes 7 al domingo 13).
 */
class InicioTest extends TestCase
{
    private const AHORA = '2026-09-09 15:00:00';

    private Taller $taller;

    private int $numero = 1001;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::AHORA);
        $this->taller = $this->crearTaller(['direccion' => '5a avenida 12-40, zona 9']);
    }

    // --- Acceso ---------------------------------------------------------------

    /**
     * @return array<string, array{ClaveRol}>
     */
    public static function roles(): array
    {
        return [
            'Dueño' => [ClaveRol::Dueno],
            'Gerente' => [ClaveRol::Gerente],
            'Ventas' => [ClaveRol::Ventas],
            'Operario' => [ClaveRol::Operario],
        ];
    }

    #[DataProvider('roles')]
    public function test_todos_los_roles_del_taller_entran_a_inicio_y_reciben_primero_el_skeleton(ClaveRol $rol): void
    {
        $this->pedido('Colegio Belén', '2026-09-09');

        $this->entrarComo($this->miembro($rol), $this->taller)
            ->get('/')
            ->assertOk()
            ->assertSee('Resumen de tu taller hoy')
            ->assertSee('Cargando el resumen de tu taller…')
            ->assertSee('Miércoles 9 de septiembre')
            ->assertDontSee('Colegio Belén');
    }

    public function test_quien_pierde_el_permiso_de_inicio_recibe_403(): void
    {
        $operario = Rol::porClave(ClaveRol::Operario);
        $operario->sincronizarPermisos(Permiso::query()->whereIn('clave', ['pedidos.ver_asignados', 'ayuda.ver'])->pluck('id')->all());

        $usuario = $this->miembro(ClaveRol::Operario);

        $this->entrarComo($usuario, $this->taller)->get('/')->assertForbidden();

        $this->trabajarEn($this->taller, $usuario);
        Livewire::withoutLazyLoading()->test(Inicio::class)->assertForbidden();
    }

    public function test_el_skeleton_no_consulta_pedidos_y_despues_carga_el_resumen(): void
    {
        $this->pedido('Colegio Belén', '2026-09-09', '16:00');
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        DB::enableQueryLog();
        $componente = Livewire::test(Inicio::class)
            ->assertSee('Buenas tardes')
            ->assertSee('Cargando el resumen de tu taller…')
            ->assertDontSee('Colegio Belén');

        $this->assertEmpty(
            array_filter(DB::getQueryLog(), static fn (array $consulta): bool => str_contains($consulta['query'], '"ventas"')),
            'El skeleton no debe consultar los datos del taller.',
        );

        preg_match("/__lazyLoad\('([^']+)'\)/", html_entity_decode($componente->html()), $carga);

        $componente->call('__lazyLoad', $carga[1])
            ->assertDontSee('Cargando el resumen de tu taller…')
            ->assertSee('Miércoles 9 de septiembre')
            ->assertSee('1 entrega para hoy')
            ->assertSee('Colegio Belén')
            ->assertSee('Hoy, 4:00 PM');
    }

    // --- Estado vacío ---------------------------------------------------------

    public function test_un_taller_sin_pedidos_ve_el_estado_vacio_con_su_avance_de_configuracion(): void
    {
        $dueno = $this->duenoDe($this->taller);

        // Perfil con dirección y teléfono: 20 %. Un borrador todavía no es un pedido.
        $this->pedido('Cliente en borrador', '2026-09-10', estado: EstadoPedido::Borrador);
        $this->assertSame(20, $this->resumen($dueno)->avanceConfiguracion);

        TallerHorario::query()->create(['taller_id' => $this->taller->id, 'dia_semana' => 1, 'abierto' => true, 'desde' => '08:00', 'hasta' => '17:00']);
        $this->maquina($this->tecnica('serigrafia'));
        $resumen = $this->resumen($dueno);

        $this->assertTrue($resumen->sinPedidos);
        $this->assertSame(60, $resumen->avanceConfiguracion);

        $this->servicio($this->tecnica('serigrafia'));
        $this->miembro(ClaveRol::Ventas);
        $this->assertSame(100, $this->resumen($dueno)->avanceConfiguracion);

        $this->pantalla($dueno)
            ->assertSee('Tu taller está recién configurado.')
            ->assertSee('Todavía no tenés pedidos')
            ->assertSee('Creá tu primer pedido')
            ->assertSee('Completá tu configuración')
            ->assertSee('100%')
            ->assertDontSee('Pedidos activos');
    }

    public function test_en_el_estado_vacio_el_operario_no_ve_acciones_que_no_puede_hacer(): void
    {
        $this->pantalla($this->miembro(ClaveRol::Operario))
            ->assertSee('Todavía no tenés pedidos')
            ->assertDontSee('Nuevo pedido')
            ->assertDontSee('Creá tu primer pedido')
            ->assertDontSee('Completá tu configuración')
            ->assertDontSee('Tu configuración va en');
    }

    // --- Cálculos -------------------------------------------------------------

    public function test_cuenta_las_entregas_de_hoy_las_de_la_semana_y_los_atrasos_segun_la_fecha(): void
    {
        $this->pedido('Maratón Xela', '2026-09-08');                                         // ayer: atrasado
        $this->pedido('Rotulación Pérez', '2026-09-04', estado: EstadoPedido::Aprobado);     // semana pasada: atrasado
        $this->pedido('Escuela San José', '2026-09-09', '10:00', EstadoPedido::Listo);       // hoy, su hora ya pasó
        $this->pedido('Colegio Belén', '2026-09-09', '16:00');                               // hoy, a tiempo
        $this->pedido('Cervecería Zona 4', '2026-09-10', estado: EstadoPedido::Listo);       // mañana
        $this->pedido('Cafetería La Ceiba', '2026-09-14', estado: EstadoPedido::Recibido);   // lunes: otra semana
        $this->pedido('Hotel Antigua Real', '2026-09-20');                                   // fuera de los próximos 7 días
        // Nada de esto cuenta: entregado, rechazado, borrador y eliminado.
        $this->pedido('Ya entregado', '2026-09-09', estado: EstadoPedido::EntregadoEnTaller, entregado: true);
        $this->pedido('Domicilio entregado', '2026-09-08', estado: EstadoPedido::ListoParaEntregar, entregado: true);
        $this->pedido('Rechazado', '2026-09-08', estado: EstadoPedido::Rechazado);
        $this->pedido('Borrador', '2026-09-09', estado: EstadoPedido::Borrador);
        $this->pedido('Eliminado', '2026-09-09')->delete();

        $resumen = $this->resumen($this->duenoDe($this->taller));

        $this->assertFalse($resumen->sinPedidos);
        $this->assertSame(7, $resumen->pedidosActivos);
        $this->assertSame(2, $resumen->entregasHoy);
        $this->assertSame(1, $resumen->entregasHoyConRetraso);
        $this->assertSame(4, $resumen->entregasSemana);
        $this->assertSame(1, $resumen->entregasSemanaVencidas);
        $this->assertSame(2, $resumen->pedidosAtrasados);
        $this->assertSame('Rotulación Pérez y Maratón Xela', $resumen->quienesVanAtrasados());

        $this->assertSame(
            [
                ['Rotulación Pérez', 'Venció el 4 sep', SituacionEntrega::Atrasado],
                ['Maratón Xela', 'Venció el 8 sep', SituacionEntrega::Atrasado],
                ['Escuela San José', 'Hoy, 10:00 AM', SituacionEntrega::Atrasado],
                ['Colegio Belén', 'Hoy, 4:00 PM', SituacionEntrega::EnProduccion],
                ['Cervecería Zona 4', 'Mañana', SituacionEntrega::Listo],
            ],
            array_map(static fn (EntregaProxima $entrega): array => [$entrega->cliente, $entrega->cuando(), $entrega->situacion], $resumen->entregas),
        );

        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('2 entregas para hoy')
            ->assertSee('1 va con retraso')
            ->assertSee('1 ya pasó su fecha')
            ->assertSee('2 pedidos atrasados')
            ->assertSee('Rotulación Pérez y Maratón Xela pasaron su fecha.')
            ->assertSee('10 piezas')
            ->assertDontSee('Hotel Antigua Real')
            ->assertDontSee('Ya entregado');
    }

    public function test_los_pedidos_nuevos_son_los_registrados_desde_el_lunes(): void
    {
        $this->pedido('De hoy', '2026-09-15');
        $this->pedido('Del lunes', '2026-09-15', creado: '2026-09-07 08:00:00');
        $this->pedido('Del domingo', '2026-09-15', creado: '2026-09-06 23:30:00');
        $this->pedido('Rechazado esta semana', '2026-09-15', estado: EstadoPedido::Rechazado);

        $this->assertSame(2, $this->resumen($this->duenoDe($this->taller))->pedidosNuevos);
    }

    public function test_la_situacion_de_una_entrega_sale_del_estado_y_del_mockup(): void
    {
        $recibido = $this->pedido('Cafetería La Ceiba', '2026-09-11', estado: EstadoPedido::Recibido);
        $porAprobar = $this->pedido('Taller Mecánico Sur', '2026-09-12', estado: EstadoPedido::Aprobado);
        $this->pedido('Bar La Bodeguita', '2026-09-13', estado: EstadoPedido::ListoParaEntregar);

        $this->mockup($recibido, EstadoMockup::Aprobado, '2026-09-01 09:00:00');
        $this->mockup($porAprobar, EstadoMockup::EsperandoAprobacion, '2026-09-07 09:00:00');

        $resumen = $this->resumen($this->duenoDe($this->taller));

        $this->assertSame(
            [SituacionEntrega::EnCola, SituacionEntrega::PorAprobar, SituacionEntrega::ListoParaEntregar],
            array_column($resumen->entregas, 'situacion'),
        );
        $this->assertSame(['Viernes 11', 'Sábado 12', 'Domingo 13'], array_map(static fn (EntregaProxima $entrega): string => $entrega->cuando(), $resumen->entregas));
        $this->assertSame(1, $resumen->mockupsPorAprobar);
        $this->assertSame(2, $resumen->diasEsperandoMockup);

        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('1 mockup por aprobar')
            ->assertSee('desde hace 2 días.')
            ->assertSee('En cola')
            ->assertSee('Por aprobar')
            ->assertSee('Listo p/ entregar');
    }

    public function test_la_carga_suma_una_vez_las_piezas_programadas_esta_semana_en_cada_tecnica(): void
    {
        $serigrafia = $this->tecnica('serigrafia', 'Serigrafía');
        $bordado = $this->tecnica('bordado', 'Bordado');
        $pulpo = $this->maquina($serigrafia);
        $bordadora = $this->maquina($bordado);
        $camisas = $this->servicio($serigrafia);
        $gorras = $this->servicio($bordado);

        foreach ([[$serigrafia, 1000], [$bordado, 500]] as [$tecnica, $piezas]) {
            CapacidadTecnica::query()->create(['taller_id' => $this->taller->id, 'tecnica_id' => $tecnica->id, 'declarada_piezas_semana' => $piezas]);
        }

        // Dos días en la misma máquina: sus 200 piezas cuentan una sola vez.
        $largo = $this->pedido('Colegio Belén', '2026-09-11', piezas: 200, servicio: $camisas);
        $this->programar($largo, $pulpo, '2026-09-07');
        $this->programar($largo, $pulpo, '2026-09-08');

        // Camisas y gorras: cada producto carga solo a su técnica.
        $mixto = $this->pedido('Cervecería Zona 4', '2026-09-12', piezas: 100, servicio: $camisas);
        PedidoItem::query()->create(['taller_id' => $this->taller->id, 'pedido_id' => $mixto->id, 'servicio_id' => $gorras->id, 'descripcion' => 'Gorras bordadas', 'cantidad' => 50, 'precio_unitario_centavos' => 5_000]);
        $this->programar($mixto, $pulpo, '2026-09-09');
        $this->programar($mixto, $bordadora, '2026-09-10');

        // Fuera de la semana, rechazado o sin máquina: no carga.
        $this->programar($this->pedido('Semana pasada', '2026-09-11', piezas: 400, servicio: $camisas), $pulpo, '2026-09-04');
        $this->programar($this->pedido('Rechazado', '2026-09-11', estado: EstadoPedido::Rechazado, piezas: 400, servicio: $camisas), $pulpo, '2026-09-09');
        $this->programar($this->pedido('Sin asignar', '2026-09-11', piezas: 400, servicio: $camisas), null, null);

        $carga = $this->resumen($this->duenoDe($this->taller))->carga;

        $this->assertSame(
            [['Serigrafía', 300, 1000, 30], ['Bordado', 50, 500, 10]],
            array_map(static fn ($tecnica): array => [$tecnica->nombre, $tecnica->programadas, $tecnica->capacidad, $tecnica->porcentaje()], $carga->tecnicas),
        );
        $this->assertSame(77, $carga->disponible());
        $this->assertSame('Serigrafía', $carga->conMasEspacio()->nombre);

        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('77%')
            ->assertSee('Serigrafía con más espacio')
            ->assertSee('300 de 1,000 piezas programadas')
            ->assertSee('Todavía te queda espacio en serigrafía.');
    }

    public function test_los_ingresos_del_mes_ignoran_los_cobros_anulados_y_se_comparan_con_el_mes_anterior(): void
    {
        $pedido = $this->pedido('Colegio Belén', '2026-09-11');

        $this->pago($pedido, 600_000, '2026-09-01');
        $this->pago($pedido, 240_000, '2026-09-09');
        $this->pago($pedido, 999_900, '2026-09-05', anulado: true);
        $this->pago($pedido, 750_000, '2026-08-31');
        $this->pago($pedido, 400_000, '2026-07-31');

        $ingresos = $this->resumen($this->duenoDe($this->taller))->ingresos;

        $this->assertSame(840_000, $ingresos->mesCentavos);
        $this->assertSame(750_000, $ingresos->mesAnteriorCentavos);
        $this->assertSame(12, $ingresos->variacion());

        $this->pantalla($this->duenoDe($this->taller))->assertSee('Q 8,400')->assertSee('+12% contra agosto');
    }

    public function test_avisa_solo_de_los_insumos_que_llegaron_a_su_punto_de_reorden_con_el_aviso_encendido(): void
    {
        $this->pedido('Colegio Belén', '2026-09-11');
        $this->insumo('Tinta blanca plastisol', 3, 20);
        $this->insumo('Hilo negro', 40, 15);
        $this->insumo('Film DTF', 1, 3, avisar: false);

        $resumen = $this->resumen($this->duenoDe($this->taller));

        $this->assertSame(['Tinta blanca plastisol'], $resumen->insumosPorReponer->pluck('nombre')->all());

        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('Material bajo')
            ->assertSee('Tinta blanca plastisol: quedan 3 de 20 galones.')
            ->assertSee('Ver inventario');
    }

    // --- Aislamiento y permisos -----------------------------------------------

    public function test_los_numeros_no_mezclan_datos_de_otro_taller(): void
    {
        $otro = $this->crearTaller();
        $serigrafia = $this->tecnica('serigrafia', 'Serigrafía');

        foreach ([$this->taller, $otro] as $taller) {
            CapacidadTecnica::query()->create(['taller_id' => $taller->id, 'tecnica_id' => $serigrafia->id, 'declarada_piezas_semana' => 1000]);
        }

        $propio = $this->pedido('Colegio Belén', '2026-09-09', piezas: 100);
        $this->programar($propio, $this->maquina($serigrafia), '2026-09-09');
        $this->pago($propio, 100_000, '2026-09-02');

        foreach (['Ajeno uno', 'Ajeno dos', 'Ajeno tres'] as $cliente) {
            $ajeno = $this->pedido($cliente, '2026-09-08', taller: $otro, piezas: 300);
            $this->programar($ajeno, $this->maquina($serigrafia, $otro), '2026-09-09');
            $this->pago($ajeno, 900_000, '2026-09-02');
            $this->mockup($ajeno, EstadoMockup::EsperandoAprobacion, '2026-09-01 09:00:00');
        }
        $this->insumo('Tinta ajena', 0, 10, taller: $otro);

        $resumen = $this->resumen($this->duenoDe($this->taller));

        $this->assertSame(1, $resumen->pedidosActivos);
        $this->assertSame(1, $resumen->entregasHoy);
        $this->assertSame(0, $resumen->pedidosAtrasados);
        $this->assertSame(0, $resumen->mockupsPorAprobar);
        $this->assertSame(100, $resumen->carga->tecnicas[0]->programadas);
        $this->assertSame(100_000, $resumen->ingresos->mesCentavos);
        $this->assertTrue($resumen->insumosPorReponer->isEmpty());
        $this->assertSame(['Colegio Belén'], array_column($resumen->entregas, 'cliente'));

        $this->pantalla($this->duenoDe($this->taller))->assertDontSee('Ajeno')->assertDontSee('Tinta ajena');

        // Y el otro taller ve solo lo suyo.
        $this->assertSame(3, $this->resumen($this->duenoDe($otro), $otro)->pedidosActivos);
    }

    public function test_el_operario_solo_ve_los_pedidos_que_tiene_asignados(): void
    {
        $operario = $this->miembro(ClaveRol::Operario);
        $colega = $this->miembro(ClaveRol::Operario);
        $maquina = $this->maquina($this->tecnica('serigrafia', 'Serigrafía'));
        CapacidadTecnica::query()->create(['taller_id' => $this->taller->id, 'tecnica_id' => $maquina->tecnica_id, 'declarada_piezas_semana' => 1000]);

        $asignado = $this->pedido('Colegio Belén', '2026-09-09', '16:00');
        $this->programar($asignado, $maquina, '2026-09-09', $operario);

        $deOtro = $this->pedido('Maratón Xela', '2026-09-08');
        $this->programar($deOtro, $maquina, '2026-09-08', $colega);
        $this->mockup($deOtro, EstadoMockup::EsperandoAprobacion, '2026-09-07 09:00:00');

        $this->pedido('Cervecería Zona 4', '2026-09-09');
        $this->pago($asignado, 500_000, '2026-09-02');
        $this->insumo('Tinta blanca plastisol', 3, 20);

        $resumen = $this->resumen($operario);

        $this->assertSame(1, $resumen->pedidosActivos);
        $this->assertSame(1, $resumen->pedidosNuevos);
        $this->assertSame(1, $resumen->entregasHoy);
        $this->assertSame(0, $resumen->pedidosAtrasados);
        $this->assertSame(0, $resumen->mockupsPorAprobar);
        $this->assertSame(['Colegio Belén'], array_column($resumen->entregas, 'cliente'));
        $this->assertNull($resumen->carga);
        $this->assertNull($resumen->ingresos);
        $this->assertTrue($resumen->insumosPorReponer->isEmpty());

        $this->pantalla($operario)
            ->assertSee('Colegio Belén')
            ->assertSee('Ver todos')
            ->assertDontSee('Maratón Xela')
            ->assertDontSee('Cervecería Zona 4')
            ->assertDontSee('Nuevo pedido')
            ->assertDontSee('Capacidad disponible')
            ->assertDontSee('Carga de la semana')
            ->assertDontSee('Ingresos del mes')
            ->assertDontSee('Material bajo')
            ->assertDontSee('pedidos atrasados');
    }

    public function test_ventas_ve_todos_los_pedidos_pero_no_ingresos_ni_inventario_ni_carga(): void
    {
        $ventas = $this->miembro(ClaveRol::Ventas);
        $maquina = $this->maquina($this->tecnica('serigrafia', 'Serigrafía'));
        CapacidadTecnica::query()->create(['taller_id' => $this->taller->id, 'tecnica_id' => $maquina->tecnica_id, 'declarada_piezas_semana' => 1000]);

        $pedido = $this->pedido('Colegio Belén', '2026-09-09');
        $this->mockup($this->pedido('Maratón Xela', '2026-09-08'), EstadoMockup::EsperandoAprobacion, '2026-09-09 09:00:00');
        $this->pago($pedido, 500_000, '2026-09-02');
        $this->insumo('Tinta blanca plastisol', 3, 20);

        $resumen = $this->resumen($ventas);

        $this->assertSame(2, $resumen->pedidosActivos);
        $this->assertNull($resumen->ingresos);
        $this->assertNull($resumen->carga);
        $this->assertTrue($resumen->insumosPorReponer->isEmpty());

        $this->pantalla($ventas)
            ->assertSee('Nuevo pedido')
            ->assertSee('Maratón Xela pasó su fecha.')
            ->assertSee('Revisar pedidos')
            ->assertSee('Enviar recordatorio')
            ->assertSee('desde hoy.')
            ->assertDontSee('Ingresos del mes')
            ->assertDontSee('Q 5,000')
            ->assertDontSee('Capacidad disponible')
            ->assertDontSee('Material bajo');
    }

    public function test_el_gerente_ve_carga_inventario_e_ingresos(): void
    {
        $gerente = $this->miembro(ClaveRol::Gerente);
        $this->pago($this->pedido('Colegio Belén', '2026-09-09'), 500_000, '2026-09-02');
        $this->insumo('Tinta blanca plastisol', 0, 20);

        $this->pantalla($gerente)
            ->assertSee('Q 5,000')
            ->assertSee('Sin cobros en agosto')
            ->assertSee('Falta declarar tu capacidad')
            ->assertSee('Tinta blanca plastisol: ya no queda en existencia.');
    }

    // --- Ayudas ---------------------------------------------------------------

    private function miembro(ClaveRol $rol): Usuario
    {
        return $rol === ClaveRol::Dueno ? $this->duenoDe($this->taller) : $this->crearMiembro($this->taller, $rol);
    }

    private function resumen(Usuario $usuario, ?Taller $taller = null): Resumen
    {
        $taller ??= $this->taller;
        $this->trabajarEn($taller, $usuario);

        try {
            return $this->app->make(ResumenDelTaller::class)->para($taller, $usuario);
        } finally {
            $this->contexto()->usarPlataforma();
        }
    }

    /**
     * La pantalla ya cargada, como la ve la persona en su taller.
     */
    private function pantalla(Usuario $usuario): Testable
    {
        $this->trabajarEn($this->taller, $usuario);

        try {
            return Livewire::withoutLazyLoading()->test(Inicio::class);
        } finally {
            $this->contexto()->usarPlataforma();
        }
    }

    private function pedido(
        string $cliente,
        string $entrega,
        ?string $hora = null,
        EstadoPedido $estado = EstadoPedido::EnProduccion,
        ?Taller $taller = null,
        int $piezas = 10,
        ?Servicio $servicio = null,
        bool $entregado = false,
        ?string $creado = null,
    ): Pedido {
        $taller ??= $this->taller;

        $pedido = new Pedido([
            'taller_id' => $taller->id,
            'numero' => $this->numero++,
            'cliente_id' => Cliente::query()->create(['taller_id' => $taller->id, 'nombre' => $cliente, 'telefono' => '5550 1001'])->id,
            'fecha_entrega' => $entrega,
            'hora_entrega' => $hora,
        ]);
        $pedido->forceFill([
            'estado' => $estado,
            'entregado_at' => $entregado ? now() : null,
            'created_at' => $creado ?? now(),
        ])->save();

        PedidoItem::query()->create([
            'taller_id' => $taller->id,
            'pedido_id' => $pedido->id,
            'servicio_id' => $servicio?->id,
            'descripcion' => 'Piezas',
            'cantidad' => $piezas,
            'precio_unitario_centavos' => 4_500,
        ]);

        return $pedido;
    }

    private function tecnica(string $clave, ?string $nombre = null): Tecnica
    {
        return Tecnica::query()->firstOrCreate(['clave' => $clave], ['nombre' => $nombre ?? ucfirst($clave), 'orden' => Tecnica::query()->count()]);
    }

    private function maquina(Tecnica $tecnica, ?Taller $taller = null): Maquina
    {
        return Maquina::query()->create([
            'taller_id' => ($taller ?? $this->taller)->id,
            'tecnica_id' => $tecnica->id,
            'nombre' => 'Máquina de '.$tecnica->nombre,
            'tipo' => 'Otra',
        ]);
    }

    private function servicio(Tecnica $tecnica): Servicio
    {
        $categoria = Categoria::query()->create(['taller_id' => $this->taller->id, 'tecnica_id' => $tecnica->id, 'nombre' => $tecnica->nombre.' '.Categoria::query()->count()]);

        return Servicio::query()->create(['taller_id' => $this->taller->id, 'categoria_id' => $categoria->id, 'nombre' => 'Servicio de '.$tecnica->nombre]);
    }

    private function programar(Pedido $pedido, ?Maquina $maquina, ?string $fecha, ?Usuario $responsable = null): void
    {
        Programacion::query()->create([
            'taller_id' => $pedido->taller_id,
            'pedido_id' => $pedido->id,
            'maquina_id' => $maquina?->id,
            'responsable_id' => $responsable?->id,
            'fecha' => $fecha,
            'horas' => 4,
        ]);
    }

    private function mockup(Pedido $pedido, EstadoMockup $estado, string $enviado): void
    {
        (new Mockup(['taller_id' => $pedido->taller_id, 'pedido_id' => $pedido->id, 'enviado_at' => $enviado]))
            ->forceFill(['estado' => $estado])
            ->save();
    }

    private function pago(Pedido $pedido, int $centavos, string $fecha, bool $anulado = false): void
    {
        (new Pago(['taller_id' => $pedido->taller_id, 'pedido_id' => $pedido->id, 'tipo' => 'anticipo', 'monto_centavos' => $centavos, 'fecha' => $fecha, 'concepto' => 'Anticipo']))
            ->forceFill(['anulado_at' => $anulado ? now() : null])
            ->save();
    }

    private function insumo(string $nombre, float $existencia, float $reorden, bool $avisar = true, ?Taller $taller = null): void
    {
        Insumo::query()->create([
            'taller_id' => ($taller ?? $this->taller)->id,
            'nombre' => $nombre,
            'categoria' => 'tintas',
            'unidad' => 'galones',
            'existencia' => $existencia,
            'punto_reorden' => $reorden,
            'avisar_reorden' => $avisar,
        ]);
    }
}
