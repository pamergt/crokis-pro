<?php

namespace Tests\Feature\Clientes;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Finanzas\Pago;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use Tests\TestCase;

/**
 * Lo que comparten las pruebas de Clientes: un taller con su dueño, y
 * atajos para armar clientes, pedidos, cobros y personas con un rol.
 */
abstract class PruebaDeClientes extends TestCase
{
    protected Taller $taller;

    private int $numero = 1001;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taller = $this->crearTaller();
    }

    protected function miembro(ClaveRol $rol): Usuario
    {
        return $rol === ClaveRol::Dueno ? $this->duenoDe($this->taller) : $this->crearMiembro($this->taller, $rol);
    }

    /**
     * Deja al rol con solo esos permisos (el rol es global: la prueba lo restaura al terminar su transacción).
     *
     * @param  list<string>  $claves
     */
    protected function limitarRol(ClaveRol $rol, array $claves): void
    {
        Rol::porClave($rol)->sincronizarPermisos(Permiso::query()->whereIn('clave', $claves)->pluck('id')->all());
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function cliente(string $nombre, array $atributos = [], ?Taller $taller = null): Cliente
    {
        $desde = $atributos['created_at'] ?? null;
        unset($atributos['created_at']);

        $cliente = Cliente::query()->create([
            'taller_id' => ($taller ?? $this->taller)->id,
            'nombre' => $nombre,
            'telefono' => '5550 1001',
            ...$atributos,
        ]);

        if ($desde !== null) {
            $cliente->forceFill(['created_at' => $desde])->save();
        }

        return $cliente->refresh();
    }

    protected function pedido(
        Cliente $cliente,
        int $totalCentavos = 100_000,
        EstadoPedido $estado = EstadoPedido::Recibido,
        string $entrega = '2026-12-10',
        ?string $creado = null,
        ?Usuario $creadoPor = null,
        string $producto = 'Camisas',
        int $piezas = 10,
        ?Servicio $servicio = null,
    ): Pedido {
        $pedido = new Pedido([
            'taller_id' => $cliente->taller_id,
            'numero' => $this->numero++,
            'cliente_id' => $cliente->id,
            'fecha_entrega' => $entrega,
            'total_centavos' => $totalCentavos,
            'creado_por_id' => $creadoPor?->id,
        ]);
        $pedido->forceFill(['estado' => $estado, 'created_at' => $creado ?? now()])->save();

        PedidoItem::query()->create([
            'taller_id' => $cliente->taller_id,
            'pedido_id' => $pedido->id,
            'servicio_id' => $servicio?->id,
            'descripcion' => $producto,
            'cantidad' => $piezas,
            'precio_unitario_centavos' => intdiv($totalCentavos, max($piezas, 1)),
        ]);

        return $pedido->refresh();
    }

    protected function cobro(Pedido $pedido, int $montoCentavos, bool $anulado = false): Pago
    {
        $pago = new Pago([
            'taller_id' => $pedido->taller_id,
            'pedido_id' => $pedido->id,
            'tipo' => 'anticipo',
            'monto_centavos' => $montoCentavos,
            'fecha' => '2026-12-01',
            'forma' => 'transferencia',
            'concepto' => 'Anticipo',
        ]);

        if ($anulado) {
            $pago->forceFill(['anulado_at' => now(), 'motivo_anulacion' => 'Error']);
        }

        $pago->save();

        return $pago;
    }

    /**
     * Un servicio con una categoría, escalas de precio ({desde, hasta, centavos}) y, si se pide, tallas.
     *
     * @param  list<array{int, int|null, int}>  $escalas
     * @param  list<string>  $tallas
     */
    protected function servicio(string $nombre = 'Playera 1 color', array $escalas = [[1, null, 3500]], array $tallas = [], bool $activo = true, ?Categoria $categoria = null): Servicio
    {
        $categoria ??= Categoria::query()->firstOrCreate(['taller_id' => $this->taller->id, 'nombre' => 'Serigrafía']);

        $servicio = Servicio::query()->create([
            'taller_id' => $this->taller->id,
            'categoria_id' => $categoria->id,
            'nombre' => $nombre,
            'tallas' => $tallas,
            'activo' => $activo,
            'dias_produccion' => 5,
        ])->refresh();

        foreach ($escalas as $orden => [$desde, $hasta, $precio]) {
            EscalaPrecio::query()->create(['taller_id' => $this->taller->id, 'servicio_id' => $servicio->id, 'desde' => $desde, 'hasta' => $hasta, 'precio_centavos' => $precio, 'orden' => $orden]);
        }

        return $servicio;
    }
}
