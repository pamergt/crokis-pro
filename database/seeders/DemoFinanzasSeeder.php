<?php

namespace Database\Seeders;

use App\Enums\CategoriaDeGasto;
use App\Enums\EstadoPedido;
use App\Models\Finanzas\Gasto;
use App\Models\Finanzas\Pago;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Models\Ventas\PedidoItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Cobros de ejemplo del taller «Mono Branding», con los del prototipo de
 * Finanzas: anticipos del 50 % y del 70 %, pagos completos, saldos contra
 * entrega, pedidos sin abonos y pedidos con el saldo atrasado.
 *
 * Completa lo que ya sembró `DemoOperacionSeeder` sin duplicar nada:
 *   - A los pagos de esa semilla les pone el concepto que da el sistema
 *     («Anticipo 50%», «Saldo contra entrega»…) y una referencia.
 *   - A cada pedido del prototipo que ya existe con ese número le agrega sus
 *     abonos, a escala de su total real; si todavía no tiene ninguno.
 *   - Crea los pedidos del prototipo que faltan (PD-1028, PD-1038 y PD-1044).
 *   - Registra los gastos de los últimos tres meses (renta, nómina, insumos,
 *     servicios…), uno de ellos anulado, para la vista «Gastos». Un gasto que
 *     ya existe con el mismo concepto y la misma fecha no se repite.
 *
 * Es idempotente y la consola corre con ámbito de plataforma, por eso cada
 * fila lleva su `taller_id`. Nunca corre en producción.
 */
class DemoFinanzasSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    /** Conceptos que sembró DemoOperacionSeeder: «Anticipo de PD-1008», «Saldo de PD-1007»… */
    private const CONCEPTO_DE_LA_SEMILLA = '/^(Anticipo|Saldo|Abono) de PD-\d+$/';

    /**
     * Pedidos del prototipo que no existen en las otras semillas: número →
     * cliente, producto, cantidad, precio unitario en centavos, estado y días
     * desde la entrega (hacia atrás).
     *
     * @var array<int, array{cliente: string, producto: string, cantidad: int, precio: int, estado: EstadoPedido, entrega: int}>
     */
    private const PEDIDOS_QUE_FALTAN = [
        1028 => ['cliente' => 'Escuela San José', 'producto' => 'Uniformes de educación física', 'cantidad' => 90, 'precio' => 9_000, 'estado' => EstadoPedido::EntregadoEnTaller, 'entrega' => 14],
        1038 => ['cliente' => 'Taller Mecánico Sur', 'producto' => 'Overoles con nombre', 'cantidad' => 25, 'precio' => 12_000, 'estado' => EstadoPedido::EntregadoEnTaller, 'entrega' => 6],
        1044 => ['cliente' => 'Colegio Belén', 'producto' => 'Sudaderos con capucha', 'cantidad' => 200, 'precio' => 15_500, 'estado' => EstadoPedido::Listo, 'entrega' => 1],
    ];

    /**
     * Los abonos del prototipo, por número de pedido. Cada uno: tipo, concepto,
     * qué parte del total es (1 = todo), forma, referencia y cuántos días atrás
     * se cobró. El monto sale del total real del pedido.
     *
     * @var array<int, list<array{tipo: string, concepto: string, parte: float, forma: string, referencia: ?string, dias: int}>>
     */
    private const ABONOS = [
        // Cervecería Zona 4: «Entró la transferencia de Cervecería Zona 4 por Q 3,900» (ayer).
        1041 => [['tipo' => 'saldo', 'concepto' => 'Pago completo', 'parte' => 1, 'forma' => 'transferencia', 'referencia' => '90277', 'dias' => 1]],
        1039 => [['tipo' => 'anticipo', 'concepto' => 'Anticipo 70%', 'parte' => 0.7, 'forma' => 'transferencia', 'referencia' => '71203', 'dias' => 12]],
        1036 => [['tipo' => 'anticipo', 'concepto' => 'Anticipo 50%', 'parte' => 0.5, 'forma' => 'efectivo', 'referencia' => null, 'dias' => 8]],
        1030 => [['tipo' => 'saldo', 'concepto' => 'Pago completo', 'parte' => 1, 'forma' => 'transferencia', 'referencia' => '86550', 'dias' => 12]],
        1028 => [['tipo' => 'anticipo', 'concepto' => 'Anticipo 50%', 'parte' => 0.5, 'forma' => 'cheque', 'referencia' => '0088', 'dias' => 22]],
        1038 => [['tipo' => 'saldo', 'concepto' => 'Pago completo', 'parte' => 1, 'forma' => 'efectivo', 'referencia' => null, 'dias' => 6]],
        1044 => [['tipo' => 'anticipo', 'concepto' => 'Anticipo 50%', 'parte' => 0.5, 'forma' => 'cheque', 'referencia' => '0091', 'dias' => 5]],
    ];

    /**
     * Referencias del anticipo de pagos que sembró DemoOperacionSeeder y que el
     * prototipo nombra: PD-1008 son las camisas de Colegio Belén (PD-1042 del
     * prototipo) y PD-1003 el pedido de Colegio Belén con anticipo y saldo (PD-1012 del prototipo).
     *
     * @var array<int, string>
     */
    private const REFERENCIAS_DEL_PROTOTIPO = [1008 => '88412', 1003 => '68012'];

    /**
     * Gastos de ejemplo de los últimos tres meses: categoría, concepto,
     * proveedor, monto en centavos, días hacia atrás desde hoy, nota y, si se
     * anuló, el motivo. Los montos están a la escala de los cobros de la demo.
     *
     * @var list<array{categoria: CategoriaDeGasto, concepto: string, proveedor: ?string, monto: int, dias: int, nota: ?string, anulado: ?string}>
     */
    private const GASTOS = [
        ['categoria' => CategoriaDeGasto::Renta, 'concepto' => 'Renta del local de diciembre', 'proveedor' => 'Inversiones Roca', 'monto' => 950_000, 'dias' => 1, 'nota' => 'Contrato anual: se paga el día 1', 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Insumos, 'concepto' => 'Tinta plastisol y emulsión', 'proveedor' => 'Distribuidora Gráfica Guatemalteca', 'monto' => 642_000, 'dias' => 1, 'nota' => null, 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Nomina, 'concepto' => 'Planilla de noviembre', 'proveedor' => null, 'monto' => 3_800_000, 'dias' => 4, 'nota' => 'Cinco colaboradores', 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Transporte, 'concepto' => 'Flete de prendas en blanco', 'proveedor' => 'Transportes Gutiérrez', 'monto' => 145_000, 'dias' => 7, 'nota' => null, 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Insumos, 'concepto' => 'Pantallas de serigrafía', 'proveedor' => 'Distribuidora Gráfica Guatemalteca', 'monto' => 230_000, 'dias' => 9, 'nota' => null, 'anulado' => 'Se registró dos veces por error'],
        ['categoria' => CategoriaDeGasto::Mantenimiento, 'concepto' => 'Mantenimiento de la bordadora de seis cabezas', 'proveedor' => 'Servicio Técnico Textil', 'monto' => 320_000, 'dias' => 11, 'nota' => 'Cambio de agujas y limpieza de cabezales', 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Servicios, 'concepto' => 'Luz del taller', 'proveedor' => 'Energuate', 'monto' => 385_000, 'dias' => 16, 'nota' => 'Recibo de noviembre', 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Insumos, 'concepto' => 'Camisetas blancas, 200 unidades', 'proveedor' => 'Textiles del Pacífico', 'monto' => 2_250_000, 'dias' => 20, 'nota' => null, 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Renta, 'concepto' => 'Renta del local de noviembre', 'proveedor' => 'Inversiones Roca', 'monto' => 950_000, 'dias' => 31, 'nota' => null, 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Nomina, 'concepto' => 'Planilla de octubre', 'proveedor' => null, 'monto' => 3_650_000, 'dias' => 35, 'nota' => 'Cinco colaboradores', 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Servicios, 'concepto' => 'Internet y teléfono', 'proveedor' => 'Claro Empresas', 'monto' => 65_000, 'dias' => 41, 'nota' => null, 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Insumos, 'concepto' => 'Hilos de bordado y estabilizador', 'proveedor' => 'Hilos y Más', 'monto' => 498_000, 'dias' => 49, 'nota' => null, 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Transporte, 'concepto' => 'Gasolina y mensajería de entregas', 'proveedor' => null, 'monto' => 112_000, 'dias' => 55, 'nota' => 'Entregas de la primera quincena', 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Renta, 'concepto' => 'Renta del local de octubre', 'proveedor' => 'Inversiones Roca', 'monto' => 950_000, 'dias' => 61, 'nota' => null, 'anulado' => null],
        ['categoria' => CategoriaDeGasto::Otros, 'concepto' => 'Artículos de limpieza y papelería', 'proveedor' => 'Despensa Familiar', 'monto' => 89_000, 'dias' => 70, 'nota' => null, 'anulado' => null],
    ];

    private Taller $taller;

    private CarbonImmutable $hoy;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoFinanzasSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();

        if ($taller === null || ! Pedido::query()->where('taller_id', $taller->getKey())->exists()) {
            return;
        }

        $this->taller = $taller;
        $this->hoy = CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'))->startOfDay();

        DB::transaction(function (): void {
            $this->completarLosPagosDeLaOperacion();
            $this->crearLosPedidosQueFaltan();
            $this->registrarLosAbonosDelPrototipo();
            $this->registrarLosGastos();
            $this->ajustarElCorrelativo();
        });
    }

    /**
     * Los pagos de DemoOperacionSeeder llevan «Anticipo de PD-1008»: pasan a
     * leerse como los que registra la pantalla, según su lugar entre los
     * pagos del pedido, y los de transferencia reciben su referencia.
     */
    private function completarLosPagosDeLaOperacion(): void
    {
        $pagos = Pago::query()
            ->where('taller_id', $this->taller->getKey())
            ->with('pedido')
            ->orderBy('pedido_id')->orderBy('fecha')->orderBy('id')
            ->get();

        $anteriores = [];

        foreach ($pagos as $pago) {
            $yaHabia = $anteriores[$pago->pedido_id] ?? 0;
            $anteriores[$pago->pedido_id] = $yaHabia + 1;

            // Los que registró una persona (o esta misma semilla) no se tocan.
            if ($pago->registrado_por_id !== null) {
                continue;
            }

            if (preg_match(self::CONCEPTO_DE_LA_SEMILLA, $pago->concepto) === 1) {
                $pago->concepto = match ($pago->tipo->value) {
                    'anticipo' => 'Anticipo 50%',
                    'saldo' => $yaHabia > 0 ? 'Saldo contra entrega' : 'Pago completo',
                    default => 'Abono parcial',
                };
            }

            $delPrototipo = self::REFERENCIAS_DEL_PROTOTIPO[$pago->pedido->numero] ?? null;

            if ($delPrototipo !== null && $pago->tipo->value === 'anticipo') {
                $pago->referencia = $delPrototipo;
            } elseif ($pago->forma->value === 'transferencia' && ($pago->referencia === null || $pago->referencia === $delPrototipo)) {
                // La referencia del prototipo es la del anticipo: un saldo no la repite.
                $pago->referencia = (string) (60_000 + ($pago->id * 7919) % 39_000);
            }

            $pago->save();
        }
    }

    private function crearLosPedidosQueFaltan(): void
    {
        // Los crea Luis (Gerente) y no Marta, que ya es la autora de todos los demás: así «Ventas» ve menos que el Dueño.
        $autor = Usuario::query()->where('correo', 'luis@monobranding.gt')->value('id');

        foreach (self::PEDIDOS_QUE_FALTAN as $numero => $datos) {
            $cliente = Cliente::query()->where('taller_id', $this->taller->getKey())->where('nombre', $datos['cliente'])->first();

            if ($cliente === null || Pedido::query()->withTrashed()->where('taller_id', $this->taller->getKey())->where('numero', $numero)->exists()) {
                continue;
            }

            $entrega = $this->hoy->subDays($datos['entrega']);
            $entregado = $datos['estado'] === EstadoPedido::EntregadoEnTaller;

            $pedido = new Pedido([
                'taller_id' => $this->taller->getKey(),
                'numero' => $numero,
                'cliente_id' => $cliente->getKey(),
                'fecha_entrega' => $entrega->toDateString(),
                'forma_pago' => 'anticipo_50',
                'total_centavos' => $datos['cantidad'] * $datos['precio'],
                'creado_por_id' => $autor,
            ]);
            $pedido->forceFill([
                'estado' => $datos['estado'],
                'entregado_at' => $entregado ? $entrega->setTime(15, 0) : null,
                'created_at' => $entrega->subDays(12)->setTime(10, 15),
            ])->save();

            PedidoItem::query()->create([
                'taller_id' => $this->taller->getKey(),
                'pedido_id' => $pedido->getKey(),
                'descripcion' => $datos['producto'],
                'cantidad' => $datos['cantidad'],
                'precio_unitario_centavos' => $datos['precio'],
            ]);

            PedidoHistorial::query()->create([
                'taller_id' => $this->taller->getKey(),
                'pedido_id' => $pedido->getKey(),
                'evento' => 'pedido.recibido',
                'etiqueta' => 'Pedido recibido',
                'estado_nuevo' => EstadoPedido::Recibido->value,
                'usuario_id' => $autor,
                'ocurrido_at' => $pedido->created_at,
            ]);
        }
    }

    /**
     * Un pedido que ya tiene pagos (de esta semilla o de otra) se deja como está.
     */
    private function registrarLosAbonosDelPrototipo(): void
    {
        $registra = Usuario::query()->where('correo', 'paolo@monobranding.gt')->value('id');

        foreach (self::ABONOS as $numero => $abonos) {
            $pedido = Pedido::query()
                ->where('taller_id', $this->taller->getKey())
                ->where('numero', $numero)
                ->whereNotIn('estado', EstadoPedido::descartados())
                ->first();

            if ($pedido === null || Pago::query()->where('pedido_id', $pedido->getKey())->exists()) {
                continue;
            }

            foreach ($abonos as $abono) {
                Pago::query()->create([
                    'taller_id' => $this->taller->getKey(),
                    'pedido_id' => $pedido->getKey(),
                    'tipo' => $abono['tipo'],
                    'monto_centavos' => (int) round($pedido->total_centavos * $abono['parte']),
                    'fecha' => $this->hoy->subDays($abono['dias'])->toDateString(),
                    'forma' => $abono['forma'],
                    'referencia' => $abono['referencia'],
                    'concepto' => $abono['concepto'],
                    'registrado_por_id' => $registra,
                ]);
            }
        }
    }

    /**
     * Los gastos de ejemplo, a nombre del dueño. Uno que ya existe (mismo
     * concepto y misma fecha, aunque esté anulado) se deja como está.
     */
    private function registrarLosGastos(): void
    {
        $registra = Usuario::query()->where('correo', 'paolo@monobranding.gt')->value('id');

        foreach (self::GASTOS as $datos) {
            $fecha = $this->hoy->subDays($datos['dias']);

            $existe = Gasto::query()->withTrashed()
                ->where('taller_id', $this->taller->getKey())
                ->where('concepto', $datos['concepto'])
                ->whereDate('fecha', $fecha->toDateString())
                ->exists();

            if ($existe) {
                continue;
            }

            $gasto = new Gasto([
                'taller_id' => $this->taller->getKey(),
                'concepto' => $datos['concepto'],
                'categoria' => $datos['categoria'],
                'monto_centavos' => $datos['monto'],
                'fecha' => $fecha->toDateString(),
                'proveedor' => $datos['proveedor'],
                'nota' => $datos['nota'],
                'registrado_por_id' => $registra,
            ]);

            if ($datos['anulado'] !== null) {
                $gasto->forceFill(['anulado_at' => $fecha->addDay()->setTime(9, 30), 'motivo_anulacion' => $datos['anulado']]);
            }

            $gasto->save();
        }
    }

    /**
     * El próximo pedido que registre la pantalla no debe repetir un número.
     */
    private function ajustarElCorrelativo(): void
    {
        $siguiente = Pedido::query()->withTrashed()->where('taller_id', $this->taller->getKey())->max('numero') + 1;

        if ($siguiente > $this->taller->siguiente_numero_pedido) {
            $this->taller->forceFill(['siguiente_numero_pedido' => $siguiente])->save();
        }
    }
}
