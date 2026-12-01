<?php

namespace Tests\Feature\Clientes;

use App\Enums\ClaveRol;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Quién entra a Clientes, a cada pantalla, y que el cliente de otro taller no existe.
 */
class ClientesAccesoTest extends PruebaDeClientes
{
    public function test_un_visitante_va_al_ingreso(): void
    {
        $this->get('/clientes')->assertRedirect('/ingresar');
        $this->get('/clientes/nuevo')->assertRedirect('/ingresar');
    }

    /**
     * @return array<string, array{ClaveRol, bool, bool}>
     */
    public static function roles(): array
    {
        return [
            'Dueño' => [ClaveRol::Dueno, true, true],
            'Gerente' => [ClaveRol::Gerente, true, true],
            'Ventas' => [ClaveRol::Ventas, true, true],
            'Operario' => [ClaveRol::Operario, false, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_cada_rol_entra_o_recibe_403_a_cada_pantalla(ClaveRol $rol, bool $entra, bool $agrega): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->entrarComo($this->miembro($rol), $this->taller);

        $verificar = static fn ($respuesta, bool $permitido) => $permitido ? $respuesta->assertOk() : $respuesta->assertForbidden();

        $verificar($this->get('/clientes'), $entra);
        $verificar($this->get('/clientes/'.$cliente->uuid), $entra);
        $verificar($this->get('/clientes/nuevo'), $agrega);
    }

    public function test_quien_solo_puede_ver_no_entra_a_agregar(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver']);
        $cliente = $this->cliente('Colegio Belén');

        $this->entrarComo($this->miembro(ClaveRol::Ventas), $this->taller);

        $this->get('/clientes')->assertOk()->assertDontSee('Agregar cliente');
        $this->get('/clientes/'.$cliente->uuid)->assertOk()->assertDontSee('Editar datos')->assertDontSee('Nuevo pedido');
        $this->get('/clientes/nuevo')->assertForbidden();
    }

    public function test_el_cliente_de_otro_taller_o_inexistente_da_404(): void
    {
        $otro = $this->crearTaller();
        $ajeno = $this->cliente('Cliente ajeno', taller: $otro);

        $this->entrarComo($this->duenoDe($this->taller), $this->taller);

        $this->get('/clientes/'.$ajeno->uuid)->assertNotFound();
        $this->get('/clientes/'.Str::uuid())->assertNotFound();
        $this->get('/clientes/'.$ajeno->id)->assertNotFound();
    }

    public function test_la_lista_responde_con_el_skeleton_y_la_cabecera_sin_traer_los_clientes(): void
    {
        $belen = $this->cliente('Colegio Belén');
        $this->pedido($belen, 1_250_000);
        $this->cliente('Cervecería Zona 4');

        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/clientes')
            ->assertOk()
            ->assertSee('Cargando tus clientes…')
            ->assertSee('2 clientes en tu cartera · Q 12,500 facturados')
            ->assertDontSee('Colegio Belén');
    }

    public function test_la_cabecera_no_dice_cuanto_se_facturo_a_quien_no_ve_precios(): void
    {
        $this->limitarRol(ClaveRol::Ventas, ['inicio.ver', 'clientes.ver']);
        $this->pedido($this->cliente('Colegio Belén'), 1_250_000);

        $this->entrarComo($this->miembro(ClaveRol::Ventas), $this->taller)
            ->get('/clientes')
            ->assertSee('1 cliente en tu cartera')
            ->assertDontSee('facturados');
    }

    public function test_sin_clientes_la_cabecera_es_la_del_estado_vacio(): void
    {
        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/clientes')
            ->assertSee('Tu cartera de clientes');
    }

    public function test_el_cliente_pone_su_nombre_y_su_contacto_en_la_barra_superior(): void
    {
        $cliente = $this->cliente('Colegio Belén', ['contacto' => 'Ana Gómez', 'telefono' => '5548 2210']);

        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/clientes/'.$cliente->uuid)
            ->assertOk()
            ->assertSee('Ana Gómez · 5548 2210')
            ->assertSee('Colegio Belén');
    }
}
