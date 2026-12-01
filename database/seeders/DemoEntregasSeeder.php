<?php

namespace Database\Seeders;

use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Enums\ModoDeEnvio;
use App\Models\Logistica\Envio;
use App\Models\Logistica\EnvioHistorial;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\Transportista;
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
 * Entregas de ejemplo del taller «Mono Branding», con los envíos del
 * prototipo: PD-1041 con el mensajero propio, PD-1039 y PD-1030 por
 * transportista con su guía, y dos pedidos que esperan en «Por empacar».
 *
 * Cada envío cuelga de un pedido a domicilio con el número del prototipo. Si
 * el pedido ya existe (lo puede haber sembrado Pedidos) se usa; si no, se crea
 * con ese número, sin duplicar ninguno. Es idempotente: si el taller ya tiene
 * envíos no hace nada. La consola corre con ámbito de plataforma, por eso cada
 * fila lleva su `taller_id`.
 */
class DemoEntregasSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    /**
     * Número del pedido → cliente, producto, cantidad y precio, y el envío:
     * modo, transportista (clave), guía, destino, bultos, kilos, costo en
     * centavos, quién paga, fase y días (desde hoy) de la entrega del pedido
     * y de la llegada comprometida.
     *
     * @var array<int, array<string, mixed>>
     */
    private const ENVIOS = [
        1041 => [
            'cliente' => 'Cervecería Zona 4', 'producto' => 'Gorras con logo bordado', 'cantidad' => 60, 'precio' => 6_500,
            'modo' => 'mensajero', 'transportista' => 'propio', 'guia' => null, 'mensajero' => 'Luis Pérez',
            'destino' => 'Ciudad de Guatemala, zona 4 · bodega', 'bultos' => 2, 'kilos' => '9.00', 'costo' => 7_500, 'paga' => 'taller',
            'fase' => 'empacado', 'entrega' => 1, 'llega' => 2,
        ],
        1039 => [
            'cliente' => 'Maratón Xela', 'producto' => 'Playeras deportivas', 'cantidad' => 300, 'precio' => 6_200,
            'modo' => 'nacional', 'transportista' => 'cargo', 'guia' => 'CE-884120', 'mensajero' => null,
            'destino' => 'Quetzaltenango, zona 3 · Ana Recinos', 'bultos' => 4, 'kilos' => '32.00', 'costo' => 28_500, 'paga' => 'cliente',
            'fase' => 'en_transito', 'entrega' => -2, 'llega' => 1,
        ],
        1036 => [
            'cliente' => 'Cafetería La Ceiba', 'producto' => 'Delantales bordados', 'cantidad' => 80, 'precio' => 9_500,
            'modo' => 'mensajero', 'transportista' => 'moto', 'guia' => null, 'mensajero' => null,
            'destino' => 'Ciudad de Guatemala, zona 10', 'bultos' => 1, 'kilos' => '4.00', 'costo' => 4_500, 'paga' => 'taller',
            'fase' => 'por_empacar', 'entrega' => 6, 'llega' => 7,
        ],
        1035 => [
            'cliente' => 'Municipalidad de Mixco', 'producto' => 'Chalecos reflectivos', 'cantidad' => 150, 'precio' => 12_000,
            'modo' => 'nacional', 'transportista' => 'guatex', 'guia' => null, 'mensajero' => null,
            'destino' => 'Mixco, zona 1 · recepción', 'bultos' => 6, 'kilos' => '41.00', 'costo' => null, 'paga' => 'cliente',
            'fase' => 'por_empacar', 'entrega' => 8, 'llega' => 9,
        ],
        1030 => [
            'cliente' => 'Gimnasio Titán', 'producto' => 'Toallas sublimadas', 'cantidad' => 200, 'precio' => 8_800,
            'modo' => 'nacional', 'transportista' => 'forza', 'guia' => 'FZ-70518', 'mensajero' => null,
            'destino' => 'Ciudad de Guatemala, zona 15', 'bultos' => 3, 'kilos' => '18.00', 'costo' => 19_500, 'paga' => 'cliente',
            'fase' => 'guia_generada', 'entrega' => 3, 'llega' => 4,
        ],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoEntregasSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();

        if ($taller === null || Envio::query()->where('taller_id', $taller->getKey())->exists()) {
            return;
        }

        $transportistas = Transportista::query()->pluck('id', 'clave');

        if ($transportistas->isEmpty()) {
            throw new RuntimeException('Faltan los transportistas: corré primero el CatalogosSeeder.');
        }

        $hoy = CarbonImmutable::now($taller->zona_horaria);
        $autor = Usuario::query()->where('correo', 'marta@monobranding.gt')->value('id');
        $responsable = Usuario::query()->where('correo', 'paolo@monobranding.gt')->value('id');

        DB::transaction(function () use ($taller, $transportistas, $hoy, $autor, $responsable): void {
            foreach (self::ENVIOS as $numero => $datos) {
                $pedido = $this->pedido($taller, $numero, $datos, $hoy, $autor);

                $envio = new Envio([
                    'taller_id' => $taller->getKey(),
                    'pedido_id' => $pedido->getKey(),
                    'modo' => ModoDeEnvio::from($datos['modo']),
                    'transportista_id' => $transportistas[$datos['transportista']],
                    'guia' => $datos['guia'],
                    'mensajero_nombre' => $datos['mensajero'],
                    'destino' => $datos['destino'],
                    'llegada_comprometida_el' => $hoy->addDays($datos['llega'])->toDateString(),
                    'bultos' => $datos['bultos'],
                    'peso_kg' => $datos['kilos'],
                    'costo_centavos' => $datos['costo'],
                    'paga' => $datos['paga'],
                ]);
                $envio->forceFill(['fase' => FaseDeEnvio::from($datos['fase'])])->save();

                $this->historial($envio, $hoy, $responsable);
            }

            // Los pedidos nuevos no repiten los números del prototipo.
            $maximo = Pedido::query()->where('taller_id', $taller->getKey())->max('numero');
            $taller->forceFill(['siguiente_numero_pedido' => max($taller->siguiente_numero_pedido, $maximo + 1)])->save();
        });
    }

    /**
     * El pedido a domicilio con ese número: el que ya existe o uno nuevo, listo
     * para entregar. Si el número lo tiene un pedido que no es a domicilio, el
     * nuevo toma el siguiente libre.
     *
     * @param  array<string, mixed>  $datos
     */
    private function pedido(Taller $taller, int $numero, array $datos, CarbonImmutable $hoy, ?int $autor): Pedido
    {
        $existente = Pedido::query()->where('taller_id', $taller->getKey())->where('numero', $numero)->first();

        if ($existente?->forma_entrega === 'domicilio' && ! Envio::query()->where('pedido_id', $existente->getKey())->exists()) {
            return $existente;
        }

        if ($existente !== null) {
            $numero = Pedido::query()->where('taller_id', $taller->getKey())->max('numero') + 1;
        }

        $cliente = Cliente::query()->firstOrCreate(
            ['taller_id' => $taller->getKey(), 'nombre' => $datos['cliente']],
            ['tipo' => 'empresa', 'telefono' => '5550 1999', 'forma_pago' => 'anticipo_50'],
        );

        $pedido = new Pedido([
            'taller_id' => $taller->getKey(),
            'numero' => $numero,
            'cliente_id' => $cliente->getKey(),
            'forma_entrega' => 'domicilio',
            'fecha_entrega' => $hoy->addDays($datos['entrega'])->toDateString(),
            'forma_pago' => 'anticipo_50',
            'total_centavos' => $datos['cantidad'] * $datos['precio'],
            'creado_por_id' => $autor,
        ]);
        $pedido->forceFill(['estado' => EstadoPedido::ListoParaEntregar, 'created_at' => $hoy->subDays(12)])->save();

        PedidoItem::query()->create([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'descripcion' => $datos['producto'],
            'cantidad' => $datos['cantidad'],
            'precio_unitario_centavos' => $datos['precio'],
        ]);

        PedidoHistorial::query()->create([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'evento' => 'pedido.recibido',
            'etiqueta' => 'Pedido recibido',
            'estado_nuevo' => EstadoPedido::Recibido->value,
            'usuario_id' => $autor,
            'ocurrido_at' => $hoy->subDays(12)->setTime(10, 15),
        ]);

        return $pedido;
    }

    /**
     * Las líneas de historial que explican en qué fase quedó el envío.
     */
    private function historial(Envio $envio, CarbonImmutable $hoy, ?int $usuario): void
    {
        $camino = array_slice(FaseDeEnvio::cases(), 0, $envio->fase->orden() + 1);
        $anterior = null;

        foreach ($camino as $posicion => $fase) {
            EnvioHistorial::query()->create([
                'taller_id' => $envio->taller_id,
                'envio_id' => $envio->getKey(),
                'fase_anterior' => $anterior,
                'fase_nueva' => $fase,
                'nota' => $anterior === null ? 'Envío registrado' : 'Movido a mano en el tablero',
                'usuario_id' => $usuario,
                'ocurrido_at' => $hoy->subHours(count($camino) - $posicion)->setMinute(0),
            ]);

            $anterior = $fase;
        }
    }
}
