<?php

namespace Tests\Feature\Clientes;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\Clientes\Edicion;
use App\Livewire\Taller\Clientes\Nuevo;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\NotaCliente;
use Livewire\Livewire;

/**
 * Agregar un cliente y los paneles de edición y baja.
 */
class ClientesFormulariosTest extends PruebaDeClientes
{
    public function test_agregar_un_cliente_lo_guarda_con_su_nota_y_lleva_a_su_detalle(): void
    {
        $this->trabajarEn($this->taller, $dueno = $this->duenoDe($this->taller));

        Livewire::test(Nuevo::class)
            ->set('nombre', 'Colegio Belén')
            ->set('tipo', 'colegio')
            ->set('contacto', 'Ana Gómez')
            ->set('telefono', '55482210')
            ->set('correo', 'COMPRAS@colegiobelen.edu.gt')
            ->set('nit', '28419026')
            ->set('direccion', '5a avenida 12-40, zona 9')
            ->set('forma_pago', 'credito_30')
            ->set('nota', 'Paga contra entrega.')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.clientes.detalle', Cliente::query()->sole()->uuid));

        $cliente = Cliente::query()->sole();
        $this->assertSame('5548 2210', $cliente->telefono);
        $this->assertSame('colegio', $cliente->tipo);
        $this->assertSame('credito_30', $cliente->forma_pago);
        $this->assertSame('2841902-6', $cliente->nit);
        $this->assertSame('compras@colegiobelen.edu.gt', $cliente->correo);

        $nota = NotaCliente::query()->sole();
        $this->assertSame(['Paga contra entrega.', $dueno->id], [$nota->texto, $nota->usuario_id]);

        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'cliente.creado')->count());
        $this->assertSame('Guardaste a Colegio Belén en tu cartera.', session('clientes.aviso'));
    }

    public function test_el_formulario_arranca_con_empresa_y_50_por_ciento_de_anticipo(): void
    {
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(Nuevo::class)
            ->assertSet('tipo', 'empresa')
            ->assertSet('forma_pago', 'anticipo_50')
            ->assertSee('Con el nombre y un teléfono ya podés cotizarle.');
    }

    public function test_los_errores_salen_en_cada_campo_y_no_se_guarda_nada(): void
    {
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(Nuevo::class)
            ->set('correo', 'no es un correo')
            ->set('telefono', '12')
            ->call('guardar')
            ->assertHasErrors(['nombre', 'telefono', 'correo'])
            ->assertSee('Poné el nombre del cliente.')
            ->assertSee('Poné un teléfono de 8 dígitos, por ejemplo 5548 2210.')
            ->assertSee('Ese correo no se ve bien. Revisalo.')
            ->assertNoRedirect();

        $this->assertSame(0, Cliente::query()->count());
    }

    public function test_un_valor_inventado_de_tipo_o_forma_de_pago_se_rechaza(): void
    {
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(Nuevo::class)
            ->set('nombre', 'Ana')->set('telefono', '5548 2210')
            ->set('tipo', 'marciano')->set('forma_pago', 'trueque')
            ->call('guardar')
            ->assertHasErrors(['tipo', 'forma_pago']);
    }

    public function test_quien_no_gestiona_clientes_no_puede_agregar(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver']);
        $this->trabajarEn($this->taller, $this->miembro(ClaveRol::Ventas));

        Livewire::test(Nuevo::class)->assertForbidden();
        $this->assertSame(0, Cliente::query()->count());
    }

    public function test_editar_precarga_los_datos_los_guarda_y_vuelve_al_detalle(): void
    {
        $cliente = $this->cliente('Colegio Belén', ['contacto' => 'Ana Gómez', 'puesto' => 'Coordinadora', 'telefono' => '5548 2210', 'nit' => 'CF']);
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(Edicion::class, ['uuid' => $cliente->uuid])
            ->assertSet('nombre', 'Colegio Belén')
            ->assertSet('puesto', 'Coordinadora')
            ->assertSet('forma_pago', 'anticipo_50')
            ->assertSee('Colegio Belén · cliente desde')
            ->set('nombre', 'Colegio Belén Norte')
            ->set('puesto', '')
            ->set('forma_pago', 'contado')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.clientes.detalle', $cliente->uuid));

        $cliente->refresh();
        $this->assertSame(['Colegio Belén Norte', null, 'contado'], [$cliente->nombre, $cliente->puesto, $cliente->forma_pago]);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'cliente.editado')->count());
    }

    public function test_editar_valida_y_no_guarda_un_dato_malo(): void
    {
        $cliente = $this->cliente('Colegio Belén', ['telefono' => '5548 2210']);
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(Edicion::class, ['uuid' => $cliente->uuid])
            ->set('telefono', 'abc')
            ->set('nombre', '')
            ->call('guardar')
            ->assertHasErrors(['telefono', 'nombre']);

        $this->assertSame('5548 2210', $cliente->refresh()->telefono);
    }

    public function test_el_panel_de_edicion_pide_gestionar_clientes(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver']);
        $this->trabajarEn($this->taller, $this->miembro(ClaveRol::Ventas));

        Livewire::test(Edicion::class, ['uuid' => $cliente->uuid])->assertForbidden();
    }

    public function test_no_se_edita_un_cliente_de_otro_taller(): void
    {
        $ajeno = $this->cliente('Cliente ajeno', taller: $this->crearTaller());
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(Edicion::class, ['uuid' => $ajeno->uuid])->assertNotFound();

        $this->contexto()->usarPlataforma();
        $this->assertSame('Cliente ajeno', $ajeno->refresh()->nombre);
    }

    public function test_eliminar_pide_confirmacion_y_manda_la_lista_con_su_aviso(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(Edicion::class, ['uuid' => $cliente->uuid])
            ->assertSee('Eliminar cliente')
            ->call('pedirEliminar')
            ->assertSee('¿Eliminar a Colegio Belén de tu cartera?')
            ->call('cancelarEliminar')
            ->assertSee('Eliminar cliente')
            ->call('pedirEliminar')
            ->call('eliminar')
            ->assertRedirect(route('taller.clientes'));

        $this->assertSoftDeleted($cliente);
        $this->assertSame('Eliminaste a Colegio Belén de tu cartera.', session('clientes.aviso'));
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'cliente.eliminado')->count());
    }

    public function test_un_cliente_con_pedidos_no_se_ofrece_para_eliminar_y_el_servidor_tampoco_lo_borra(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->pedido($cliente, estado: EstadoPedido::EntregadoEnTaller);
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(Edicion::class, ['uuid' => $cliente->uuid])
            ->assertSee('no se puede eliminar')
            ->assertDontSee('Eliminar cliente')
            // Aunque alguien mande la acción a mano, la regla vive en el servidor.
            ->call('eliminar')
            ->assertHasErrors(['cliente'])
            ->assertNoRedirect();

        $this->assertNotSoftDeleted($cliente);
    }

    public function test_quien_no_gestiona_clientes_no_llega_a_eliminar(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver']);
        $this->trabajarEn($this->taller, $this->miembro(ClaveRol::Ventas));

        Livewire::test(Edicion::class, ['uuid' => $cliente->uuid])->assertForbidden();
        $this->assertNotSoftDeleted($cliente);
    }
}
