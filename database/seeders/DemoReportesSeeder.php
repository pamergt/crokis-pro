<?php

namespace Database\Seeders;

use App\Enums\EstadoPedido;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Models\Ventas\PedidoItem;
use App\Services\Catalogo\PrecioDeServicio;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Historial de pedidos entregados de «Mono Branding» de los últimos cuatro
 * meses, para que Reportes tenga forma: más movimiento entre semana, un
 * crecimiento parejo, clientes que llevan meses comprando y otros que
 * debutan hace poco, de todas las técnicas, con algunas entregas tarde y las
 * horas de máquina que cada una consumió.
 *
 * Reutiliza los clientes, servicios y máquinas que dejaron DemoOperacionSeeder
 * y DemoCatalogoSeeder, y no toca sus pedidos: los números siguen después del
 * último. Los cobros solo se registran hasta el mes anterior al actual, para
 * no mover los ingresos que muestra Inicio; lo entregado después queda por cobrar.
 *
 * Es idempotente: si el taller ya tiene entregas de hace más de tres meses
 * no hace nada. Siempre genera lo mismo (el azar sale de una semilla fija).
 * La consola corre con ámbito de plataforma, por eso cada fila lleva su `taller_id`.
 */
class DemoReportesSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    /** Cuántos días hacia atrás llega el historial. */
    private const DIAS = 128;

    private const SEMILLA = 20261201;

    /**
     * Cliente → [peso al elegirlo, hace cuántos días recibió su primer pedido
     * entregado]. Los clientes se suman de a poco, así cada rango tiene
     * clientes nuevos y clientes que repiten.
     *
     * @var array<string, array{int, int}>
     */
    private const CLIENTES = [
        'Colegio Belén' => [10, 128],
        'Cervecería Zona 4' => [8, 126],
        'Maratón Xela' => [5, 120],
        'Taller Mecánico Sur' => [6, 112],
        'Cafetería La Ceiba' => [4, 100],
        'Municipalidad de Mixco' => [7, 96],
        'Gimnasio Titán' => [6, 84],
        'Escuela San José' => [8, 75],
        'Rotulación Pérez' => [5, 58],
        'Ferretería El Roble' => [6, 47],
        'Xela Runners' => [4, 24],
        'Farmacia Galeno' => [3, 26],
        'Ruta Maya Café' => [4, 19],
        'Hotel Antigua Real' => [3, 11],
        'Bar La Bodeguita' => [3, 6],
    ];

    /**
     * Servicio → peso al elegirlo.
     *
     * @var array<string, int>
     */
    private const SERVICIOS = [
        'Playera serigrafía 1 color' => 20,
        'Playera serigrafía 2 colores' => 12,
        'Playera serigrafía 4 colores' => 3,
        'Sudadero serigrafiado' => 7,
        'Bolsa de manta serigrafiada' => 7,
        'Gorra bordada' => 12,
        'Polo bordado en pecho' => 8,
        'Delantal bordado' => 4,
        'Toalla bordada' => 4,
        'Mantel bordado' => 2,
        'Playera full color DTF' => 12,
        'Overol con vinil textil' => 4,
        'Chaleco con vinil reflectivo' => 3,
        'Taza sublimada 11 oz' => 3,
    ];

    /**
     * Cantidad de piezas por pedido, según el tipo de producto: [mínimo, máximo].
     *
     * @var array<string, array{int, int}>
     */
    private const PIEZAS = [
        'playera' => [60, 360],
        'polo' => [20, 150],
        'sudadero' => [30, 200],
        'overol' => [10, 60],
        'gorra' => [24, 200],
        'delantal' => [12, 100],
        'bolsa_manta' => [100, 800],
        'toalla' => [24, 200],
        'taza' => [24, 240],
        'otro' => [10, 120],
    ];

    /**
     * Técnica → máquinas donde se hace y qué parte del trabajo toma cada una (en %).
     *
     * @var array<string, array<string, int>>
     */
    private const MAQUINAS = [
        'serigrafia' => ['Pulpo automático 8 colores' => 70, 'Pulpo manual 6 colores' => 30],
        'bordado' => ['Bordadora 12 cabezas' => 100],
        'dtf' => ['Plotter DTF 60 cm' => 60, 'Prensa de calor 40 × 60' => 40],
        'vinil' => ['Plotter de corte 72 cm' => 100],
        'sublimacion' => ['Impresora de sublimación 61 cm' => 100],
    ];

    /**
     * Horas de máquina por cada hora de producción teórica (piezas ÷ piezas por
     * hora): con el montaje, los cambios de tinta y las pruebas, un trabajo ocupa
     * la máquina mucho más que el tiempo puro de impresión. Ajustados para que
     * unas máquinas queden casi llenas y otras desaprovechadas.
     *
     * @var array<string, float>
     */
    private const FACTOR_DE_HORAS = [
        'Pulpo automático 8 colores' => 9.0,
        'Pulpo manual 6 colores' => 6.0,
        'Bordadora 12 cabezas' => 5.6,
        'Plotter DTF 60 cm' => 6.5,
        'Prensa de calor 40 × 60' => 2.5,
        'Plotter de corte 72 cm' => 4.0,
        'Impresora de sublimación 61 cm' => 2.0,
    ];

    private Taller $taller;

    private CarbonImmutable $ahora;

    private Randomizer $azar;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoReportesSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();

        if ($taller === null || ! Pedido::query()->where('taller_id', $taller->getKey())->exists()) {
            return;
        }

        $this->taller = $taller;
        $this->ahora = CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'));
        $this->azar = new Randomizer(new Mt19937(self::SEMILLA));

        $yaSembrado = Pedido::query()
            ->where('taller_id', $taller->getKey())
            ->where('estado', EstadoPedido::EntregadoEnTaller)
            ->where('entregado_at', '<', $this->ahora->subDays(self::DIAS - 40))
            ->exists();

        if ($yaSembrado) {
            return;
        }

        $clientes = Cliente::query()->where('taller_id', $taller->getKey())->whereIn('nombre', array_keys(self::CLIENTES))->get()->keyBy('nombre');
        $servicios = Servicio::query()
            ->where('taller_id', $taller->getKey())
            ->whereIn('nombre', array_keys(self::SERVICIOS))
            ->with(['escalas', 'categoria.tecnica'])
            ->get()
            ->keyBy('nombre');
        $maquinas = Maquina::query()->where('taller_id', $taller->getKey())->get()->keyBy('nombre');

        if ($clientes->isEmpty() || $servicios->isEmpty()) {
            return;
        }

        $vendedora = Usuario::query()->where('correo', 'marta@monobranding.gt')->value('id');
        $gerente = Usuario::query()->where('correo', 'luis@monobranding.gt')->value('id');
        $dueno = Usuario::query()->where('correo', 'paolo@monobranding.gt')->value('id');

        DB::transaction(function () use ($clientes, $servicios, $maquinas, $vendedora, $gerente, $dueno): void {
            $numero = max(
                (int) Taller::query()->whereKey($this->taller->getKey())->lockForUpdate()->value('siguiente_numero_pedido'),
                (int) DB::table('ventas.pedidos')->where('taller_id', $this->taller->getKey())->max('numero') + 1,
            );

            $programaciones = [];
            $cobros = [];
            $primerMesConCobros = $this->ahora->startOfMonth()->subMonthNoOverflow();

            foreach ($this->entregas($clientes->all()) as [$cliente, $entregado]) {
                $pedido = $this->pedido($numero++, $cliente, $entregado, $servicios->all(), $vendedora);

                $this->historial($pedido, $vendedora, $dueno, $gerente);

                foreach ($pedido->items as $renglon) {
                    $servicio = $servicios->firstWhere('id', $renglon->servicio_id);
                    $programaciones = [...$programaciones, ...$this->trabajos($pedido, $renglon, $servicio, $maquinas->all(), $gerente)];
                }

                $cobros = [...$cobros, ...$this->cobros($pedido, $primerMesConCobros, $vendedora)];
            }

            DB::table('produccion.programaciones')->insert($programaciones);
            DB::table('finanzas.pagos')->insert($cobros);

            $this->taller->newQuery()->whereKey($this->taller->getKey())->update(['siguiente_numero_pedido' => $numero]);
        });
    }

    /**
     * Quién recibió una entrega y cuándo, de la más antigua a la más reciente:
     * más movimiento entre semana, nada los domingos y un poco más cada mes.
     * Hoy solo cuenta lo que ya pasó.
     *
     * @param  array<string, Cliente>  $clientes
     * @return list<array{Cliente, CarbonImmutable}>
     */
    private function entregas(array $clientes): array
    {
        $entregas = [];

        for ($atras = self::DIAS; $atras >= 0; $atras--) {
            $dia = $this->ahora->startOfDay()->subDays($atras);
            $esperadas = match (true) {
                $dia->isSunday() => 0.0,
                $dia->isSaturday() => 0.7,
                default => 1.7,
            } * (0.8 + 0.5 * (self::DIAS - $atras) / self::DIAS);

            $cantidad = (int) floor($esperadas) + ($this->azar->getInt(1, 100) <= ($esperadas - floor($esperadas)) * 100 ? 1 : 0);

            // El primer pedido de cada cliente cae el día de su debut.
            $debutan = array_keys(array_filter(self::CLIENTES, static fn (array $datos): bool => $datos[1] === $atras));
            $cantidad = max($cantidad, count($debutan));

            // Hoy solo lo que ya se entregó: a partir de las 9 de la mañana, una o dos entregas.
            if ($atras === 0) {
                $cantidad = $this->ahora->hour >= 10 ? $this->azar->getInt(1, 2) : 0;
            }

            for ($i = 0; $i < $cantidad; $i++) {
                $nombre = $debutan[$i] ?? $this->elegirCliente($atras);

                if (! isset($clientes[$nombre])) {
                    continue;
                }

                $hora = $atras === 0 ? $this->azar->getInt(8, max(8, $this->ahora->hour - 1)) : $this->azar->getInt(8, 17);
                $entregas[] = [$clientes[$nombre], $dia->setTime($hora, $this->azar->getInt(0, 59))];
            }
        }

        usort($entregas, static fn (array $a, array $b): int => $a[1] <=> $b[1]);

        return $entregas;
    }

    /**
     * Un cliente de los que ya compraban hace `$atras` días, con más peso los grandes.
     */
    private function elegirCliente(int $atras): string
    {
        $pesos = [];

        foreach (self::CLIENTES as $nombre => [$peso, $debut]) {
            if ($debut >= $atras) {
                $pesos[$nombre] = $peso;
            }
        }

        return $this->elegir($pesos);
    }

    /**
     * @param  array<string, int>  $pesos
     */
    private function elegir(array $pesos): string
    {
        $punto = $this->azar->getInt(1, array_sum($pesos));

        foreach ($pesos as $clave => $peso) {
            $punto -= $peso;

            if ($punto <= 0) {
                return (string) $clave;
            }
        }

        return (string) array_key_last($pesos);
    }

    /**
     * El pedido entregado con uno o dos renglones, sus costos y sus fechas: casi
     * siempre a tiempo, a veces entregado uno a tres días después de lo prometido.
     *
     * @param  array<string, Servicio>  $servicios
     */
    private function pedido(int $numero, Cliente $cliente, CarbonImmutable $entregado, array $servicios, ?int $vendedora): Pedido
    {
        $renglones = [];
        $nombres = array_values(array_intersect(array_keys(self::SERVICIOS), array_keys($servicios)));
        $pesos = array_intersect_key(self::SERVICIOS, array_flip($nombres));

        // Dos de cada diez pedidos llevan un segundo servicio.
        $cantidad = $this->azar->getInt(1, 100) <= 18 ? 2 : 1;

        for ($i = 0; $i < $cantidad; $i++) {
            $nombre = $this->elegir(array_diff_key($pesos, array_column($renglones, 'servicio', 'servicio')));
            $servicio = $servicios[$nombre];
            [$minimo, $maximo] = self::PIEZAS[$servicio->tipo_producto] ?? self::PIEZAS['otro'];
            $piezas = $this->azar->getInt($minimo, $maximo);
            $piezas = $piezas >= 24 ? (int) (round($piezas / 6) * 6) : $piezas;

            $renglones[] = [
                'servicio' => $nombre,
                'servicio_id' => $servicio->getKey(),
                'descripcion' => $servicio->nombre,
                'cantidad' => $piezas,
                'precio_unitario_centavos' => app(PrecioDeServicio::class)->deCatalogo($servicio, $piezas) ?? 3_500,
            ];
        }

        $total = array_sum(array_map(static fn (array $renglon): int => $renglon['cantidad'] * $renglon['precio_unitario_centavos'], $renglones));
        $tarde = $this->azar->getInt(1, 100) <= 14;
        $promesa = $entregado->startOfDay()->addDays($tarde ? -$this->azar->getInt(1, 3) : $this->azar->getInt(0, 2));
        $creado = $entregado->subDays($this->azar->getInt(6, 20))->setTime($this->azar->getInt(9, 16), $this->azar->getInt(0, 59));

        $pedido = new Pedido([
            'taller_id' => $this->taller->getKey(),
            'numero' => $numero,
            'cliente_id' => $cliente->getKey(),
            'forma_entrega' => 'taller',
            'fecha_entrega' => $promesa->toDateString(),
            'forma_pago' => $cliente->forma_pago,
            'total_centavos' => $total,
            'creado_por_id' => $vendedora,
        ]);
        $pedido->forceFill([
            'estado' => EstadoPedido::EntregadoEnTaller,
            'entregado_at' => $entregado,
            'created_at' => $creado,
            'costo_materiales_centavos' => intdiv($total * $this->azar->getInt(36, 46), 100),
            'costo_mano_obra_centavos' => intdiv($total * $this->azar->getInt(17, 24), 100),
        ])->save();

        foreach ($renglones as $renglon) {
            PedidoItem::query()->create([
                'taller_id' => $this->taller->getKey(),
                'pedido_id' => $pedido->getKey(),
                'servicio_id' => $renglon['servicio_id'],
                'descripcion' => $renglon['descripcion'],
                'cantidad' => $renglon['cantidad'],
                'precio_unitario_centavos' => $renglon['precio_unitario_centavos'],
            ]);
        }

        return $pedido->load('items');
    }

    /**
     * La línea de tiempo mínima del pedido: recibido, aprobado y entregado.
     */
    private function historial(Pedido $pedido, ?int $vendedora, ?int $dueno, ?int $gerente): void
    {
        $pasos = [
            ['pedido.recibido', 'Pedido recibido', null, EstadoPedido::Recibido, $pedido->created_at, $vendedora],
            ['pedido.aprobado', 'Cotizado y aprobado', EstadoPedido::Recibido, EstadoPedido::Aprobado, $pedido->created_at->addDay(), $dueno],
            ['pedido.entregado', 'Entregado en taller', EstadoPedido::ListoParaEntregar, EstadoPedido::EntregadoEnTaller, $pedido->entregado_at, $gerente],
        ];

        foreach ($pasos as [$evento, $etiqueta, $de, $a, $cuando, $quien]) {
            PedidoHistorial::query()->create([
                'taller_id' => $this->taller->getKey(),
                'pedido_id' => $pedido->getKey(),
                'evento' => $evento,
                'etiqueta' => $etiqueta,
                'estado_anterior' => $de?->value,
                'estado_nuevo' => $a->value,
                'usuario_id' => $quien,
                'ocurrido_at' => $cuando,
            ]);
        }
    }

    /**
     * Las horas de máquina que consumió un renglón: terminadas, repartidas en
     * turnos de hasta 8 horas en los días de trabajo que preceden a la entrega.
     *
     * @param  array<string, Maquina>  $maquinas
     * @return list<array<string, mixed>>
     */
    private function trabajos(Pedido $pedido, PedidoItem $renglon, ?Servicio $servicio, array $maquinas, ?int $responsable): array
    {
        $tecnica = $servicio?->categoria?->tecnica?->clave;
        $opciones = array_filter(self::MAQUINAS[$tecnica] ?? [], static fn (string $nombre): bool => isset($maquinas[$nombre]), ARRAY_FILTER_USE_KEY);

        if ($opciones === []) {
            return [];
        }

        $maquina = $maquinas[$this->elegir($opciones)];
        $horas = max(1, (int) ceil($renglon->cantidad / max(1, (int) $maquina->piezas_por_hora) * (self::FACTOR_DE_HORAS[$maquina->nombre] ?? 3.0)));
        $dia = CarbonImmutable::instance($pedido->entregado_at)->startOfDay();
        $filas = [];

        while ($horas > 0) {
            // Sin domingos: las máquinas descansan.
            while ($dia->isSunday()) {
                $dia = $dia->subDay();
            }

            $turno = min($horas, 8);
            $filas[] = [
                'taller_id' => $this->taller->getKey(),
                'pedido_id' => $pedido->getKey(),
                'maquina_id' => $maquina->getKey(),
                'responsable_id' => $responsable,
                'fecha' => $dia->toDateString(),
                'horas' => $turno,
                'estado' => 'terminada',
                'created_at' => $pedido->created_at,
                'updated_at' => $pedido->entregado_at,
            ];

            $horas -= $turno;
            $dia = $dia->subDay();
        }

        return $filas;
    }

    /**
     * El anticipo del 50 % y el saldo, solo si caen antes del mes pasado (lo que
     * se cobró después queda por cobrar y no mueve los ingresos de Inicio).
     *
     * @return list<array<string, mixed>>
     */
    private function cobros(Pedido $pedido, CarbonImmutable $primerMesConCobros, ?int $registradoPor): array
    {
        $anticipo = intdiv($pedido->total_centavos, 2);
        $cobros = [];

        foreach ([
            ['anticipo', 'Anticipo', $anticipo, $pedido->created_at],
            ['saldo', 'Saldo', $pedido->total_centavos - $anticipo, $pedido->entregado_at],
        ] as [$tipo, $concepto, $monto, $fecha]) {
            if ($monto > 0 && $fecha->lessThan($primerMesConCobros)) {
                $cobros[] = [
                    'taller_id' => $this->taller->getKey(),
                    'pedido_id' => $pedido->getKey(),
                    'tipo' => $tipo,
                    'monto_centavos' => $monto,
                    'fecha' => $fecha->toDateString(),
                    'forma' => $tipo === 'anticipo' ? 'transferencia' : 'efectivo',
                    'concepto' => "{$concepto} de PD-{$pedido->numero}",
                    'registrado_por_id' => $registradoPor,
                    'created_at' => $fecha,
                    'updated_at' => $fecha,
                ];
            }
        }

        return $cobros;
    }
}
