<?php

namespace Tests\Feature\Finanzas;

use App\Enums\CategoriaDeGasto;
use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Enums\MedioDePago;
use App\Enums\TipoDeCobro;
use App\Models\Finanzas\Gasto;
use App\Models\Finanzas\Pago;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use Carbon\CarbonImmutable;

/**
 * Base de las pruebas de Finanzas: un taller con una persona de cada rol, y
 * formas cortas de crear pedidos y pagos (se crean con ámbito de plataforma:
 * cada prueba fija después el taller y la persona con `trabajarEn()`).
 *
 * El «hoy» de las pruebas es el 1.º de diciembre de 2026, a mediodía.
 */
trait PruebaDeFinanzas
{
    protected Taller $taller;

    protected Usuario $dueno;

    protected Usuario $gerente;

    protected Usuario $ventas;

    protected Usuario $operario;

    private int $numeroDePrueba = 1000;

    protected function prepararFinanzas(): void
    {
        $this->travelTo('2026-12-01 12:00:00');

        $this->taller = $this->crearTaller()->refresh();
        $this->dueno = $this->duenoDe($this->taller);
        $this->gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);
        $this->ventas = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $this->operario = $this->crearMiembro($this->taller, ClaveRol::Operario);
    }

    protected function cliente(?Taller $taller = null, string $nombre = 'Colegio Belén'): Cliente
    {
        return Cliente::query()->create([
            'taller_id' => ($taller ?? $this->taller)->getKey(),
            'nombre' => $nombre,
            'telefono' => '5548 2210',
            'forma_pago' => 'anticipo_50',
        ])->refresh();
    }

    /**
     * Un pedido con un renglón. Por defecto lo creó Ventas, vale Q 1,000.00 y se entrega dentro de cinco días.
     *
     * @param  array{taller?: Taller, cliente?: Cliente, estado?: EstadoPedido, total?: int, entrega?: string, producto?: string, cantidad?: int, creado_por?: Usuario|null}  $atributos
     */
    protected function pedido(array $atributos = []): Pedido
    {
        $taller = $atributos['taller'] ?? $this->taller;
        $cliente = $atributos['cliente'] ?? $this->cliente($taller, 'Cliente '.($this->numeroDePrueba + 1));
        $total = $atributos['total'] ?? 100_000;
        $cantidad = $atributos['cantidad'] ?? 10;
        $creador = array_key_exists('creado_por', $atributos) ? $atributos['creado_por'] : $this->ventas;

        $pedido = new Pedido([
            'taller_id' => $taller->getKey(),
            'numero' => ++$this->numeroDePrueba,
            'cliente_id' => $cliente->getKey(),
            'fecha_entrega' => $atributos['entrega'] ?? CarbonImmutable::now()->addDays(5)->toDateString(),
            'forma_pago' => 'anticipo_50',
            'total_centavos' => $total,
            'creado_por_id' => $creador?->getKey(),
        ]);
        $pedido->forceFill(['estado' => $atributos['estado'] ?? EstadoPedido::Recibido])->save();

        PedidoItem::query()->create([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'descripcion' => $atributos['producto'] ?? 'Camisas cuello redondo',
            'cantidad' => $cantidad,
            'precio_unitario_centavos' => intdiv($total, $cantidad),
        ]);

        return $pedido->refresh();
    }

    /**
     * Un pago ya registrado (sin pasar por el registrador).
     *
     * @param  array{tipo?: TipoDeCobro, forma?: MedioDePago, fecha?: string, referencia?: ?string, concepto?: string, anulado?: bool}  $atributos
     */
    protected function pago(Pedido $pedido, int $monto, array $atributos = []): Pago
    {
        $pago = new Pago([
            'taller_id' => $pedido->taller_id,
            'pedido_id' => $pedido->getKey(),
            'tipo' => $atributos['tipo'] ?? TipoDeCobro::Parcial,
            'monto_centavos' => $monto,
            'fecha' => $atributos['fecha'] ?? '2026-12-01',
            'forma' => $atributos['forma'] ?? MedioDePago::Transferencia,
            'referencia' => $atributos['referencia'] ?? null,
            'concepto' => $atributos['concepto'] ?? 'Abono parcial',
        ]);

        if ($atributos['anulado'] ?? false) {
            $pago->forceFill(['anulado_at' => now(), 'motivo_anulacion' => 'Se registró dos veces por error.']);
        }

        $pago->save();

        return $pago->refresh();
    }

    /**
     * Un gasto ya registrado (sin pasar por el registrador). Por defecto: Q 100.00 en insumos, de hoy.
     *
     * @param  array{taller?: Taller, categoria?: CategoriaDeGasto, concepto?: string, monto?: int, fecha?: string, proveedor?: ?string, nota?: ?string, anulado?: bool}  $atributos
     */
    protected function gasto(array $atributos = []): Gasto
    {
        $gasto = new Gasto([
            'taller_id' => ($atributos['taller'] ?? $this->taller)->getKey(),
            'concepto' => $atributos['concepto'] ?? 'Tinta plastisol',
            'categoria' => $atributos['categoria'] ?? CategoriaDeGasto::Insumos,
            'monto_centavos' => $atributos['monto'] ?? 10_000,
            'fecha' => $atributos['fecha'] ?? '2026-12-01',
            'proveedor' => $atributos['proveedor'] ?? null,
            'nota' => $atributos['nota'] ?? null,
        ]);

        if ($atributos['anulado'] ?? false) {
            $gasto->forceFill(['anulado_at' => now(), 'motivo_anulacion' => 'Se registró dos veces por error.']);
        }

        $gasto->save();

        return $gasto->refresh();
    }
}
