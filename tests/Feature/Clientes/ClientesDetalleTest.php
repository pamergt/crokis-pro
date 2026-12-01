<?php

namespace Tests\Feature\Clientes;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\Clientes\Detalle;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\NotaCliente;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * El detalle de un cliente: datos, historial, resumen y notas internas.
 * Fechas fijas: miércoles 9 de septiembre de 2026.
 */
class ClientesDetalleTest extends PruebaDeClientes
{
    private Cliente $belen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');

        $this->belen = $this->cliente('Colegio Belén', [
            'tipo' => 'colegio',
            'contacto' => 'Ana Gómez',
            'puesto' => 'Coordinadora administrativa',
            'telefono' => '5548 2210',
            'correo' => 'compras@colegiobelen.edu.gt',
            'nit' => '2841902-6',
            'direccion' => '5a avenida 12-40, zona 9',
            'forma_pago' => 'anticipo_70',
            'created_at' => '2023-03-14 10:00:00',
        ]);
    }

    public function test_muestra_los_datos_de_contacto_y_desde_cuando_es_cliente(): void
    {
        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('Colegio Belén')
            ->assertSee('Cliente desde marzo 2023 · 0 pedidos')
            ->assertSee('Ana Gómez · Coordinadora administrativa')
            ->assertSee('5548 2210')
            ->assertSee('compras@colegiobelen.edu.gt')
            ->assertSee('2841902-6')
            ->assertSee('5a avenida 12-40, zona 9')
            ->assertSee('Anticipo 70%');
    }

    public function test_un_dato_que_falta_se_dibuja_como_raya(): void
    {
        $this->belen->forceFill(['correo' => null, 'nit' => null, 'direccion' => null, 'contacto' => null, 'puesto' => null])->save();

        $this->pantalla($this->duenoDe($this->taller))->assertSee('—');
    }

    public function test_el_historial_trae_los_cinco_ultimos_pedidos_con_su_estado_y_monto(): void
    {
        $servicio = $this->servicio('Playera 2 colores');

        foreach (range(1, 6) as $dia) {
            $this->pedido($this->belen, $dia * 100_000, creado: "2026-08-0{$dia} 10:00:00", entrega: '2026-08-20', producto: "Lote {$dia}", estado: EstadoPedido::EntregadoEnTaller);
        }

        $this->pedido($this->belen, 1_400_000, EstadoPedido::EnProduccion, entrega: '2026-09-09', producto: 'Camisas cuello redondo', piezas: 120, servicio: $servicio);
        $this->pedido($this->belen, 99, EstadoPedido::Borrador);

        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('5 de 7 pedidos')
            ->assertSeeInOrder(['PD-1007', '120 camisas cuello redondo', 'Serigrafía', 'Entrega hoy', 'En producción', 'Q 14,000.00'])
            ->assertSee('10 lote 6')
            ->assertSee('Entregado')
            ->assertDontSee('10 lote 2')
            ->assertDontSee('Q 0.99');
    }

    public function test_el_resumen_calcula_pedidos_total_ticket_saldo_y_lo_que_mas_pide(): void
    {
        $camisas = $this->servicio('Playera 2 colores');
        $gorras = $this->servicio('Gorra bordada');
        $uno = $this->pedido($this->belen, 1_400_000, piezas: 120, servicio: $camisas);
        $this->pedido($this->belen, 3_100_000, piezas: 200, servicio: $camisas);
        $this->pedido($this->belen, 500_000, piezas: 20, servicio: $gorras);
        $this->cobro($uno, 1_000_000);

        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('Cliente desde marzo 2023 · 3 pedidos')
            ->assertSeeInOrder(['Pedidos', '3', 'Total gastado', 'Q 50,000', 'Ticket promedio', 'Q 16,667', 'Saldo pendiente', 'Q 40,000'])
            ->assertSeeInOrder(['Lo que más te pide', 'Playera 2 colores', 'Gorra bordada']);
    }

    public function test_un_cliente_sin_pedidos_lo_dice_y_su_saldo_es_cero(): void
    {
        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('Todavía no tiene pedidos.')
            ->assertSee('Todavía no te pidió nada.')
            ->assertSee('Q 0');
    }

    public function test_las_notas_van_de_la_mas_nueva_a_la_mas_antigua_con_su_autor_y_fecha(): void
    {
        $paolo = $this->duenoDe($this->taller);
        $marta = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $marta->forceFill(['nombre' => 'Marta Cifuentes'])->save();

        $this->nota($paolo, 'La orden de compra la firma el director.', '2026-08-18 09:00:00');
        $this->nota($marta, 'El saldo lo pagan contra entrega.', '2026-09-02 09:00:00');

        $this->pantalla($paolo)
            ->assertSee('Solo las ve tu equipo. El cliente nunca las lee.')
            ->assertSeeInOrder(['El saldo lo pagan contra entrega.', 'Marta Cifuentes · 2 sep', 'La orden de compra la firma el director.', $paolo->nombre.' · 18 ago']);
    }

    public function test_guardar_una_nota_la_agrega_arriba_con_el_autor_y_limpia_el_cuadro(): void
    {
        $paolo = $this->duenoDe($this->taller);

        $this->pantalla($paolo)
            ->set('nota', '  Paga contra entrega.  ')
            ->call('guardarNota')
            ->assertSet('nota', '')
            ->assertSee('Paga contra entrega.')
            ->assertSee($paolo->nombre.' · ahora');

        $nota = NotaCliente::query()->sole();
        $this->assertSame('Paga contra entrega.', $nota->texto);
        $this->assertSame($paolo->id, $nota->usuario_id);
        $this->assertSame($this->belen->id, $nota->cliente_id);
        $this->assertSame($this->taller->id, $nota->taller_id);
    }

    public function test_una_nota_vacia_o_demasiado_larga_se_rechaza(): void
    {
        $this->pantalla($this->duenoDe($this->taller))
            ->set('nota', '   ')
            ->call('guardarNota')
            ->assertHasErrors(['nota'])
            ->assertSee('Escribí la nota antes de guardarla.')
            ->set('nota', str_repeat('a', 2001))
            ->call('guardarNota')
            ->assertHasErrors(['nota']);

        $this->assertSame(0, NotaCliente::query()->count());
    }

    public function test_quien_solo_ve_no_ve_el_cuadro_de_notas_ni_puede_guardarlas(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver']);
        $this->nota($this->duenoDe($this->taller), 'Nota existente.', '2026-09-02 09:00:00');

        $pantalla = $this->pantalla($this->miembro(ClaveRol::Ventas))
            ->assertSee('Nota existente.')
            ->assertDontSee('Guardar nota');

        $pantalla->set('nota', 'Intento')->call('guardarNota')->assertForbidden();
        $this->assertSame(1, NotaCliente::query()->count());
    }

    public function test_sin_ver_precios_el_historial_y_el_resumen_no_enseñan_dinero(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver']);
        $this->cobro($this->pedido($this->belen, 1_234_500), 100_000);

        $this->pantalla($this->miembro(ClaveRol::Ventas))
            ->assertSee('PD-1001')
            ->assertDontSee('12,345')
            ->assertDontSee('Total gastado')
            ->assertDontSee('Ticket promedio')
            ->assertDontSee('Saldo pendiente');
    }

    public function test_los_paneles_piden_su_permiso(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver', 'pedidos.gestionar']);

        $this->pantalla($this->miembro(ClaveRol::Ventas))->call('abrirEdicion')->assertForbidden();
        $this->pantalla($this->miembro(ClaveRol::Ventas))->call('abrirPedido')->assertOk()->assertSet('panel', Detalle::PANEL_PEDIDO);

        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver', 'clientes.gestionar']);
        $this->pantalla($this->miembro(ClaveRol::Ventas))->call('abrirPedido')->assertForbidden();
    }

    public function test_el_cliente_de_otro_taller_no_se_puede_abrir(): void
    {
        $otro = $this->crearTaller();
        $ajeno = $this->cliente('Cliente ajeno', taller: $otro);
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(Detalle::class, ['cliente' => $ajeno->uuid])->assertNotFound();
    }

    public function test_quien_no_puede_ver_clientes_no_abre_el_detalle(): void
    {
        $this->trabajarEn($this->taller, $this->miembro(ClaveRol::Operario));

        Livewire::test(Detalle::class, ['cliente' => $this->belen->uuid])->assertForbidden();
    }

    private function nota(Usuario $autor, string $texto, string $cuando): void
    {
        $nota = new NotaCliente(['taller_id' => $this->taller->id, 'cliente_id' => $this->belen->id, 'usuario_id' => $autor->id, 'texto' => $texto]);
        $nota->forceFill(['created_at' => $cuando])->save();
    }

    private function pantalla(Usuario $usuario): Testable
    {
        $this->trabajarEn($this->taller, $usuario);

        return Livewire::test(Detalle::class, ['cliente' => $this->belen->uuid]);
    }
}
