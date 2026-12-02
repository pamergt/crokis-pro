<?php

namespace Tests\Feature\Pedidos;

use App\Enums\EstadoPedido;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Models\Ventas\PrecioCliente;
use App\Services\Pedidos\ArteDelPedido;
use App\Services\Pedidos\RegistradorDePedidos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RegistradorDePedidosTest extends TestCase
{
    private Taller $taller;

    private Usuario $actor;

    private Cliente $cliente;

    private Servicio $servicio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taller = $this->crearTaller();
        $this->actor = $this->duenoDe($this->taller);
        $this->trabajarEn($this->taller, $this->actor);

        $this->cliente = Cliente::query()->create(['nombre' => 'Colegio Belén', 'telefono' => '5548 2210', 'forma_pago' => 'anticipo_50'])->refresh();
        $categoria = Categoria::query()->create(['nombre' => 'Serigrafía']);
        // refresh(): el modelo recién creado todavía no trae los valores por defecto de la base.
        $this->servicio = Servicio::query()->create(['categoria_id' => $categoria->id, 'nombre' => 'Playera 1 color'])->refresh();

        foreach ([[1, 99, 3800], [100, null, 3200]] as $orden => [$desde, $hasta, $precio]) {
            EscalaPrecio::query()->create(['servicio_id' => $this->servicio->id, 'desde' => $desde, 'hasta' => $hasta, 'precio_centavos' => $precio, 'orden' => $orden]);
        }
    }

    public function test_registra_el_pedido_con_numero_total_precio_congelado_e_historial(): void
    {
        $pedido = $this->registrar(120);

        $this->assertSame(1001, $pedido->numero);
        $this->assertSame(EstadoPedido::Recibido, $pedido->estado);
        $this->assertSame(384_000, $pedido->total_centavos);
        $this->assertSame('anticipo_50', $pedido->forma_pago);
        $this->assertSame($this->actor->id, $pedido->creado_por_id);

        $item = $pedido->items()->sole();
        $this->assertSame(3200, $item->precio_unitario_centavos);
        $this->assertNull($item->precio_especial_centavos);
        $this->assertEquals(['M' => 60, 'L' => 60], $item->tallas); // jsonb no conserva el orden de las claves

        $historial = PedidoHistorial::query()->where('pedido_id', $pedido->id)->sole();
        $this->assertSame('Pedido recibido', $historial->etiqueta);
        $this->assertSame('recibido', $historial->estado_nuevo);
    }

    public function test_el_correlativo_avanza_por_taller_y_no_repite(): void
    {
        $this->assertSame(1001, $this->registrar(10)->numero);
        $this->assertSame(1002, $this->registrar(10)->numero);
        $this->assertSame(1003, $this->registrar(10, borrador: true)->numero);
        $this->assertSame(1004, $this->taller->fresh()->siguiente_numero_pedido);
    }

    public function test_un_cambio_de_precio_del_catalogo_no_toca_lo_ya_cotizado(): void
    {
        $pedido = $this->registrar(10);

        EscalaPrecio::query()->where('servicio_id', $this->servicio->id)->update(['precio_centavos' => 9900]);

        $this->assertSame(3800, $pedido->items()->sole()->precio_unitario_centavos);
        $this->assertSame(38_000, $pedido->fresh()->total_centavos);
    }

    public function test_el_precio_especial_del_cliente_o_del_pedido_se_aplica_y_queda_registrado(): void
    {
        PrecioCliente::query()->create(['cliente_id' => $this->cliente->id, 'servicio_id' => $this->servicio->id, 'precio_centavos' => 3000]);

        $delCliente = $this->registrar(10)->items()->sole();
        $this->assertSame([3800, 3000], [$delCliente->precio_unitario_centavos, $delCliente->precio_especial_centavos]);

        $delPedido = $this->registrar(10, especial: 2500);
        $this->assertSame(25_000, $delPedido->total_centavos);
        $this->assertSame(2500, $delPedido->items()->sole()->precio_especial_centavos);
    }

    public function test_un_borrador_no_es_un_pedido_registrado(): void
    {
        $this->assertSame(EstadoPedido::Borrador, $this->registrar(10, borrador: true)->estado);
    }

    public function test_rechaza_servicios_pausados_cantidades_invalidas_y_huecos_de_escala(): void
    {
        $this->servicio->forceFill(['activo' => false])->save();
        $this->assertRechaza(10, 'pausado');

        $this->servicio->forceFill(['activo' => true, 'cantidad_minima' => 12, 'respetar_minimo' => true])->save();
        $this->assertRechaza(5, 'mínimo');
        $this->assertRechaza(0, 'al menos 1');

        EscalaPrecio::query()->where('desde', 1)->delete();
        $this->servicio->forceFill(['respetar_minimo' => false])->save();
        $this->assertRechaza(10, 'ninguna escala');

        $this->assertSame(0, Pedido::query()->count(), 'ningún intento fallido deja un pedido a medias');
        $this->assertSame(1001, $this->taller->fresh()->siguiente_numero_pedido, 'ni gasta un número');
    }

    public function test_exige_renglones_y_una_forma_de_entrega_valida(): void
    {
        foreach ([['renglones' => []], ['forma' => 'dron']] as $caso) {
            try {
                app(RegistradorDePedidos::class)->registrar(
                    $this->actor, $this->cliente, $caso['renglones'] ?? [$this->renglon(10)], now()->addDays(7), $caso['forma'] ?? 'taller',
                );
                $this->fail('Se registró un pedido inválido.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_los_pedidos_de_un_taller_no_se_ven_desde_otro(): void
    {
        $this->registrar(10);

        $this->contexto()->usarPlataforma();
        $ajeno = $this->crearTaller();
        $this->contexto()->usarTaller($ajeno);

        $this->assertSame(0, Pedido::query()->count());
    }

    public function test_el_plan_limita_los_pedidos_registrados_del_mes_pero_no_los_borradores(): void
    {
        $this->limitarPedidosDelMes(2);

        $this->registrar(10);
        $this->registrar(10);
        $borrador = $this->registrar(10, borrador: true);

        try {
            $this->registrar(10);
            $this->fail('El tercer pedido del mes pasa el límite del plan.');
        } catch (ValidationException $excepcion) {
            $this->assertStringContainsString('hasta 2 pedidos por mes', $excepcion->errors()['plan'][0]);
        }

        // Confirmar el borrador es registrar un pedido más: también cuenta.
        try {
            app(RegistradorDePedidos::class)->confirmar($borrador, $this->actor);
            $this->fail('Confirmar el borrador pasa el límite del plan.');
        } catch (ValidationException $excepcion) {
            $this->assertArrayHasKey('estado', $excepcion->errors());
        }

        $this->assertSame(EstadoPedido::Borrador, $borrador->refresh()->estado);
        $this->assertSame(2, Pedido::query()->where('estado', '!=', EstadoPedido::Borrador)->count());

        $this->limitarPedidosDelMes(3);
        $this->assertSame(EstadoPedido::Recibido, app(RegistradorDePedidos::class)->confirmar($borrador, $this->actor)->estado);
    }

    public function test_el_cupo_del_mes_se_reinicia_con_el_mes(): void
    {
        $this->limitarPedidosDelMes(1);
        $this->registrar(10);

        $this->travel(32)->days();

        $this->assertSame(EstadoPedido::Recibido, $this->registrar(10)->estado);
    }

    public function test_un_precio_puesto_a_mano_deja_rastro_en_la_bitacora(): void
    {
        $this->registrar(10);
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'pedido.precio_ajustado')->count(), 'con el precio de catálogo no hay nada que anotar');

        $pedido = $this->registrar(10, especial: 1);

        $registro = RegistroAuditoria::query()->where('evento', 'pedido.precio_ajustado')->sole();
        $this->assertSame($this->actor->getKey(), $registro->usuario_id);
        $this->assertSame($this->taller->getKey(), $registro->taller_id);
        $this->assertSame($pedido->getKey(), $registro->sujeto_id);
        $this->assertSame(3800, $registro->datos['renglones'][0]['catalogo_centavos']);
        $this->assertSame(1, $registro->datos['renglones'][0]['aplicado_centavos']);
    }

    public function test_un_taller_no_acumula_borradores_sin_fin(): void
    {
        config(['crokis.topes.borradores_por_taller' => 2]);

        $this->registrar(10, borrador: true);
        $this->registrar(10, borrador: true);

        try {
            $this->registrar(10, borrador: true);
            $this->fail('El tercer borrador pasa el tope.');
        } catch (ValidationException $excepcion) {
            $this->assertStringContainsString('2 borradores', $excepcion->errors()['borradores'][0]);
        }

        // Los pedidos registrados no cuentan como borradores.
        $this->assertSame(EstadoPedido::Recibido, $this->registrar(10)->estado);
    }

    public function test_el_arte_de_un_taller_tiene_un_tope_total(): void
    {
        Storage::fake('local');
        config(['crokis.topes.arte_por_taller_mb' => 1]);
        $pedido = $this->registrar(10);
        $item = $pedido->items()->firstOrFail();
        $arte = app(ArteDelPedido::class);

        $arte->guardar($pedido, $item, [UploadedFile::fake()->create('uno.pdf', 600)], $this->actor);

        try {
            $arte->guardar($pedido, $item, [UploadedFile::fake()->create('dos.pdf', 600)], $this->actor);
            $this->fail('El segundo archivo pasa el tope de almacenamiento.');
        } catch (ValidationException $excepcion) {
            $this->assertStringContainsString('límite de almacenamiento', $excepcion->errors()['arte'][0]);
        }

        $this->assertSame(1, $item->archivos()->count());
    }

    private function limitarPedidosDelMes(?int $limite): void
    {
        $this->taller->suscripcionVigente()->with('plan')->firstOrFail()->plan
            ->forceFill(['limite_pedidos_mes' => $limite])->save();
    }

    private function registrar(int $cantidad, bool $borrador = false, ?int $especial = null): Pedido
    {
        return app(RegistradorDePedidos::class)->registrar(
            $this->actor, $this->cliente, [$this->renglon($cantidad, $especial)], now()->addDays(7), borrador: $borrador,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function renglon(int $cantidad, ?int $especial = null): array
    {
        return [
            'servicio' => $this->servicio, 'cantidad' => $cantidad, 'descripcion' => '120 camisas cuello redondo',
            'tecnica_detalle' => 'Serigrafía · 2 tintas', 'tallas' => ['M' => 60, 'L' => 60], 'precio_especial_centavos' => $especial,
        ];
    }

    private function assertRechaza(int $cantidad, string $fragmento): void
    {
        try {
            $this->registrar($cantidad);
            $this->fail("Se aceptó un renglón inválido ({$fragmento}).");
        } catch (ValidationException $excepcion) {
            $this->assertStringContainsString($fragmento, implode(' ', array_merge(...array_values($excepcion->errors()))));
        }
    }
}
