<?php

namespace Tests\Feature\Finanzas;

use App\Enums\CategoriaDeGasto;
use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Models\Finanzas\Gasto;
use App\Models\Finanzas\Pago;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Services\Finanzas\SaldoDePedidos;
use Database\Seeders\DemoFinanzasSeeder;
use RuntimeException;
use Tests\TestCase;

/**
 * Los cobros de ejemplo del prototipo sobre el taller «Mono Branding»:
 * completan lo de DemoOperacionSeeder sin duplicar nada.
 */
class DemoFinanzasSeederTest extends TestCase
{
    use PruebaDeFinanzas;

    private Taller $mono;

    private Usuario $luis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
        $this->mono = $this->crearTaller(['nombre' => 'Mono Branding'])->refresh();
        $this->luis = $this->crearMiembro($this->mono, ClaveRol::Gerente, usuario: Usuario::factory()->create(['correo' => 'luis@monobranding.gt'])->refresh());

        foreach (['Colegio Belén', 'Escuela San José', 'Taller Mecánico Sur', 'Gimnasio Titán'] as $nombre) {
            Cliente::query()->create(['taller_id' => $this->mono->getKey(), 'nombre' => $nombre, 'telefono' => '5550 1000', 'forma_pago' => 'anticipo_50']);
        }
    }

    /**
     * Un pedido con el número que le da el prototipo.
     */
    private function pedidoNumero(int $numero, int $total, EstadoPedido $estado = EstadoPedido::Recibido): Pedido
    {
        $pedido = new Pedido([
            'taller_id' => $this->mono->getKey(),
            'numero' => $numero,
            'cliente_id' => Cliente::query()->where('taller_id', $this->mono->getKey())->value('id'),
            'fecha_entrega' => '2026-12-04',
            'forma_pago' => 'anticipo_50',
            'total_centavos' => $total,
        ]);
        $pedido->forceFill(['estado' => $estado])->save();

        return $pedido;
    }

    /**
     * Los pagos como los siembra DemoOperacionSeeder: «Anticipo de PD-1008», sin quién los registró.
     */
    private function pagoDeLaOperacion(Pedido $pedido, string $tipo, int $monto, string $fecha): Pago
    {
        $pago = new Pago([
            'taller_id' => $this->mono->getKey(),
            'pedido_id' => $pedido->getKey(),
            'tipo' => $tipo,
            'monto_centavos' => $monto,
            'fecha' => $fecha,
            'forma' => 'transferencia',
            'concepto' => ['anticipo' => 'Anticipo', 'saldo' => 'Saldo', 'parcial' => 'Abono'][$tipo].' de PD-'.$pedido->numero,
        ]);
        $pago->save();

        return $pago->refresh();
    }

    /**
     * @return array<int, list<array{string, int, ?string, string}>> número del pedido → [concepto, monto, referencia, forma]
     */
    private function pagos(): array
    {
        $this->contexto()->usarPlataforma();
        $filas = [];

        foreach (Pago::query()->withoutGlobalScopes()->with(['pedido' => fn ($consulta) => $consulta->withoutGlobalScopes()])->orderBy('fecha')->orderBy('id')->get() as $pago) {
            $filas[$pago->pedido->numero][] = [$pago->concepto, $pago->monto_centavos, $pago->referencia, $pago->forma->value];
        }

        ksort($filas);

        return $filas;
    }

    public function test_les_pone_a_los_pagos_de_la_operacion_el_concepto_y_la_referencia_del_prototipo(): void
    {
        $camisas = $this->pedidoNumero(1008, 540_000);
        $this->pagoDeLaOperacion($camisas, 'anticipo', 270_000, '2026-12-01');
        $sudaderos = $this->pedidoNumero(1003, 3_300_000);
        $this->pagoDeLaOperacion($sudaderos, 'anticipo', 1_650_000, '2026-11-06');
        $this->pagoDeLaOperacion($sudaderos, 'saldo', 1_650_000, '2026-12-01');
        $contado = $this->pedidoNumero(1002, 1_800_000);
        $this->pagoDeLaOperacion($contado, 'saldo', 1_800_000, '2026-11-03');
        $parcial = $this->pedidoNumero(1013, 525_000);
        $this->pagoDeLaOperacion($parcial, 'parcial', 188_050, '2026-11-24');

        $this->seed(DemoFinanzasSeeder::class);

        $pagos = $this->pagos();
        $this->assertSame(['Anticipo 50%', 270_000, '88412', 'transferencia'], $pagos[1008][0]);
        $this->assertSame(['Anticipo 50%', 1_650_000, '68012', 'transferencia'], $pagos[1003][0]);
        $this->assertSame('Saldo contra entrega', $pagos[1003][1][0]);
        $this->assertNotSame('68012', $pagos[1003][1][2], 'La referencia del anticipo no se repite en el saldo.');
        $this->assertNotNull($pagos[1003][1][2]);
        $this->assertSame('Pago completo', $pagos[1002][0][0]);
        $this->assertSame('Abono parcial', $pagos[1013][0][0]);
    }

    public function test_agrega_los_abonos_del_prototipo_a_escala_del_total_real_de_cada_pedido(): void
    {
        $this->pedidoNumero(1041, 390_000);
        $this->pedidoNumero(1039, 1_860_000);
        $this->pedidoNumero(1036, 760_000);
        $this->pedidoNumero(1035, 1_800_000);

        $this->seed(DemoFinanzasSeeder::class);

        $pagos = $this->pagos();
        $this->assertSame([['Pago completo', 390_000, '90277', 'transferencia']], $pagos[1041]);
        $this->assertSame([['Anticipo 70%', 1_302_000, '71203', 'transferencia']], $pagos[1039]);
        $this->assertSame([['Anticipo 50%', 380_000, null, 'efectivo']], $pagos[1036]);
        $this->assertArrayNotHasKey(1035, $pagos, 'PD-1035 queda sin abonos.');
    }

    public function test_un_pedido_que_ya_tiene_pagos_no_recibe_otros(): void
    {
        $titan = $this->pedidoNumero(1030, 1_760_000);
        $this->pago($titan, 100_000, ['concepto' => 'Abono parcial'])->forceFill(['registrado_por_id' => $this->luis->getKey()])->save();

        $this->seed(DemoFinanzasSeeder::class);

        $this->assertSame([['Abono parcial', 100_000, null, 'transferencia']], $this->pagos()[1030]);
    }

    public function test_no_toca_los_pagos_que_registro_una_persona(): void
    {
        $camisas = $this->pedidoNumero(1008, 540_000);
        $pago = $this->pagoDeLaOperacion($camisas, 'anticipo', 270_000, '2026-12-01');
        $pago->forceFill(['registrado_por_id' => $this->luis->getKey()])->save();

        $this->seed(DemoFinanzasSeeder::class);

        $this->assertSame([['Anticipo de PD-1008', 270_000, null, 'transferencia']], $this->pagos()[1008]);
    }

    public function test_crea_los_pedidos_del_prototipo_que_faltan_con_sus_abonos(): void
    {
        $this->pedidoNumero(1001, 840_000);

        $this->seed(DemoFinanzasSeeder::class);

        $this->contexto()->usarPlataforma();
        $pedidos = Pedido::query()->withoutGlobalScopes()->with(['items' => fn ($consulta) => $consulta->withoutGlobalScopes()])->where('taller_id', $this->mono->getKey())->orderBy('numero')->get()->keyBy('numero');

        $nuevos = $pedidos->reject(static fn (Pedido $pedido): bool => $pedido->numero === 1001);
        $this->assertSame([1028, 1038, 1044], $nuevos->keys()->all());
        $this->assertSame([810_000, 300_000, 3_100_000], $nuevos->pluck('total_centavos')->values()->all());
        $this->assertSame([EstadoPedido::EntregadoEnTaller, EstadoPedido::EntregadoEnTaller, EstadoPedido::Listo], $nuevos->pluck('estado')->values()->all());
        $this->assertSame([$this->luis->getKey()], $nuevos->pluck('creado_por_id')->unique()->values()->all());
        $this->assertSame('2026-11-17', $pedidos[1028]->fecha_entrega->toDateString());
        $this->assertSame(90, $pedidos[1028]->items->sole()->cantidad);

        $pagos = $this->pagos();
        $this->assertSame([['Anticipo 50%', 405_000, '0088', 'cheque']], $pagos[1028]);
        $this->assertSame([['Pago completo', 300_000, null, 'efectivo']], $pagos[1038]);
        $this->assertSame([['Anticipo 50%', 1_550_000, '0091', 'cheque']], $pagos[1044]);

        $this->assertSame(1045, $this->mono->fresh()->siguiente_numero_pedido);
    }

    public function test_deja_pedidos_pagados_con_anticipo_y_atrasados_para_la_pantalla(): void
    {
        $this->pedidoNumero(1001, 840_000);

        $this->seed(DemoFinanzasSeeder::class);

        $this->contexto()->usarPlataforma();
        $saldos = $this->app->make(SaldoDePedidos::class);
        $estados = [];

        foreach (Pedido::query()->withoutGlobalScopes()->whereIn('numero', [1028, 1038, 1044])->get() as $pedido) {
            $saldo = $saldos->deUnPedido($pedido);
            $estados[$pedido->numero] = [$saldo->estado()->value, $saldo->estaAtrasado($pedido->fecha_entrega, now()->startOfDay())];
        }

        $this->assertSame([1028 => ['anticipo', true], 1038 => ['pagado', false], 1044 => ['anticipo', false]], $estados);
    }

    public function test_es_idempotente(): void
    {
        $this->pagoDeLaOperacion($this->pedidoNumero(1008, 540_000), 'anticipo', 270_000, '2026-12-01');
        $this->pedidoNumero(1041, 390_000);

        $this->seed(DemoFinanzasSeeder::class);
        $primero = [$this->pagos(), Pedido::query()->withoutGlobalScopes()->count()];
        $this->seed(DemoFinanzasSeeder::class);

        $this->assertSame($primero, [$this->pagos(), Pedido::query()->withoutGlobalScopes()->count()]);
    }

    public function test_registra_gastos_de_los_ultimos_tres_meses_y_uno_de_ellos_anulado(): void
    {
        $this->pedidoNumero(1041, 390_000);

        $this->seed(DemoFinanzasSeeder::class);

        $this->contexto()->usarPlataforma();
        $gastos = Gasto::query()->get();

        $this->assertGreaterThanOrEqual(12, $gastos->count());
        $this->assertLessThanOrEqual(15, $gastos->count());
        $this->assertSame([$this->mono->getKey()], $gastos->pluck('taller_id')->unique()->values()->all());
        $this->assertSame(1, $gastos->filter->estaAnulado()->count());
        $this->assertTrue($gastos->every(fn (Gasto $gasto): bool => $gasto->fecha->toDateString() <= '2026-12-01' && $gasto->fecha->toDateString() >= '2026-09-01' && $gasto->monto_centavos > 0));
        $this->assertEqualsCanonicalizing(array_column(CategoriaDeGasto::cases(), 'value'), $gastos->pluck('categoria')->map->value->unique()->values()->all());
    }

    public function test_los_gastos_no_se_repiten_al_sembrar_otra_vez_ni_pisan_los_que_ya_hay(): void
    {
        $this->pedidoNumero(1041, 390_000);
        $propio = $this->gasto(['taller' => $this->mono, 'concepto' => 'Renta del local de diciembre', 'monto' => 1_000_000, 'fecha' => '2026-11-30']);

        $this->seed(DemoFinanzasSeeder::class);
        $this->contexto()->usarPlataforma();
        $primera = Gasto::query()->count();
        $this->seed(DemoFinanzasSeeder::class);

        $this->contexto()->usarPlataforma();
        $this->assertSame($primera, Gasto::query()->count());
        $this->assertSame(1_000_000, $propio->refresh()->monto_centavos);
    }

    public function test_sin_el_taller_de_demostracion_no_hace_nada(): void
    {
        $this->mono->forceFill(['nombre' => 'Otro Taller'])->save();

        $this->seed(DemoFinanzasSeeder::class);

        $this->assertSame([], $this->pagos());
    }

    public function test_no_corre_en_produccion(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->expectException(RuntimeException::class);
        (new DemoFinanzasSeeder)->run();
    }
}
