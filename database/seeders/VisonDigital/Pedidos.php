<?php

namespace Database\Seeders\VisonDigital;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Escribe en la base los pedidos de una sucursal que decidió `PlanDePedidos`,
 * con todo lo que cuelga de ellos: renglones, línea de tiempo, mockups, arte,
 * trabajos de producción, cobros y envíos. Todo va en lotes, con el ámbito de
 * plataforma y el `taller_id` explícito.
 *
 * El número de cada pedido es el correlativo del taller (PD-1001 en adelante),
 * en el orden en que se crearon, y al final el taller queda con su
 * `siguiente_numero_pedido` por encima del mayor.
 */
final class Pedidos
{
    private const LOTE = 400;

    private const MOTIVOS_DE_RECHAZO = [
        'El cliente consiguió un precio menor con otro proveedor.',
        'El cliente pospuso el evento y canceló el pedido.',
        'No se pudo cumplir la fecha que pedía el cliente.',
    ];

    private readonly PlanDePedidos $plan;

    private readonly Cobros $cobros;

    private readonly Envios $envios;

    public function __construct()
    {
        $this->plan = new PlanDePedidos;
        $this->cobros = new Cobros;
        $this->envios = new Envios;
    }

    public function sembrar(Plaza $plaza): void
    {
        $tallerId = $plaza->taller->getKey();
        $planeados = $this->plan->planear($plaza);
        $agenda = new AgendaDeProduccion($plaza, (float) $plaza->sucursal->volumen['sobrecarga'], (float) $plaza->sucursal->volumen['rendimiento']);

        $cronologias = [];
        $filas = [];

        foreach ($planeados as $pedido) {
            $cronologias[$pedido->numero] = Cronologia::de($plaza, $pedido);
            $filas[] = $this->fila($plaza, $pedido, $cronologias[$pedido->numero]);
        }

        $this->insertar('ventas.pedidos', $filas);
        $ids = DB::table('ventas.pedidos')->where('taller_id', $tallerId)->pluck('id', 'numero');

        $renglones = $historial = $mockups = $trabajos = $pagos = $envios = [];

        foreach ($planeados as $pedido) {
            $pedido->id = $ids[$pedido->numero];
            $cronologia = $cronologias[$pedido->numero];

            foreach ($pedido->renglones as $renglon) {
                $renglones[] = $this->renglon($tallerId, $pedido, $renglon);
            }

            foreach ($this->lineaDeTiempo($plaza, $pedido, $cronologia) as $evento) {
                $historial[] = ['taller_id' => $tallerId, 'pedido_id' => $pedido->id, ...$evento];
            }

            foreach ($cronologia->mockups as $mockup) {
                $mockups[] = [
                    'taller_id' => $tallerId,
                    'pedido_id' => $pedido->id,
                    'version' => $mockup['version'],
                    'estado' => $mockup['estado'],
                    'archivo_ruta' => null,
                    'enviado_at' => $mockup['enviado']->toIso8601String(),
                    'aprobado_at' => $mockup['aprobado']?->toIso8601String(),
                    'created_at' => $mockup['enviado']->subMinutes(30)->toIso8601String(),
                    'updated_at' => ($mockup['aprobado'] ?? $mockup['rechazado'] ?? $mockup['enviado'])->toIso8601String(),
                ];
            }

            foreach ($agenda->trabajosDe($pedido, $cronologia) as $trabajo) {
                $trabajos[] = ['pedido_id' => $pedido->id, ...$trabajo];
            }

            foreach ($this->cobros->de($plaza, $pedido, $cronologia) as $pago) {
                $pagos[] = ['pedido_id' => $pedido->id, ...$pago];
            }

            $envio = $this->envios->de($plaza, $pedido, $cronologia);

            if ($envio !== null) {
                $envios[$pedido->id] = $envio;
            }
        }

        $this->insertar('ventas.pedido_items', $renglones);
        $this->insertar('ventas.pedido_historial', $historial);
        $this->insertar('ventas.mockups', $mockups);
        $this->insertar('produccion.programaciones', $trabajos);
        $this->insertar('finanzas.pagos', [...$pagos, ...$this->pagoAnulado($pagos, $planeados)]);
        $this->guardarEnvios($tallerId, $envios);
        $this->guardarArte($plaza, $planeados);

        foreach ($planeados as $pedido) {
            if ($pedido->entregadoAt !== null && $pedido->entregadoAt >= $plaza->ahora->subDays(28)) {
                foreach ($pedido->renglones as $renglon) {
                    $plaza->piezasPorTecnica[$renglon->servicio->tecnica] = ($plaza->piezasPorTecnica[$renglon->servicio->tecnica] ?? 0) + $renglon->cantidad;
                }
            }

            $plaza->pedidos[] = new PedidoSembrado(
                $pedido->id, $pedido->uuid, $pedido->numero, $pedido->cliente->nombre, $pedido->estado,
                $pedido->entrega, $pedido->creado, $pedido->totalCentavos(), $pedido->creadoPorId,
            );
        }

        $plaza->taller->forceFill(['siguiente_numero_pedido' => max($ids->keys()->all()) + 1])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function fila(Plaza $plaza, PedidoPlaneado $pedido, Cronologia $cronologia): array
    {
        $azar = $plaza->azar;
        $costeado = $pedido->entroAProduccion();
        $total = $pedido->totalCentavos();
        $forma = $pedido->cliente->formaPago;

        return [
            'taller_id' => $plaza->taller->getKey(),
            'uuid' => $pedido->uuid,
            'numero' => $pedido->numero,
            'cliente_id' => $pedido->cliente->id,
            'estado' => $pedido->estado,
            'forma_entrega' => $pedido->formaDeEntrega,
            'fecha_entrega' => $pedido->entrega->toDateString(),
            'hora_entrega' => $pedido->hora,
            'forma_pago' => $forma,
            'anticipo_acordado' => match ($forma) {
                'anticipo_50' => '50%',
                'anticipo_70' => '70%',
                default => null,
            },
            'total_centavos' => $total,
            'costo_materiales_centavos' => $costeado ? intdiv($total * $azar->entre(35, 45), 100) : null,
            'costo_mano_obra_centavos' => $costeado ? intdiv($total * $azar->entre(16, 25), 100) : null,
            'notas' => $pedido->notas,
            'creado_por_id' => $pedido->creadoPorId,
            'entregado_at' => $pedido->entregadoAt?->toIso8601String(),
            'created_at' => $pedido->creado->toIso8601String(),
            'updated_at' => (max($cronologia->ultimo, $pedido->creado))->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function renglon(int $tallerId, PedidoPlaneado $pedido, RenglonPlaneado $renglon): array
    {
        return [
            'taller_id' => $tallerId,
            'pedido_id' => $pedido->id,
            'servicio_id' => $renglon->servicio->id,
            'descripcion' => $renglon->descripcion,
            'tecnica_detalle' => $renglon->tecnicaDetalle,
            'cantidad' => $renglon->cantidad,
            'especificacion' => json_encode($renglon->especificacion, JSON_UNESCAPED_UNICODE),
            'tallas' => json_encode((object) $renglon->tallas),
            'precio_unitario_centavos' => $renglon->precioUnitarioCentavos,
            'precio_especial_centavos' => $renglon->precioEspecialCentavos,
            'created_at' => $pedido->creado->toIso8601String(),
            'updated_at' => $pedido->creado->toIso8601String(),
        ];
    }

    /**
     * Lo que le pasó al pedido hasta su estado de hoy, en orden y con quién lo hizo.
     *
     * @return list<array<string, mixed>>
     */
    private function lineaDeTiempo(Plaza $plaza, PedidoPlaneado $pedido, Cronologia $cronologia): array
    {
        $personal = $plaza->personal;
        $azar = $plaza->azar;
        $quienAprueba = $azar->chance(0.5) ? $personal->gerente : $personal->direccion;
        $esBorrador = $pedido->estado === 'borrador';
        $eventos = [];

        $paso = static function (string $evento, string $etiqueta, ?string $detalle, ?string $de, ?string $a, int $quien, CarbonImmutable $cuando) use (&$eventos): void {
            $eventos[] = [
                'evento' => $evento,
                'etiqueta' => $etiqueta,
                'detalle' => $detalle,
                'estado_anterior' => $de,
                'estado_nuevo' => $a,
                'usuario_id' => $quien,
                'ocurrido_at' => $cuando->toIso8601String(),
            ];
        };

        $paso('pedido.recibido', $esBorrador ? 'Borrador guardado' : 'Pedido recibido', null, null, $esBorrador ? 'borrador' : 'recibido', $pedido->creadoPorId, $pedido->creado);

        if ($pedido->estado === 'rechazado') {
            $paso('pedido.rechazado', 'Pedido rechazado', $azar->uno(self::MOTIVOS_DE_RECHAZO), 'recibido', 'rechazado', $personal->gerente, $pedido->creado->addDay()->min($plaza->ahora));
        }

        if ($cronologia->aprobado !== null) {
            $paso('pedido.aprobado', 'Cotizado y aprobado', null, 'recibido', 'aprobado', $quienAprueba, $cronologia->aprobado);
        }

        foreach ($cronologia->mockups as $mockup) {
            $paso('pedido.mockup_enviado', "Mockup enviado al cliente (versión {$mockup['version']})", null, null, null, $pedido->creadoPorId, $mockup['enviado']);

            if ($mockup['rechazado'] !== null) {
                $paso('pedido.mockup_rechazado', "Mockup rechazado por el cliente (versión {$mockup['version']})", 'Pidieron cambios en el arte', null, null, $pedido->creadoPorId, $mockup['rechazado']);
            }

            if ($mockup['aprobado'] !== null) {
                $paso('pedido.mockup_aprobado', 'Arte y mockup listos', "Versión {$mockup['version']} aprobada por el cliente", null, null, $pedido->creadoPorId, $mockup['aprobado']);
            }
        }

        if ($cronologia->produccion !== null) {
            $paso('pedido.en_produccion', 'En producción', null, 'aprobado', 'en_produccion', $personal->gerente, $cronologia->produccion);
        }

        if ($cronologia->listo !== null) {
            $paso('pedido.listo', 'Pedido listo', null, 'en_produccion', 'listo', $personal->gerente, $cronologia->listo);
        }

        if ($cronologia->listoParaEntregar !== null) {
            $paso('pedido.listo_para_entregar', 'Listo para entregar', null, 'listo', 'listo_para_entregar', $personal->gerente, $cronologia->listoParaEntregar);
        }

        if ($cronologia->entregado !== null) {
            $paso('pedido.entregado', $pedido->esADomicilio() ? 'Entregado al cliente' : 'Entregado en taller', null, 'listo_para_entregar', 'entregado_en_taller', $pedido->esADomicilio() ? $personal->gerente : $quienAprueba, $cronologia->entregado);
        }

        usort($eventos, static fn (array $a, array $b): int => strcmp($a['ocurrido_at'], $b['ocurrido_at']));

        return $eventos;
    }

    /**
     * Un cobro registrado dos veces por error y anulado, en un pedido ya entregado.
     *
     * @param  list<array<string, mixed>>  $pagos
     * @param  list<PedidoPlaneado>  $planeados
     * @return list<array<string, mixed>>
     */
    private function pagoAnulado(array $pagos, array $planeados): array
    {
        $entregados = array_flip(array_map(
            static fn (PedidoPlaneado $pedido): int => $pedido->id,
            array_filter($planeados, static fn (PedidoPlaneado $pedido): bool => $pedido->estado === 'entregado_en_taller'),
        ));
        $candidatos = array_values(array_filter($pagos, static fn (array $pago): bool => isset($entregados[$pago['pedido_id']]) && $pago['tipo'] === 'saldo'));

        if ($candidatos === []) {
            return [];
        }

        $original = $candidatos[intdiv(count($candidatos), 2)];
        $anulado = CarbonImmutable::parse($original['fecha'])->addDay()->setTime(9, 30);

        return [[
            ...$original,
            'anulado_at' => $anulado->toIso8601String(),
            'motivo_anulacion' => 'Se registró dos veces por error.',
            'updated_at' => $anulado->toIso8601String(),
        ]];
    }

    /**
     * @param  array<int, array{envio: array<string, mixed>, historial: list<array<string, mixed>>}>  $envios  por id de pedido
     */
    private function guardarEnvios(int $tallerId, array $envios): void
    {
        if ($envios === []) {
            return;
        }

        $this->insertar('logistica.envios', array_map(
            static fn (array $envio, int $pedidoId): array => ['pedido_id' => $pedidoId, ...$envio['envio']],
            $envios,
            array_keys($envios),
        ));

        $ids = DB::table('logistica.envios')->where('taller_id', $tallerId)->pluck('id', 'pedido_id');
        $historial = [];

        foreach ($envios as $pedidoId => $envio) {
            foreach ($envio['historial'] as $fila) {
                $historial[] = ['envio_id' => $ids[$pedidoId], ...$fila];
            }
        }

        $this->insertar('logistica.envio_historial', $historial);
    }

    /**
     * Un archivo de arte (un SVG sencillo, sin binarios) para algunos pedidos,
     * en el disco privado, como lo hace la semilla de Pedidos.
     *
     * @param  list<PedidoPlaneado>  $planeados
     */
    private function guardarArte(Plaza $plaza, array $planeados): void
    {
        $conArte = array_values(array_filter($planeados, static fn (PedidoPlaneado $pedido): bool => $pedido->conArte));

        if ($conArte === []) {
            return;
        }

        $tallerId = $plaza->taller->getKey();
        $primerRenglon = DB::table('ventas.pedido_items')
            ->where('taller_id', $tallerId)
            ->whereIn('pedido_id', array_map(static fn (PedidoPlaneado $pedido): int => $pedido->id, $conArte))
            ->orderBy('id')
            ->pluck('id', 'pedido_id');
        $filas = [];

        foreach ($conArte as $pedido) {
            $nombre = 'logo-'.str($pedido->cliente->nombre)->slug().'.svg';
            $contenido = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 120"><rect width="200" height="120" rx="12" fill="#E4F1F2"/>'
                .'<circle cx="60" cy="60" r="28" fill="#0E7480"/><text x="100" y="68" font-family="Poppins, sans-serif" font-size="12" font-weight="600" fill="#12333A">'
                .e($pedido->cliente->nombre).'</text></svg>';
            $ruta = "pedidos/{$pedido->uuid}/demo-".md5($nombre).'.svg';

            Storage::disk('local')->put($ruta, $contenido);

            $filas[] = [
                'taller_id' => $tallerId,
                'pedido_item_id' => $primerRenglon[$pedido->id],
                'nombre' => $nombre,
                'ruta' => $ruta,
                'tipo_mime' => 'image/svg+xml',
                'tamano_bytes' => strlen($contenido),
                'subido_por_id' => $pedido->creadoPorId,
                'created_at' => $pedido->creado->addMinutes(20)->toIso8601String(),
            ];
        }

        $this->insertar('ventas.archivos_arte', $filas);
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     */
    private function insertar(string $tabla, array $filas): void
    {
        foreach (array_chunk($filas, self::LOTE) as $lote) {
            DB::table($tabla)->insert($lote);
        }
    }
}
