<?php

namespace Database\Seeders;

use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\NotaCliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use App\Models\Ventas\PrecioCliente;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Completa los clientes que sembró DemoOperacionSeeder con los datos de los
 * prototipos: contacto, NIT, dirección, forma de pago, desde cuándo lo son,
 * sus notas internas y un precio especial para tres de ellos.
 *
 * Es idempotente: los datos se vuelven a escribir igual, las notas solo se
 * agregan a un cliente que todavía no tiene ninguna y el precio especial se
 * actualiza. La consola corre con ámbito de plataforma, por eso cada fila
 * lleva su `taller_id`.
 */
class DemoClientesSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    /**
     * Nombre → [correo, NIT, dirección, forma de pago, cliente desde, teléfono, notas].
     * Cada nota: [texto, días atrás, quién la escribió]. El teléfono vacío deja el de la operación.
     */
    private const CLIENTES = [
        'Colegio Belén' => ['compras@colegiobelen.edu.gt', '2841902-6', '5a avenida 12-40, zona 9, Guatemala', 'anticipo_50', '2023-03-14', '5548 2210', [
            ['La orden de compra la firma el director; sin eso no pagan.', 104, 'paolo@monobranding.gt'],
            ['El saldo lo pagan contra entrega, nunca antes.', 90, 'paolo@monobranding.gt'],
            ['Siempre piden 10% extra de tallas grandes. Confirmar con Ana antes de cortar.', 90, 'luis@monobranding.gt'],
        ]],
        'Cervecería Zona 4' => ['rodrigo@cerveceriaz4.gt', '7719044-1', '4a calle 3-22, zona 4, Guatemala', 'credito_30', '2024-01-09', '4412 8890', [
            ['Piden mockup en foto del producto real, no en plantilla.', 93, 'paolo@monobranding.gt'],
        ]],
        'Maratón Xela' => ['logistica@maratonxela.com', '9042118-3', '12 avenida 5-18, zona 1, Quetzaltenango', 'anticipo_70', '2024-08-21', '3320 7745', [
            ['Aprueban tarde y luego apuran. Pedir arte final con 3 semanas.', 88, 'marta@monobranding.gt'],
        ]],
        'Taller Mecánico Sur' => ['byron.estrada@gmail.com', 'CF', 'Calzada Aguilar Batres 34-90, zona 12', 'contado', '2024-05-06', '5590 1123', [
            ['Manda los nombres por WhatsApp, revisar tildes antes de cortar.', 115, 'paolo@monobranding.gt'],
        ]],
        'Cafetería La Ceiba' => ['hola@laceibacafe.gt', '6612900-8', '6a avenida 8-14, zona 10, Guatemala', 'anticipo_50', '2025-02-17', '4478 3390', [
            ['Quieren el logo bordado chico, 6 cm máximo.', 111, 'marta@monobranding.gt'],
        ]],
        'Municipalidad de Mixco' => ['compras@munimixco.gob.gt', '3009821-4', 'Palacio municipal, Mixco', 'credito_60', '2024-10-02', '2205 4400', [
            ['Todo pasa por acta de recepción. Guardar copia firmada.', 134, 'paolo@monobranding.gt'],
        ]],
        'Gimnasio Titán' => ['kevin@gimtitan.gt', '8890122-9', '20 calle 14-05, zona 11, Guatemala', 'contado', '2024-06-18', '5011 7788', [
            ['Buen pagador, siempre paga el mismo día que recibe.', 88, 'luis@monobranding.gt'],
        ]],
        'Escuela San José' => ['direccion@escuelasanjose.edu.gt', '4471003-2', '3a calle 2-15, Antigua Guatemala', 'anticipo_50', '2023-07-24', '7761 2200', [
            ['Pagan con cheque, avisar 2 días antes de entregar.', 130, 'paolo@monobranding.gt'],
        ]],
        'Rotulación Pérez' => ['erick@rotulacionperez.gt', '5530817-K', '7a calle 4-52, zona 3, Guatemala', 'contado', '2024-11-12', '5512 6034', []],
        'Ferretería El Roble' => ['compras@ferreteriaelroble.gt', '1120945-3', 'Calzada Roosevelt 19-30, zona 7, Guatemala', 'anticipo_50', '2025-03-03', '2434 7710', [
            ['Compras autoriza por correo; sin correo no se empieza.', 70, 'marta@monobranding.gt'],
        ]],
        'Farmacia Galeno' => ['gerencia@farmaciagaleno.gt', '9908224-5', '5a avenida 9-12, zona 1, Guatemala', 'credito_30', '2025-05-26', '2230 4519', []],
        'Ruta Maya Café' => ['mercadeo@rutamayacafe.gt', '7305518-2', '1a avenida 3-20, zona 14, Guatemala', 'anticipo_50', '2025-08-11', '4455 9021', []],
        'Hotel Antigua Real' => ['ama.llaves@antiguareal.gt', '3340176-8', '5a calle poniente 14, Antigua Guatemala', 'credito_30', '2025-01-20', '7832 5566', [
            ['Los manteles se entregan planchados y por docena.', 45, 'luis@monobranding.gt'],
        ]],
        'Bar La Bodeguita' => ['mynor@labodeguita.gt', 'CF', '12 calle 2-45, zona 1, Guatemala', 'contado', '2025-09-08', '3001 8842', []],
        'Xela Runners' => ['diego@xelarunners.com', '8801193-0', '9a calle 14-25, zona 3, Quetzaltenango', 'anticipo_70', '2024-04-15', '4090 2237', []],
    ];

    /** Cliente → descuento (en porcentaje) de su precio especial sobre lo último que pidió. */
    private const PRECIOS_ESPECIALES = [
        'Colegio Belén' => 10,
        'Municipalidad de Mixco' => 8,
        'Cervecería Zona 4' => 5,
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoClientesSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();

        if ($taller === null) {
            return;
        }

        DB::transaction(function () use ($taller): void {
            $clientes = Cliente::query()->where('taller_id', $taller->getKey())->get()->keyBy('nombre');
            $autores = Usuario::query()->whereIn('correo', ['paolo@monobranding.gt', 'luis@monobranding.gt', 'marta@monobranding.gt'])->pluck('id', 'correo');

            foreach (self::CLIENTES as $nombre => [$correo, $nit, $direccion, $formaPago, $desde, $telefono, $notas]) {
                /** @var Cliente|null $cliente */
                $cliente = $clientes->get($nombre);

                if ($cliente === null) {
                    continue;
                }

                $cliente->forceFill([
                    'correo' => $correo,
                    'nit' => $nit,
                    'direccion' => $direccion,
                    'forma_pago' => $formaPago,
                    'telefono' => $telefono,
                    'created_at' => CarbonImmutable::parse($desde)->setTime(10, 15),
                ])->save();

                $this->notas($taller, $cliente, $notas, $autores->all());
            }

            foreach (self::PRECIOS_ESPECIALES as $nombre => $descuento) {
                if ($clientes->has($nombre)) {
                    $this->precioEspecial($taller, $clientes->get($nombre), $descuento);
                }
            }
        });
    }

    /**
     * @param  list<array{string, int, string}>  $notas  texto, días atrás y correo de quien la escribió
     * @param  array<string, int>  $autores  correo → id
     */
    private function notas(Taller $taller, Cliente $cliente, array $notas, array $autores): void
    {
        if ($notas === [] || NotaCliente::query()->where('cliente_id', $cliente->getKey())->exists()) {
            return;
        }

        foreach ($notas as [$texto, $dias, $autor]) {
            $nota = new NotaCliente([
                'taller_id' => $taller->getKey(),
                'cliente_id' => $cliente->getKey(),
                'usuario_id' => $autores[$autor] ?? null,
                'texto' => $texto,
            ]);
            $nota->forceFill(['created_at' => CarbonImmutable::now()->subDays($dias)->setTime(9, 30)])->save();
        }
    }

    /**
     * Un descuento sobre el último servicio que el cliente pidió.
     */
    private function precioEspecial(Taller $taller, Cliente $cliente, int $descuento): void
    {
        $renglon = PedidoItem::query()
            ->whereIn('pedido_id', Pedido::query()->select('id')->where('cliente_id', $cliente->getKey()))
            ->whereNotNull('servicio_id')
            ->latest('id')
            ->first();

        if ($renglon === null) {
            return;
        }

        PrecioCliente::query()->updateOrCreate(
            ['cliente_id' => $cliente->getKey(), 'servicio_id' => $renglon->servicio_id],
            ['taller_id' => $taller->getKey(), 'precio_centavos' => (int) round($renglon->precio_unitario_centavos * (100 - $descuento) / 100)],
        );
    }
}
