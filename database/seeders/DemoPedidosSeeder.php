<?php

namespace Database\Seeders;

use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Models\Ventas\PedidoItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Completa los pedidos de ejemplo de «Mono Branding» que dejó
 * DemoOperacionSeeder para que Pedidos tenga qué mostrar en cada estado:
 * la especificación y las tallas de cada producto, costos, línea de tiempo
 * (con quién y cuándo), formas de entrega a domicilio y en taller, mockups
 * en espera y aprobados, algo de arte para descargar y dos pedidos más:
 * un borrador y uno rechazado.
 *
 * Es idempotente: si los pedidos ya tienen línea de tiempo no hace nada. La
 * consola corre con ámbito de plataforma, por eso cada fila lleva su `taller_id`.
 */
class DemoPedidosSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    /** Estados en el orden del flujo: define qué pasos ya ocurrieron. */
    private const ORDEN = ['recibido', 'aprobado', 'en_produccion', 'listo', 'listo_para_entregar', 'entregado_en_taller'];

    /**
     * Cliente | descripción del producto → técnica, características, tallas
     * (talla => peso del reparto), costos (% del total en materiales y en mano
     * de obra, nulos mientras no se cotiza), entrega a domicilio y arte de ejemplo.
     *
     * @var array<string, array<string, mixed>>
     */
    private const PEDIDOS = [
        'Xela Runners|Playeras técnicas' => ['tecnica' => 'Transfer DTF', 'carac' => ['tamano' => '25 × 30 cm', 'ubicacion' => 'Pecho y espalda'], 'tallas' => ['S' => 2, 'M' => 4, 'L' => 3, 'XL' => 1], 'costos' => [36, 20]],
        'Municipalidad de Mixco|Chalecos reflectivos' => ['tecnica' => 'Vinil textil', 'carac' => ['vinil' => 'Plata reflectivo', 'nombres' => 'Logo de la municipalidad'], 'tallas' => [], 'costos' => [42, 18]],
        'Colegio Belén|Sudaderos con capucha' => ['tecnica' => 'Serigrafía · 1 tinta', 'carac' => ['tintas' => 'Blanco', 'ubicacion' => 'Pecho izquierdo'], 'tallas' => ['S' => 3, 'M' => 5, 'L' => 4, 'XL' => 2], 'costos' => [44, 16]],
        'Gimnasio Titán|Toallas bordadas' => ['tecnica' => 'Bordado · 6 hilos', 'carac' => ['hilos' => 'Blanco y dorado', 'posicion' => 'Esquina inferior'], 'tallas' => [], 'costos' => [35, 25]],
        'Rotulación Pérez|Chalecos con vinil reflectivo' => ['tecnica' => 'Vinil textil', 'carac' => ['vinil' => 'Blanco reflectivo', 'nombres' => 'Logo y teléfono'], 'tallas' => [], 'costos' => [40, 22]],
        'Maratón Xela|Playeras deportivas' => ['tecnica' => 'Transfer DTF', 'carac' => ['tamano' => '30 × 35 cm', 'ubicacion' => 'Pecho'], 'tallas' => ['XS' => 1, 'S' => 3, 'M' => 4, 'L' => 3, 'XL' => 2], 'costos' => [38, 21], 'domicilio' => true, 'arte' => 'logo-maraton.svg'],
        'Escuela San José|Uniformes de educación física' => ['tecnica' => 'Serigrafía · 2 tintas', 'carac' => ['tintas' => 'Azul petróleo y blanco', 'ubicacion' => 'Pecho izquierdo'], 'tallas' => ['S' => 3, 'M' => 4, 'L' => 3, 'XL' => 1], 'costos' => [40, 20], 'arte' => 'escudo-san-jose.svg'],
        'Colegio Belén|Camisas serigrafía, 2 tintas' => ['tecnica' => 'Serigrafía · 2 tintas', 'carac' => ['tintas' => 'Blanco y azul petróleo', 'ubicacion' => 'Pecho izquierdo y espalda'], 'tallas' => ['S' => 2, 'M' => 4, 'L' => 3, 'XL' => 1], 'costos' => [39, 22], 'arte' => 'logo-colegio-belen-2tintas.svg'],
        'Bar La Bodeguita|Gorras bordadas' => ['tecnica' => 'Bordado · 12 hilos', 'carac' => ['hilos' => 'Negro, blanco y dorado', 'posicion' => 'Frente de la gorra', 'puntadas' => '6,500'], 'tallas' => ['Ajustable' => 1], 'costos' => [41, 24], 'domicilio' => true],
        'Ferretería El Roble|Camisas 1 tinta' => ['tecnica' => 'Serigrafía · 1 tinta', 'carac' => ['tintas' => 'Negro', 'ubicacion' => 'Pecho izquierdo'], 'tallas' => ['S' => 2, 'M' => 4, 'L' => 3, 'XL' => 1], 'costos' => [37, 19]],
        'Cervecería Zona 4|Gorras bordadas' => ['tecnica' => 'Bordado · 12 hilos', 'carac' => ['hilos' => 'Blanco, negro y dorado', 'posicion' => 'Frente de la gorra', 'puntadas' => '7,200'], 'tallas' => ['Ajustable' => 1], 'costos' => [40, 23], 'domicilio' => true, 'arte' => 'logo-cerveceria.svg'],
        'Farmacia Galeno|Bolsas de manta' => ['tecnica' => 'Serigrafía · 1 tinta', 'carac' => ['tintas' => 'Verde', 'ubicacion' => 'Centro'], 'tallas' => [], 'costos' => [43, 17]],
        'Taller Mecánico Sur|Overoles con vinil' => ['tecnica' => 'Vinil textil', 'carac' => ['vinil' => 'Blanco', 'nombres' => '25 nombres, lista en Excel'], 'tallas' => ['32' => 1, '34' => 2, '36' => 3, '38' => 2, '40' => 1], 'costos' => [null, null], 'arte' => 'logo-taller-mecanico.svg'],
        'Ruta Maya Café|Camisas full color' => ['tecnica' => 'Transfer DTF', 'carac' => ['tamano' => '25 × 30 cm', 'ubicacion' => 'Pecho'], 'tallas' => ['S' => 2, 'M' => 4, 'L' => 3, 'XL' => 1], 'costos' => [null, null]],
        'Cafetería La Ceiba|Delantales bordados' => ['tecnica' => 'Bordado · 6 hilos', 'carac' => ['hilos' => 'Blanco, negro y dorado', 'posicion' => 'Pecho'], 'tallas' => [], 'costos' => [null, null], 'domicilio' => true],
        'Hotel Antigua Real|Manteles bordados' => ['tecnica' => 'Bordado · 8 hilos', 'carac' => ['hilos' => 'Dorado y crema', 'posicion' => 'Esquina'], 'tallas' => [], 'costos' => [null, null]],
    ];

    private Taller $taller;

    private CarbonImmutable $ahora;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoPedidosSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();

        if ($taller === null
            || ! Pedido::query()->where('taller_id', $taller->getKey())->exists()
            || PedidoHistorial::query()->where('taller_id', $taller->getKey())->where('evento', 'pedido.aprobado')->exists()) {
            return;
        }

        $this->taller = $taller;
        $this->ahora = CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'));

        $autor = Usuario::query()->where('correo', 'marta@monobranding.gt')->value('id');
        $gerente = Usuario::query()->where('correo', 'luis@monobranding.gt')->value('id');
        $dueno = Usuario::query()->where('correo', 'paolo@monobranding.gt')->value('id');

        DB::transaction(function () use ($autor, $gerente, $dueno): void {
            $pedidos = Pedido::query()
                ->where('taller_id', $this->taller->getKey())
                ->with(['cliente', 'items', 'mockups'])
                ->orderBy('numero')
                ->get();

            foreach ($pedidos as $pedido) {
                $this->completar($pedido, $autor, $gerente, $dueno);
            }

            $this->borradorYRechazado($autor);
        });
    }

    private function completar(Pedido $pedido, ?int $autor, ?int $gerente, ?int $dueno): void
    {
        $item = $pedido->items->first();
        $datos = self::PEDIDOS[$pedido->cliente->nombre.'|'.$item->descripcion] ?? null;

        if ($datos === null) {
            return;
        }

        [$materiales, $manoDeObra] = $datos['costos'];

        $pedido->forceFill([
            'forma_entrega' => ($datos['domicilio'] ?? false) ? 'domicilio' : 'taller',
            'anticipo_acordado' => $pedido->cliente->nombre === 'Colegio Belén' ? '70%' : '50%',
            'costo_materiales_centavos' => $materiales === null ? null : intdiv($pedido->total_centavos * $materiales, 100),
            'costo_mano_obra_centavos' => $manoDeObra === null ? null : intdiv($pedido->total_centavos * $manoDeObra, 100),
        ])->save();

        $item->forceFill([
            'tecnica_detalle' => $datos['tecnica'],
            'especificacion' => $datos['carac'],
            'tallas' => $this->repartir($datos['tallas'], $item->cantidad),
        ])->save();

        $this->lineaDeTiempo($pedido, $autor, $gerente, $dueno);

        if (isset($datos['arte'])) {
            $this->arte($pedido, $item, $datos['arte'], $autor);
        }
    }

    /**
     * Lo que le pasó al pedido hasta su estado actual, con las horas de
     * siempre del taller y sin salirse del presente.
     */
    private function lineaDeTiempo(Pedido $pedido, ?int $autor, ?int $gerente, ?int $dueno): void
    {
        $hasta = array_search($pedido->estado->value, self::ORDEN, true);
        $creado = CarbonImmutable::instance($pedido->created_at)->setTimezone($this->ahora->getTimezone());
        $mockup = $pedido->mockups->sortByDesc('version')->first();
        $pasos = [];

        $pasos[] = ['pedido.recibido', 'Pedido recibido', null, $creado, $autor, null, 'recibido'];

        if ($hasta >= 1) {
            $pasos[] = ['pedido.aprobado', 'Cotizado y aprobado', null, $creado->addHours(5)->setMinute(40), $dueno, 'recibido', 'aprobado'];
        }

        if ($mockup !== null && $mockup->estado === EstadoMockup::Aprobado) {
            $pasos[] = ['pedido.mockup_enviado', 'Mockup enviado al cliente (versión 1)', null, $mockup->enviado_at, $autor, null, null];
            $pasos[] = ['pedido.mockup_aprobado', 'Arte y mockup listos', 'Versión 1 aprobada por el cliente', $mockup->aprobado_at, $autor, null, null];
        } elseif ($mockup !== null && $mockup->enviado_at !== null) {
            $pasos[] = ['pedido.mockup_enviado', 'Mockup enviado al cliente (versión 1)', null, $mockup->enviado_at, $autor, null, null];
        }

        // Desde que el pedido llega al estado: [paso del flujo, evento, etiqueta, de, a, quién, días desde que se creó].
        $avances = [
            [2, 'pedido.en_produccion', 'En producción', 'aprobado', 'en_produccion', $gerente, 2],
            [3, 'pedido.listo', 'Pedido listo', 'en_produccion', 'listo', $gerente, 4],
            [4, 'pedido.listo_para_entregar', 'Listo para entregar', 'listo', 'listo_para_entregar', $gerente, 5],
            [5, 'pedido.entregado', 'Entregado en taller', 'listo_para_entregar', 'entregado_en_taller', $dueno, 6],
        ];

        foreach ($avances as [$minimo, $evento, $etiqueta, $de, $a, $quien, $dias]) {
            if ($hasta >= $minimo) {
                $cuando = $a === 'entregado_en_taller' && $pedido->entregado_at !== null
                    ? CarbonImmutable::instance($pedido->entregado_at)
                    : $creado->addDays($dias)->setTime(9, 30);
                $pasos[] = [$evento, $etiqueta, null, $cuando, $quien, $de, $a];
            }
        }

        // Cada paso ocurre después del anterior y ninguno en el futuro.
        $anterior = $creado;

        foreach ($pasos as [$evento, $etiqueta, $detalle, $cuando, $quien, $de, $a]) {
            $cuando = CarbonImmutable::instance($cuando)->max($anterior)->min($this->ahora);
            $anterior = $cuando;

            PedidoHistorial::query()->create([
                'taller_id' => $this->taller->getKey(),
                'pedido_id' => $pedido->getKey(),
                'evento' => $evento,
                'etiqueta' => $etiqueta,
                'detalle' => $detalle,
                'estado_anterior' => $de,
                'estado_nuevo' => $a,
                'usuario_id' => $quien,
                'ocurrido_at' => $cuando,
            ]);
        }
    }

    /**
     * Un archivo de arte de verdad en el disco privado, para poder probar la descarga.
     */
    private function arte(Pedido $pedido, PedidoItem $item, string $nombre, ?int $autor): void
    {
        $contenido = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 120"><rect width="200" height="120" rx="12" fill="#E4F1F2"/>'
            .'<circle cx="60" cy="60" r="28" fill="#0E7480"/><text x="100" y="68" font-family="Poppins, sans-serif" font-size="18" font-weight="600" fill="#12333A">'
            .e($pedido->cliente->nombre).'</text></svg>';
        $ruta = "pedidos/{$pedido->uuid}/demo-".md5($nombre).'.svg';

        Storage::disk('local')->put($ruta, $contenido);

        $item->archivos()->create([
            'taller_id' => $this->taller->getKey(),
            'nombre' => $nombre,
            'ruta' => $ruta,
            'tipo_mime' => 'image/svg+xml',
            'tamano_bytes' => strlen($contenido),
            'subido_por_id' => $autor,
        ]);
    }

    /**
     * Un borrador (se cotizó pero el cliente no confirmó) y un pedido rechazado.
     */
    private function borradorYRechazado(?int $autor): void
    {
        $siguiente = (int) $this->taller->siguiente_numero_pedido;
        $servicio = Servicio::query()->where('taller_id', $this->taller->getKey())->where('nombre', 'like', 'Toalla%')->first()
            ?? Servicio::query()->where('taller_id', $this->taller->getKey())->first();

        $filas = [
            [EstadoPedido::Borrador, 'Hotel Antigua Real', 'Toallas bordadas con logo', 150, 8_800, 9, 'Borrador guardado', null],
            [EstadoPedido::Rechazado, 'Bar La Bodeguita', 'Camisetas serigrafía 4 colores', 40, 5_900, 3, 'Pedido recibido', 'El cliente consiguió un precio menor con otro proveedor.'],
        ];

        foreach ($filas as [$estado, $cliente, $descripcion, $cantidad, $precio, $dias, $etiqueta, $motivo]) {
            $clienteId = Cliente::query()->where('taller_id', $this->taller->getKey())->where('nombre', $cliente)->value('id');
            $creado = $this->ahora->subDays($dias)->setTime(11, 5);

            $pedido = new Pedido([
                'taller_id' => $this->taller->getKey(),
                'numero' => $siguiente++,
                'cliente_id' => $clienteId,
                'forma_entrega' => 'taller',
                'fecha_entrega' => $this->ahora->addDays(12)->toDateString(),
                'forma_pago' => 'anticipo_50',
                'total_centavos' => $cantidad * $precio,
                'creado_por_id' => $autor,
            ]);
            $pedido->forceFill(['estado' => $estado, 'created_at' => $creado])->save();

            PedidoItem::query()->create([
                'taller_id' => $this->taller->getKey(),
                'pedido_id' => $pedido->getKey(),
                'servicio_id' => $servicio?->getKey(),
                'descripcion' => $descripcion,
                'cantidad' => $cantidad,
                'precio_unitario_centavos' => $precio,
            ]);

            PedidoHistorial::query()->create([
                'taller_id' => $this->taller->getKey(),
                'pedido_id' => $pedido->getKey(),
                'evento' => 'pedido.recibido',
                'etiqueta' => $etiqueta,
                'estado_nuevo' => $estado === EstadoPedido::Borrador ? EstadoPedido::Borrador->value : EstadoPedido::Recibido->value,
                'usuario_id' => $autor,
                'ocurrido_at' => $creado,
            ]);

            if ($estado === EstadoPedido::Rechazado) {
                PedidoHistorial::query()->create([
                    'taller_id' => $this->taller->getKey(),
                    'pedido_id' => $pedido->getKey(),
                    'evento' => 'pedido.rechazado',
                    'etiqueta' => 'Pedido rechazado',
                    'detalle' => $motivo,
                    'estado_anterior' => EstadoPedido::Recibido->value,
                    'estado_nuevo' => EstadoPedido::Rechazado->value,
                    'usuario_id' => $autor,
                    'ocurrido_at' => $creado->addDay(),
                ]);
            }
        }

        $this->taller->forceFill(['siguiente_numero_pedido' => $siguiente])->save();
    }

    /**
     * Reparte las piezas entre las tallas según sus pesos; la última se lleva el resto.
     *
     * @param  array<string|int, int>  $pesos
     * @return array<string, int>
     */
    private function repartir(array $pesos, int $cantidad): array
    {
        if ($pesos === []) {
            return [];
        }

        $total = array_sum($pesos);
        $reparto = [];
        $restante = $cantidad;
        $ultima = array_key_last($pesos);

        foreach ($pesos as $talla => $peso) {
            $piezas = $talla === $ultima ? $restante : intdiv($cantidad * $peso, $total);
            $reparto[(string) $talla] = $piezas;
            $restante -= $piezas;
        }

        return $reparto;
    }
}
