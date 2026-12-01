<?php

namespace Tests\Feature\Clientes;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\Clientes;
use App\Models\Seguridad\Usuario;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * La lista de clientes ya cargada: con datos, vacía, sin resultados y
 * lo que cada rol ve de dinero. Fechas fijas: miércoles 9 de septiembre de 2026.
 */
class ClientesListaTest extends PruebaDeClientes
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');
    }

    public function test_muestra_cada_cliente_con_sus_pedidos_total_ultimo_pedido_y_saldo(): void
    {
        $belen = $this->cliente('Colegio Belén', ['tipo' => 'colegio', 'contacto' => 'Ana Gómez', 'telefono' => '5548 2210']);
        $this->cobro($this->pedido($belen, 1_400_000, entrega: '2026-09-09'), 400_000);
        $this->pedido($belen, 3_100_000, entrega: '2026-09-16', creado: '2026-09-01 10:00:00');

        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('Colegio Belén')
            ->assertSee('Colegio')
            ->assertSee('Ana Gómez')
            ->assertSee('5548 2210')
            ->assertSeeInOrder(['Q 45,000', 'Hoy', 'Saldo Q 41,000'])
            ->assertSee('Pedido más reciente')
            ->assertSee('Más han gastado')
            ->assertSee('Agregar cliente')
            ->assertSee('Tu cartera es tuya');
    }

    public function test_un_cliente_sin_saldo_lo_dice(): void
    {
        $cliente = $this->cliente('Gimnasio Titán');
        $this->cobro($this->pedido($cliente, 500_000), 500_000);

        $this->pantalla($this->duenoDe($this->taller))->assertSee('Sin saldo')->assertDontSee('Saldo Q');
    }

    public function test_sin_clientes_muestra_el_estado_vacio_con_la_invitacion_a_agregar_el_primero(): void
    {
        $this->pantalla($this->duenoDe($this->taller))
            ->assertSee('Todavía no tenés clientes guardados')
            ->assertSee('Agregá tu primer cliente')
            ->assertDontSee('Buscá por cliente, contacto o teléfono');
    }

    public function test_sin_permiso_para_agregar_el_estado_vacio_no_ofrece_el_boton(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver']);

        $this->pantalla($this->miembro(ClaveRol::Ventas))
            ->assertSee('Todavía no tenés clientes guardados')
            ->assertDontSee('Agregá tu primer cliente');
    }

    public function test_la_busqueda_filtra_y_sin_coincidencias_lo_dice(): void
    {
        $this->cliente('Colegio Belén', ['contacto' => 'Ana Gómez']);
        $this->cliente('Taller Mecánico Sur', ['contacto' => 'Byron Estrada']);

        $this->pantalla($this->duenoDe($this->taller))
            ->set('busqueda', 'byron')
            ->assertSee('Taller Mecánico Sur')
            ->assertDontSee('Colegio Belén')
            ->set('busqueda', 'zzz')
            ->assertSee('Ningún cliente coincide')
            ->assertDontSee('Todavía no tenés clientes guardados');
    }

    public function test_el_orden_cambia_la_lista(): void
    {
        $this->pedido($this->cliente('Pocos pedidos'), 9_000_000);
        $muchos = $this->cliente('Muchos pedidos');
        $this->pedido($muchos, 100_000);
        $this->pedido($muchos, 100_000);

        $pantalla = $this->pantalla($this->duenoDe($this->taller));

        $pantalla->set('orden', 'gastado')->assertSeeInOrder(['Pocos pedidos', 'Muchos pedidos']);
        $pantalla->set('orden', 'pedidos')->assertSeeInOrder(['Muchos pedidos', 'Pocos pedidos']);
        $pantalla->set('orden', 'nombre')->assertSeeInOrder(['Muchos pedidos', 'Pocos pedidos']);
    }

    public function test_un_pedido_descartado_no_cuenta_en_la_lista(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->pedido($cliente, 777_700, EstadoPedido::Rechazado);

        $this->pantalla($this->duenoDe($this->taller))->assertSee('Sin pedidos')->assertDontSee('7,777');
    }

    public function test_nunca_aparece_un_cliente_de_otro_taller(): void
    {
        $otro = $this->crearTaller();
        $this->cliente('Cliente ajeno', taller: $otro);
        $this->cliente('Cliente propio');

        $this->pantalla($this->duenoDe($this->taller))->assertSee('Cliente propio')->assertDontSee('Cliente ajeno');
    }

    public function test_sin_ver_precios_no_se_dibujan_totales_ni_el_orden_por_gasto(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver']);
        $this->cobro($this->pedido($this->cliente('Colegio Belén'), 1_234_500), 100_000);

        $pantalla = $this->pantalla($this->miembro(ClaveRol::Ventas));

        $pantalla->assertSee('Colegio Belén')
            ->assertDontSee('12,345')
            ->assertDontSee('Total gastado')
            ->assertDontSee('Saldo')
            ->assertDontSee('Más han gastado');

        // Un orden que enseñaría el gasto cae al predeterminado.
        $pantalla->set('orden', 'gastado')->assertSet('orden', 'reciente');
    }

    public function test_ver_precios_sin_ver_cobros_enseña_totales_pero_no_saldos(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver', 'pedidos.ver_precios']);
        $this->cobro($this->pedido($this->cliente('Colegio Belén'), 1_234_500), 100_000);

        $this->pantalla($this->miembro(ClaveRol::Ventas))
            ->assertSee('Q 12,345')
            ->assertDontSee('Saldo')
            ->assertDontSee('Sin saldo');
    }

    public function test_ver_mas_clientes_pide_otra_pagina(): void
    {
        foreach (range(1, 52) as $n) {
            $this->cliente(sprintf('Cliente %02d', $n));
        }

        $pantalla = $this->pantalla($this->duenoDe($this->taller))
            ->set('orden', 'nombre')
            ->assertSee('Cliente 50')
            ->assertDontSee('Cliente 51')
            ->assertSee('Ver más clientes');

        $pantalla->call('verMas')->assertSee('Cliente 52')->assertDontSee('Ver más clientes');
    }

    public function test_muestra_una_sola_vez_el_aviso_que_dejo_otra_pantalla(): void
    {
        $this->cliente('Colegio Belén');
        session()->put('clientes.aviso', 'Eliminaste a Panadería Sol de tu cartera.');

        $this->pantalla($this->duenoDe($this->taller))->assertSee('Eliminaste a Panadería Sol de tu cartera.');

        $this->assertNull(session('clientes.aviso'));
    }

    public function test_quien_no_puede_ver_clientes_recibe_403_tambien_en_el_componente(): void
    {
        $operario = $this->miembro(ClaveRol::Operario);
        $this->trabajarEn($this->taller, $operario);

        Livewire::withoutLazyLoading()->test(Clientes::class)->assertForbidden();
    }

    private function pantalla(Usuario $usuario): Testable
    {
        $this->trabajarEn($this->taller, $usuario);

        return Livewire::withoutLazyLoading()->test(Clientes::class);
    }
}
