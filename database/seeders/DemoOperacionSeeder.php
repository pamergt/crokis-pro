<?php

namespace Database\Seeders;

use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Catalogo\Tecnica;
use App\Models\Finanzas\Pago;
use App\Models\Inventario\Insumo;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Operación de ejemplo del taller «Mono Branding», con los datos de los
 * prototipos: catálogo mínimo, clientes, pedidos, máquinas, programación de
 * esta semana, inventario y cobros. Las fechas son relativas a hoy, así
 * Inicio siempre tiene entregas, atrasos y carga que mostrar.
 *
 * Es idempotente: si el taller ya tiene pedidos no hace nada. La consola
 * corre con ámbito de plataforma, por eso cada fila lleva su `taller_id`.
 */
class DemoOperacionSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    private Taller $taller;

    /** Hora actual; el taller de demostración usa la zona horaria de la aplicación. */
    private CarbonImmutable $ahora;

    private CarbonImmutable $lunes;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoOperacionSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();

        if ($taller === null || Pedido::query()->where('taller_id', $taller->getKey())->exists()) {
            return;
        }

        $this->taller = $taller;
        $this->ahora = CarbonImmutable::now();
        $this->lunes = $this->ahora->startOfWeek(CarbonInterface::MONDAY);

        DB::transaction(function (): void {
            $tecnicas = Tecnica::query()->pluck('id', 'clave');

            $servicios = $this->catalogo($tecnicas->all());
            $maquinas = $this->maquinas($tecnicas->all());
            $pedidos = $this->pedidos($this->clientes(), $servicios, $maquinas);

            $this->pagos($pedidos);
            $this->insumos();

            $this->taller->forceFill(['siguiente_numero_pedido' => Pedido::query()->where('taller_id', $this->taller->getKey())->max('numero') + 1])->save();
        });
    }

    /**
     * Una categoría por técnica y los servicios que piden los pedidos de ejemplo.
     *
     * @param  array<string, int>  $tecnicas
     * @return array<string, int> Clave del servicio → id.
     */
    private function catalogo(array $tecnicas): array
    {
        $catalogo = [
            'serigrafia' => ['Serigrafía', [
                'playera_1' => ['Playera serigrafía 1 color', 'playera'],
                'playera_2' => ['Playera serigrafía 2 colores', 'playera'],
                'sudadero' => ['Sudadero serigrafiado', 'sudadero'],
                'bolsa' => ['Bolsa de manta serigrafiada', 'bolsa_manta'],
            ]],
            'bordado' => ['Bordado', [
                'gorra' => ['Gorra bordada', 'gorra'],
                'delantal' => ['Delantal bordado', 'delantal'],
                'toalla' => ['Toalla bordada', 'toalla'],
                'mantel' => ['Mantel bordado', 'otro'],
            ]],
            'dtf' => ['Transfer DTF', [
                'playera_dtf' => ['Playera full color DTF', 'playera'],
            ]],
            'vinil' => ['Vinil textil', [
                'overol' => ['Overol con vinil textil', 'overol'],
                'chaleco' => ['Chaleco con vinil reflectivo', 'otro'],
            ]],
        ];

        $servicios = [];
        $orden = 0;

        foreach ($catalogo as $tecnica => [$nombre, $lista]) {
            $categoria = Categoria::query()->create([
                'taller_id' => $this->taller->getKey(),
                'tecnica_id' => $tecnicas[$tecnica],
                'nombre' => $nombre,
                'orden' => $orden++,
            ]);

            foreach ($lista as $clave => [$servicio, $tipo]) {
                $servicios[$clave] = Servicio::query()->create([
                    'taller_id' => $this->taller->getKey(),
                    'categoria_id' => $categoria->getKey(),
                    'nombre' => $servicio,
                    'tipo_producto' => $tipo,
                    'dias_produccion' => 5,
                    'cantidad_minima' => 12,
                ])->getKey();
            }
        }

        return $servicios;
    }

    /**
     * @return array<string, int> Clave del cliente → id.
     */
    private function clientes(): array
    {
        $clientes = [
            'belen' => ['Colegio Belén', 'colegio', 'Ana Gómez', 'Coordinadora administrativa'],
            'cerveceria' => ['Cervecería Zona 4', 'empresa', 'Rodrigo Silva', 'Gerente de marca'],
            'maraton' => ['Maratón Xela', 'evento', 'Lucía Ramírez', 'Logística del evento'],
            'mecanico' => ['Taller Mecánico Sur', 'empresa', 'Byron Estrada', 'Dueño'],
            'ceiba' => ['Cafetería La Ceiba', 'empresa', 'Marisol Pérez', 'Administradora'],
            'mixco' => ['Municipalidad de Mixco', 'institucion', 'Lic. Óscar Vela', 'Compras y contrataciones'],
            'titan' => ['Gimnasio Titán', 'empresa', 'Kevin Aguilar', 'Encargado de mercadeo'],
            'sanjose' => ['Escuela San José', 'colegio', 'Hermana Teresa Marroquín', 'Dirección'],
            'rotulacion' => ['Rotulación Pérez', 'empresa', 'Erick Pérez', 'Dueño'],
            'roble' => ['Ferretería El Roble', 'empresa', 'Sonia Barrios', 'Compras'],
            'galeno' => ['Farmacia Galeno', 'empresa', 'Dra. Paola Recinos', 'Gerente'],
            'rutamaya' => ['Ruta Maya Café', 'empresa', 'Andrés Cojulún', 'Mercadeo'],
            'antigua' => ['Hotel Antigua Real', 'empresa', 'Gabriela Asturias', 'Ama de llaves'],
            'bodeguita' => ['Bar La Bodeguita', 'empresa', 'Mynor Chávez', 'Dueño'],
            'runners' => ['Xela Runners', 'evento', 'Diego Tzoc', 'Organizador'],
        ];

        $ids = [];
        $numero = 0;

        foreach ($clientes as $clave => [$nombre, $tipo, $contacto, $puesto]) {
            $ids[$clave] = Cliente::query()->create([
                'taller_id' => $this->taller->getKey(),
                'nombre' => $nombre,
                'tipo' => $tipo,
                'contacto' => $contacto,
                'puesto' => $puesto,
                'telefono' => sprintf('5550 %04d', 1001 + $numero++),
            ])->getKey();
        }

        return $ids;
    }

    /**
     * Máquinas del taller y la capacidad semanal que declara por técnica.
     *
     * @param  array<string, int>  $tecnicas
     * @return array<string, int> Clave de la máquina → id.
     */
    private function maquinas(array $tecnicas): array
    {
        $maquinas = [
            'pulpo8' => ['serigrafia', 'Pulpo automático 8 colores', 'Pulpo 8', 'Pulpo automático', 1, 180, 40],
            'pulpo6' => ['serigrafia', 'Pulpo manual 6 colores', 'Pulpo 6', 'Pulpo manual', 1, 90, 30],
            'bordadora' => ['bordado', 'Bordadora 12 cabezas', 'Bordadora 1', 'Bordadora industrial', 1, 45, 40],
            'dtf' => ['dtf', 'Plotter DTF 60 cm', 'Plotter DTF', 'Plotter DTF', 1, 120, 24],
            'prensa' => ['dtf', 'Prensa de calor 40 × 60', 'Prensa', 'Prensa de calor plana', 2, 60, 36],
            'corte' => ['vinil', 'Plotter de corte 72 cm', 'Corte de vinil', 'Plotter de corte', 1, 40, 16],
        ];

        $ids = [];

        foreach ($maquinas as $clave => [$tecnica, $nombre, $corto, $tipo, $cantidad, $piezas, $horas]) {
            $ids[$clave] = Maquina::query()->create([
                'taller_id' => $this->taller->getKey(),
                'tecnica_id' => $tecnicas[$tecnica],
                'nombre' => $nombre,
                'nombre_corto' => $corto,
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'piezas_por_hora' => $piezas,
                'horas_por_semana' => $horas,
            ])->getKey();
        }

        foreach (['serigrafia' => 1800, 'bordado' => 700, 'dtf' => 800, 'vinil' => 400] as $tecnica => $piezas) {
            CapacidadTecnica::query()->create([
                'taller_id' => $this->taller->getKey(),
                'tecnica_id' => $tecnicas[$tecnica],
                'declarada_piezas_semana' => $piezas,
            ]);
        }

        return $ids;
    }

    /**
     * Doce pedidos en curso (dos atrasados, cuatro para hoy, tres de esta
     * semana) y cuatro ya entregados. Los programados suman en la semana
     * 1,480 piezas de serigrafía, 320 de bordado, 540 de transfer y 95 de vinil.
     *
     * Cada fila: cliente, servicio, descripción, cantidad, precio unitario en
     * centavos, estado, días hasta la entrega, hora, días desde que se creó
     * (nulo = esta semana), programación [máquina, día de la semana desde el
     * lunes, horas] y estado del mockup.
     *
     * @param  array<string, int>  $clientes
     * @param  array<string, int>  $servicios
     * @param  array<string, int>  $maquinas
     * @return array<string, Pedido> Clave del pedido → pedido.
     */
    private function pedidos(array $clientes, array $servicios, array $maquinas): array
    {
        $aprobado = EstadoMockup::Aprobado;
        $esperando = EstadoMockup::EsperandoAprobacion;

        $filas = [
            // Entregados.
            'runners' => ['runners', 'playera_dtf', 'Playeras técnicas', 120, 7_000, EstadoPedido::EntregadoEnTaller, -24, null, 38, [], $aprobado],
            'mixco' => ['mixco', 'chaleco', 'Chalecos reflectivos', 150, 12_000, EstadoPedido::EntregadoEnTaller, -17, null, 33, [], $aprobado],
            'sudaderos' => ['belen', 'sudadero', 'Sudaderos con capucha', 200, 16_500, EstadoPedido::EntregadoEnTaller, -6, null, 26, [], $aprobado],
            'titan' => ['titan', 'toalla', 'Toallas bordadas', 200, 8_800, EstadoPedido::EntregadoEnTaller, -5, null, 22, [], $aprobado],
            // En curso.
            'rotulacion' => ['rotulacion', 'chaleco', 'Chalecos con vinil reflectivo', 95, 8_500, EstadoPedido::EnProduccion, -2, null, 16, [['corte', 0, 5]], $aprobado],
            'maraton' => ['maraton', 'playera_dtf', 'Playeras deportivas', 300, 6_200, EstadoPedido::EnProduccion, -1, null, 14, [['dtf', 0, 8], ['dtf', 1, 4]], $aprobado],
            'sanjose' => ['sanjose', 'playera_2', 'Uniformes de educación física', 360, 7_800, EstadoPedido::Listo, 0, '09:00', 12, [['pulpo8', 0, 7]], $aprobado],
            'camisas' => ['belen', 'playera_2', 'Camisas serigrafía, 2 tintas', 120, 4_500, EstadoPedido::EnProduccion, 0, '16:00', 9, [['pulpo8', 1, 6]], $aprobado],
            'bodeguita' => ['bodeguita', 'gorra', 'Gorras bordadas', 170, 5_800, EstadoPedido::ListoParaEntregar, 0, null, 10, [['bordadora', 0, 6]], $aprobado],
            'roble' => ['roble', 'playera_1', 'Camisas 1 tinta', 400, 3_820, EstadoPedido::EnProduccion, 0, '17:00', 8, [['pulpo6', 1, 8]], $aprobado],
            'cerveceria' => ['cerveceria', 'gorra', 'Gorras bordadas', 60, 6_500, EstadoPedido::Listo, 1, null, 11, [['bordadora', 1, 4]], $aprobado],
            'galeno' => ['galeno', 'bolsa', 'Bolsas de manta', 600, 1_800, EstadoPedido::EnProduccion, 2, null, 7, [['pulpo6', 2, 10]], $aprobado],
            'mecanico' => ['mecanico', 'overol', 'Overoles con vinil', 25, 21_000, EstadoPedido::Aprobado, 3, null, 6, [], $esperando],
            'rutamaya' => ['rutamaya', 'playera_dtf', 'Camisas full color', 240, 7_200, EstadoPedido::Aprobado, 4, null, null, [['dtf', 3, 8]], $esperando],
            'ceiba' => ['ceiba', 'delantal', 'Delantales bordados', 80, 9_500, EstadoPedido::Recibido, 5, null, null, [], null],
            'antigua' => ['antigua', 'mantel', 'Manteles bordados', 90, 14_000, EstadoPedido::Aprobado, 7, null, null, [['bordadora', 4, 6]], $esperando],
        ];

        $responsable = Usuario::query()->where('correo', 'luis@monobranding.gt')->value('id');
        $autor = Usuario::query()->where('correo', 'marta@monobranding.gt')->value('id');
        $numero = $this->taller->siguiente_numero_pedido;
        $pedidos = [];

        foreach ($filas as $clave => [$cliente, $servicio, $descripcion, $cantidad, $precio, $estado, $dias, $hora, $antiguedad, $programacion, $mockup]) {
            $entrega = $this->ahora->addDays($dias);
            // Los de esta semana se crean hace unas horas, sin salirse de la semana.
            $creado = $antiguedad === null
                ? $this->ahora->subMinutes(20 * (count($pedidos) + 1))->max($this->lunes)
                : $this->lunes->subDays($antiguedad)->setTime(10, 15);
            $entregado = $estado === EstadoPedido::EntregadoEnTaller;

            $pedido = new Pedido([
                'taller_id' => $this->taller->getKey(),
                'numero' => $numero++,
                'cliente_id' => $clientes[$cliente],
                'fecha_entrega' => $entrega->toDateString(),
                'hora_entrega' => $hora,
                'forma_pago' => 'anticipo_50',
                'total_centavos' => $cantidad * $precio,
                'creado_por_id' => $autor,
            ]);
            $pedido->forceFill([
                'estado' => $estado,
                'entregado_at' => $entregado ? $entrega->setTime(15, 0) : null,
                'created_at' => $creado,
            ])->save();

            PedidoItem::query()->create([
                'taller_id' => $this->taller->getKey(),
                'pedido_id' => $pedido->getKey(),
                'servicio_id' => $servicios[$servicio],
                'descripcion' => $descripcion,
                'cantidad' => $cantidad,
                'precio_unitario_centavos' => $precio,
            ]);

            foreach ($programacion as [$maquina, $diaDeLaSemana, $horas]) {
                $trabajo = new Programacion([
                    'taller_id' => $this->taller->getKey(),
                    'pedido_id' => $pedido->getKey(),
                    'maquina_id' => $maquinas[$maquina],
                    'responsable_id' => $responsable,
                    'fecha' => $this->lunes->addDays($diaDeLaSemana)->toDateString(),
                    'horas' => $horas,
                ]);
                $trabajo->forceFill(['estado' => match ($estado) {
                    EstadoPedido::EnProduccion => 'en_curso',
                    EstadoPedido::Listo, EstadoPedido::ListoParaEntregar => 'terminada',
                    default => 'pendiente',
                }])->save();
            }

            if ($mockup !== null) {
                // El que más lleva esperando se mandó hace dos días; los de esta semana, al rato de crearse.
                $enviado = $antiguedad === null ? $creado->addMinutes(10) : $creado->addDay()->max($this->ahora->subDays(2))->min($this->ahora);
                $enviado = $mockup === $aprobado ? $creado->addDay() : $enviado;

                $version = new Mockup([
                    'taller_id' => $this->taller->getKey(),
                    'pedido_id' => $pedido->getKey(),
                    'enviado_at' => $enviado,
                ]);
                $version->forceFill([
                    'estado' => $mockup,
                    'aprobado_at' => $mockup === $aprobado ? $enviado->addDay() : null,
                ])->save();
            }

            $pedidos[$clave] = $pedido;
        }

        return $pedidos;
    }

    /**
     * Cobros de este mes (Q 84,250) y del anterior (Q 75,223): 12 % más este
     * mes. Lleva además un cobro anulado, que no cuenta como ingreso.
     *
     * @param  array<string, Pedido>  $pedidos
     */
    private function pagos(array $pedidos): void
    {
        $esteMes = [
            ['sanjose', 'saldo', 1_404_000], ['maraton', 'anticipo', 930_000], ['roble', 'anticipo', 764_000],
            ['rutamaya', 'anticipo', 864_000], ['antigua', 'anticipo', 630_000], ['galeno', 'anticipo', 540_000],
            ['titan', 'saldo', 880_000], ['sudaderos', 'saldo', 1_650_000], ['bodeguita', 'anticipo', 493_000],
            ['camisas', 'anticipo', 270_000],
        ];
        $mesAnterior = [
            ['mixco', 'saldo', 1_800_000], ['sudaderos', 'anticipo', 1_650_000], ['runners', 'saldo', 840_000],
            ['titan', 'anticipo', 880_000], ['sanjose', 'anticipo', 1_404_000], ['rotulacion', 'anticipo', 565_250],
            ['cerveceria', 'anticipo', 195_000], ['mecanico', 'parcial', 188_050],
        ];

        $inicioDeMes = $this->ahora->startOfMonth();

        foreach ($esteMes as $posicion => [$pedido, $tipo, $monto]) {
            // Repartidos en los últimos días, sin salirse del mes.
            $this->pago($pedidos[$pedido], $tipo, $monto, $this->ahora->subDays($posicion)->max($inicioDeMes));
        }

        foreach ($mesAnterior as $posicion => [$pedido, $tipo, $monto]) {
            $this->pago($pedidos[$pedido], $tipo, $monto, $inicioDeMes->subMonthNoOverflow()->addDays(3 * $posicion + 2));
        }

        $this->pago($pedidos['cerveceria'], 'saldo', 195_000, $this->ahora, anulado: true);
    }

    private function pago(Pedido $pedido, string $tipo, int $monto, CarbonImmutable $fecha, bool $anulado = false): void
    {
        $pago = new Pago([
            'taller_id' => $this->taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'tipo' => $tipo,
            'monto_centavos' => $monto,
            'fecha' => $fecha->toDateString(),
            'forma' => $tipo === 'parcial' ? 'efectivo' : 'transferencia',
            'concepto' => ['anticipo' => 'Anticipo', 'saldo' => 'Saldo', 'parcial' => 'Abono'][$tipo].' de PD-'.$pedido->numero,
        ]);

        if ($anulado) {
            $pago->forceFill(['anulado_at' => $this->ahora, 'motivo_anulacion' => 'Se registró dos veces por error.']);
        }

        $pago->save();
    }

    /**
     * Inventario base. Solo la tinta blanca está por debajo de su punto de
     * reorden: 3 de 20 galones, la alerta del diseño.
     */
    private function insumos(): void
    {
        $insumos = [
            ['Playera blanca algodón talla M', 'prendas', 'unidades', 240, 100, 2_250, 'Textiles del Sur'],
            ['Playera negra algodón talla L', 'prendas', 'unidades', 180, 80, 2_350, 'Textiles del Sur'],
            ['Gorra 5 paneles negra', 'prendas', 'unidades', 96, 40, 3_100, 'Gorras GT'],
            ['Tinta blanca plastisol', 'tintas', 'galones', 3, 20, 38_500, 'Insumos Serigráficos'],
            ['Tinta plastisol negra', 'tintas', 'galones', 12, 5, 35_000, 'Insumos Serigráficos'],
            ['Hilo poliéster negro', 'hilos', 'conos', 40, 15, 2_600, 'Hilos Centroamérica'],
            ['Hilo poliéster blanco', 'hilos', 'conos', 38, 15, 2_600, 'Hilos Centroamérica'],
            ['Film DTF 60 cm', 'films_transfers', 'rollos', 6, 3, 72_000, 'DTF Guate'],
            ['Vinil textil blanco', 'vinil', 'rollos', 5, 2, 48_000, 'Vinilos Zona 9'],
            ['Emulsión fotosensible', 'consumibles', 'litros', 8, 3, 16_500, 'Insumos Serigráficos'],
        ];

        foreach ($insumos as [$nombre, $categoria, $unidad, $existencia, $reorden, $costo, $proveedor]) {
            Insumo::query()->create([
                'taller_id' => $this->taller->getKey(),
                'nombre' => $nombre,
                'categoria' => $categoria,
                'unidad' => $unidad,
                'existencia' => $existencia,
                'punto_reorden' => $reorden,
                'costo_unitario_centavos' => $costo,
                'proveedor' => $proveedor,
            ]);
        }
    }
}
