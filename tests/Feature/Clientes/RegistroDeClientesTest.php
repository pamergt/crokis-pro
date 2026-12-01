<?php

namespace Tests\Feature\Clientes;

use App\Enums\EstadoPedido;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\NotaCliente;
use App\Services\Auditoria\Bitacora;
use App\Services\Clientes\RegistroDeClientes;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Las reglas del dato: qué se valida, cómo se normaliza, cuándo se elimina
 * un cliente y qué queda en la bitácora.
 */
class RegistroDeClientesTest extends PruebaDeClientes
{
    private Usuario $actor;

    private Taller $otroTaller;

    protected function setUp(): void
    {
        parent::setUp();

        // Los talleres se crean antes de limitar el ámbito a uno.
        $this->otroTaller = $this->crearTaller();
        $this->actor = $this->duenoDe($this->taller);
        $this->trabajarEn($this->taller, $this->actor);
    }

    public function test_con_nombre_y_telefono_basta_y_el_resto_toma_sus_valores_predeterminados(): void
    {
        $cliente = $this->registro()->crear($this->actor, ['nombre' => 'Panadería Sol', 'telefono' => '55482210']);

        $this->assertSame('5548 2210', $cliente->telefono);
        $this->assertSame('empresa', $cliente->tipo);
        $this->assertSame('anticipo_50', $cliente->forma_pago);
        $this->assertNull($cliente->contacto);
        $this->assertSame($this->taller->id, $cliente->taller_id);
        $this->assertSame(0, NotaCliente::query()->count());
    }

    public function test_guarda_todos_los_datos_normalizados(): void
    {
        $cliente = $this->registro()->crear($this->actor, [
            'nombre' => '  Colegio Belén ',
            'tipo' => 'colegio',
            'contacto' => 'Ana Gómez',
            'puesto' => 'Coordinadora',
            'telefono' => '+502 5548-2210',
            'correo' => '  COMPRAS@ColegioBelen.edu.gt ',
            'nit' => '28419026',
            'direccion' => '5a avenida 12-40, zona 9',
            'forma_pago' => 'credito_30',
        ]);

        $this->assertSame('Colegio Belén', $cliente->nombre);
        $this->assertSame('5548 2210', $cliente->telefono);
        $this->assertSame('compras@colegiobelen.edu.gt', $cliente->correo);
        $this->assertSame('2841902-6', $cliente->nit);
        $this->assertSame('credito_30', $cliente->forma_pago);
    }

    public function test_el_nit_acepta_cf_con_guion_o_sin_el_y_digito_k(): void
    {
        foreach (['cf' => 'CF', 'C/F' => 'CF', '2841902-6' => '2841902-6', '55308171' => '5530817-1', '5530817k' => '5530817-K'] as $escrito => $guardado) {
            $this->assertSame($guardado, $this->registro()->crear($this->actor, ['nombre' => "NIT {$escrito}", 'telefono' => '5548 2210', 'nit' => $escrito])->nit, $escrito);
        }
    }

    public function test_la_nota_del_alta_queda_como_la_primera_nota_interna(): void
    {
        $cliente = $this->registro()->crear($this->actor, ['nombre' => 'Colegio Belén', 'telefono' => '5548 2210'], '  Siempre pagan contra entrega.  ');

        $nota = NotaCliente::query()->sole();
        $this->assertSame($cliente->id, $nota->cliente_id);
        $this->assertSame('Siempre pagan contra entrega.', $nota->texto);
        $this->assertSame($this->actor->id, $nota->usuario_id);
        $this->assertSame($this->taller->id, $nota->taller_id);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function datosInvalidos(): array
    {
        return [
            'sin nombre' => [['nombre' => '  ', 'telefono' => '5548 2210'], 'nombre'],
            'nombre largo' => [['nombre' => str_repeat('a', 161), 'telefono' => '5548 2210'], 'nombre'],
            'sin teléfono' => [['nombre' => 'Ana'], 'telefono'],
            'teléfono corto' => [['nombre' => 'Ana', 'telefono' => '5548 22'], 'telefono'],
            'teléfono con letras' => [['nombre' => 'Ana', 'telefono' => '5548 22ab'], 'telefono'],
            'correo roto' => [['nombre' => 'Ana', 'telefono' => '5548 2210', 'correo' => 'ana@'], 'correo'],
            'NIT roto' => [['nombre' => 'Ana', 'telefono' => '5548 2210', 'nit' => '12ab'], 'nit'],
            'tipo desconocido' => [['nombre' => 'Ana', 'telefono' => '5548 2210', 'tipo' => 'marciano'], 'tipo'],
            'forma de pago desconocida' => [['nombre' => 'Ana', 'telefono' => '5548 2210', 'forma_pago' => 'trueque'], 'forma_pago'],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    #[DataProvider('datosInvalidos')]
    public function test_rechaza_datos_que_no_sirven_y_no_guarda_nada(array $datos, string $campo): void
    {
        try {
            $this->registro()->crear($this->actor, $datos);
            $this->fail('Debió rechazar el dato.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($campo, $error->errors());
        }

        $this->assertSame(0, Cliente::query()->count());
    }

    public function test_los_datos_que_no_son_del_cliente_se_ignoran(): void
    {
        $cliente = $this->registro()->crear($this->actor, ['nombre' => 'Ana', 'telefono' => '5548 2210', 'taller_id' => $this->otroTaller->id, 'id' => 99, 'uuid' => 'x']);

        $this->assertSame($this->taller->id, $cliente->taller_id);
        $this->assertNotSame(99, $cliente->id);
    }

    public function test_crear_deja_rastro_en_la_bitacora(): void
    {
        $cliente = $this->registro()->crear($this->actor, ['nombre' => 'Colegio Belén', 'telefono' => '5548 2210']);

        $registro = RegistroAuditoria::query()->where('evento', 'cliente.creado')->sole();
        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($this->taller->id, $registro->taller_id);
        $this->assertSame($this->actor->id, $registro->usuario_id);
        $this->assertSame($cliente->id, $registro->sujeto_id);
        $this->assertStringContainsString('Colegio Belén', $registro->descripcion);
    }

    public function test_actualizar_cambia_solo_lo_que_viene_y_deja_el_antes_y_el_despues(): void
    {
        $cliente = $this->cliente('Colegio Belén', ['contacto' => 'Ana', 'forma_pago' => 'contado']);

        $this->registro()->actualizar($this->actor, $cliente, ['nombre' => 'Colegio Belén Norte', 'telefono' => '2205 4400', 'contacto' => '']);

        $cliente->refresh();
        $this->assertSame('Colegio Belén Norte', $cliente->nombre);
        $this->assertSame('2205 4400', $cliente->telefono);
        $this->assertNull($cliente->contacto);
        $this->assertSame('contado', $cliente->forma_pago);

        $registro = RegistroAuditoria::query()->where('evento', 'cliente.editado')->sole();
        $this->assertSame('Cambió: nombre, contacto, teléfono', $registro->detalle);
        $this->assertSame(['antes' => 'Colegio Belén', 'despues' => 'Colegio Belén Norte'], $registro->datos['nombre']);
    }

    public function test_actualizar_sin_cambios_no_deja_rastro(): void
    {
        $cliente = $this->cliente('Colegio Belén', ['telefono' => '5548 2210']);

        $this->registro()->actualizar($this->actor, $cliente, ['nombre' => 'Colegio Belén', 'telefono' => '55482210']);

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'cliente.editado')->count());
    }

    public function test_actualizar_valida_igual_que_crear(): void
    {
        $cliente = $this->cliente('Colegio Belén');

        $this->expectException(ValidationException::class);

        $this->registro()->actualizar($this->actor, $cliente, ['telefono' => 'abc']);
    }

    public function test_un_cliente_sin_pedidos_se_elimina_con_borrado_logico_y_rastro(): void
    {
        $cliente = $this->cliente('Colegio Belén');

        $this->registro()->eliminar($this->actor, $cliente);

        $this->assertSoftDeleted($cliente);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'cliente.eliminado')->count());
    }

    public function test_un_cliente_con_pedidos_no_se_elimina_ni_siquiera_con_un_borrador(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $this->pedido($cliente, estado: EstadoPedido::Borrador);

        try {
            $this->registro()->eliminar($this->actor, $cliente);
            $this->fail('Debió rechazar la baja.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('cliente', $error->errors());
        }

        $this->assertNotSoftDeleted($cliente);
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'cliente.eliminado')->count());
    }

    private function registro(): RegistroDeClientes
    {
        return app(RegistroDeClientes::class);
    }
}
