<?php

namespace Database\Seeders\VisionDigital;

use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lo que rodea la operación de cada sucursal: los avisos de la campana (pedidos
 * atrasados, por vencer, nuevos, mockups aprobados y stock bajo), un par de
 * tickets abiertos a soporte y las huellas del alta en la bitácora.
 *
 * Todo se escribe directo en las tablas: nada pasa por el notificador ni por
 * el correo, así que sembrar no manda un solo mensaje.
 */
final class Avisos
{
    /** Marca de las filas de la bitácora sembradas por esta demostración. */
    public const MARCA = 'visiondigital';

    /**
     * Tickets abiertos: sucursal → asunto, tema, estado, quién escribe (rol), minutos desde que
     * escribió y el hilo (origen, minutos después del primer mensaje, texto).
     *
     * @var array<string, list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5: list<array{0: string, 1: int, 2: string}>}>>
     */
    private const TICKETS = [
        'planta' => [[
            'La carga de la semana no refleja la laminadora nueva', 'produccion', 'abierto', 'gerente', 3 * 60,
            [
                ['taller', 0, 'Buenos días. Compramos una segunda laminadora y la agregamos en Máquinas, pero en Producción → Carga la capacidad de acabados sigue igual. ¿Hay que hacer algo más?'],
                ['taller', 4, 'Estamos con varios pedidos atrasados y necesitamos ver bien cuántas horas nos quedan.'],
            ],
        ]],
        'vistahermosa' => [[
            '¿Cómo repito un pedido de un cliente?', 'pedidos', 'en_progreso', 'gerente', 26 * 60,
            [
                ['taller', 0, 'Un cliente nos pide lo mismo que la vez pasada. ¿Hay manera de copiar el pedido anterior sin escribirlo todo de nuevo?'],
                ['crokis', 50, 'Buen día, don Fredy. Desde la ficha del cliente puede abrir un pedido nuevo y ahí mismo le ofrece sus precios acordados. Le mando los pasos completos en un momento.'],
                ['taller', 70, 'Perfecto, quedo atento.'],
            ],
        ]],
    ];

    public function sembrar(Plaza $plaza): void
    {
        $this->notificaciones($plaza);
        $this->tickets($plaza);
        $this->bitacora($plaza);
    }

    private function notificaciones(Plaza $plaza): void
    {
        $avisos = [
            ...$this->deAtrasos($plaza),
            ...$this->deNuevosPedidos($plaza),
            ...$this->deMockups($plaza),
            ...$this->deStock($plaza),
        ];

        $filas = [];

        foreach ($plaza->personal->destinatariosDeAvisos() as $usuarioId) {
            foreach ($avisos as [$tipo, $tono, $titulo, $url, $datos, $momento, $leida]) {
                // A quien registró un pedido no se le avisa de su propio pedido.
                if (($datos['creado_por'] ?? null) === $usuarioId) {
                    continue;
                }

                unset($datos['creado_por']);

                $filas[] = [
                    'usuario_id' => $usuarioId,
                    'taller_id' => $plaza->taller->getKey(),
                    'tipo' => $tipo,
                    'tono' => $tono,
                    'titulo' => $titulo,
                    'url' => $url,
                    'datos' => $datos === [] ? null : json_encode($datos, JSON_UNESCAPED_UNICODE),
                    'leida_at' => $leida ? $momento->addMinutes(90)->min($plaza->ahora)->toIso8601String() : null,
                    'created_at' => $momento->toIso8601String(),
                ];
            }
        }

        if ($filas !== []) {
            DB::table('comunicacion.notificaciones')->insert($filas);
        }
    }

    /**
     * Pedidos atrasados y por vencer, como los avisa el comando de las 7 de la mañana.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: array<string, mixed>, 5: CarbonImmutable, 6: bool}>
     */
    private function deAtrasos(Plaza $plaza): array
    {
        $hoy = $plaza->hoy();
        $enCurso = array_filter($plaza->pedidos, static fn (PedidoSembrado $pedido): bool => in_array($pedido->estado, ['recibido', 'aprobado', 'en_produccion', 'listo', 'listo_para_entregar'], true));
        $atrasados = array_values(array_filter($enCurso, static fn (PedidoSembrado $pedido): bool => $pedido->entrega < $hoy));
        usort($atrasados, static fn (PedidoSembrado $a, PedidoSembrado $b): int => $a->entrega <=> $b->entrega);
        $manana = $plaza->dia(0, 7, 5);
        $avisos = [];

        $detalle = static fn (PedidoSembrado $pedido, int $dias): array => [
            'pedido' => $pedido->uuid, 'numero' => $pedido->etiqueta(), 'cliente' => $pedido->cliente,
            'fecha_entrega' => $pedido->entrega->toDateString(), 'dias_de_atraso' => $dias, 'recordatorio' => 0,
        ];

        if (count($atrasados) > 3) {
            $avisos[] = [
                'pedido.atrasado', 'alerta', 'Tenés '.count($atrasados).' pedidos atrasados.', route('taller.pedidos', absolute: false),
                ['tipo' => 'atrasado', 'resumen' => true, 'pedidos' => array_map(static fn (PedidoSembrado $pedido): array => $detalle($pedido, (int) $pedido->entrega->diffInDays($hoy)), $atrasados)],
                $manana, false,
            ];
        } else {
            foreach ($atrasados as $pedido) {
                $dias = (int) $pedido->entrega->diffInDays($hoy);
                $avisos[] = [
                    'pedido.atrasado', 'alerta',
                    "{$pedido->etiqueta()} de {$pedido->cliente} venció el {$this->fecha($pedido->entrega)} y sigue sin entregarse. Lleva {$dias} ".($dias === 1 ? 'día' : 'días').' de atraso.',
                    route('taller.pedidos.detalle', $pedido->uuid, absolute: false), ['tipo' => 'atrasado', ...$detalle($pedido, $dias)], $manana, false,
                ];
            }
        }

        foreach (array_slice(array_filter($enCurso, static fn (PedidoSembrado $pedido): bool => $pedido->entrega >= $hoy->addDay() && $pedido->entrega <= $hoy->addDays(2)), 0, 1) as $pedido) {
            $faltan = (int) $hoy->diffInDays($pedido->entrega);
            $avisos[] = [
                'pedido.por_vencer', 'aviso', "{$pedido->etiqueta()} de {$pedido->cliente} se entrega el {$this->fecha($pedido->entrega)}. Faltan {$faltan} días.",
                route('taller.pedidos.detalle', $pedido->uuid, absolute: false),
                ['tipo' => 'por_vencer', 'pedido' => $pedido->uuid, 'numero' => $pedido->etiqueta(), 'cliente' => $pedido->cliente, 'fecha_entrega' => $pedido->entrega->toDateString()],
                $manana, true,
            ];
        }

        return $avisos;
    }

    /**
     * Los dos últimos pedidos que registró el equipo.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: array<string, mixed>, 5: CarbonImmutable, 6: bool}>
     */
    private function deNuevosPedidos(Plaza $plaza): array
    {
        $registrados = array_values(array_filter($plaza->pedidos, static fn (PedidoSembrado $pedido): bool => ! in_array($pedido->estado, ['borrador', 'rechazado'], true)));
        usort($registrados, static fn (PedidoSembrado $a, PedidoSembrado $b): int => $b->creado <=> $a->creado);
        $avisos = [];

        foreach (array_slice($registrados, 0, 2) as $pedido) {
            $autor = Str::before($plaza->personal->nombres[$pedido->creadoPorId], ' ');
            $avisos[] = [
                'pedido.nuevo', 'info', "{$autor} registró el pedido {$pedido->etiqueta()} de {$pedido->cliente}.",
                route('taller.pedidos.detalle', $pedido->uuid, absolute: false),
                ['pedido' => $pedido->uuid, 'creado_por' => $pedido->creadoPorId], $pedido->creado->addMinutes(2)->min($plaza->ahora),
                $pedido->creado < $plaza->ahora->subDay(),
            ];
        }

        return $avisos;
    }

    /**
     * El último mockup que aprobó un cliente en los últimos días.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: array<string, mixed>, 5: CarbonImmutable, 6: bool}>
     */
    private function deMockups(Plaza $plaza): array
    {
        $mockup = DB::table('ventas.mockups as m')
            ->join('ventas.pedidos as p', 'p.id', '=', 'm.pedido_id')
            ->join('ventas.clientes as c', 'c.id', '=', 'p.cliente_id')
            ->where('m.taller_id', $plaza->taller->getKey())
            ->where('m.estado', 'aprobado')
            ->where('m.aprobado_at', '>=', $plaza->ahora->subDays(4)->toIso8601String())
            ->orderByDesc('m.aprobado_at')
            ->first(['m.aprobado_at', 'p.uuid', 'p.numero', 'c.nombre']);

        if ($mockup === null) {
            return [];
        }

        $numero = 'PD-'.str_pad((string) $mockup->numero, 4, '0', STR_PAD_LEFT);
        $momento = CarbonImmutable::parse($mockup->aprobado_at);

        return [[
            'pedido.mockup_aprobado', 'exito', "{$mockup->nombre} aprobó el mockup del pedido {$numero}.",
            route('taller.pedidos.detalle', $mockup->uuid, absolute: false), ['pedido' => $mockup->uuid], $momento,
            $momento < $plaza->ahora->subDay(),
        ]];
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: array<string, mixed>, 5: CarbonImmutable, 6: bool}>
     */
    private function deStock(Plaza $plaza): array
    {
        $avisos = [];

        foreach ($plaza->insumosPorReponer as $posicion => $insumo) {
            $agotado = $insumo['existencia'] <= 0;
            $nombre = Str::lcfirst($insumo['nombre']);

            $avisos[] = [
                'inventario.stock_bajo', $agotado ? 'alerta' : 'aviso',
                $agotado ? "Se agotó {$nombre}." : "Queda poco stock de {$nombre} ({$insumo['existencia']} de {$insumo['reorden']} {$insumo['unidad']}).",
                route('taller.inventario', absolute: false), ['insumo' => $insumo['uuid']],
                $plaza->dia($posicion % 3, 15 - $posicion % 5, 20), false,
            ];
        }

        return $avisos;
    }

    private function tickets(Plaza $plaza): void
    {
        // Quien atiende en Crokis: Soporte de la demostración (`DemoEquipoCrokisSeeder`) o, en una base con la demo general, Ana.
        $asignado = Usuario::query()->where('correo', 'carlos@crokis.com')->value('id') ?? Usuario::query()->where('correo', 'ana@crokis.com')->value('id');

        foreach (self::TICKETS[$plaza->sucursal->clave] ?? [] as [$asunto, $tema, $estado, , $minutos, $hilo]) {
            $inicio = $plaza->ahora->subMinutes($minutos);
            $atiende = $estado === 'en_progreso' ? $asignado : null;
            $estado = $atiende === null ? 'abierto' : $estado;
            $respuesta = collect($hilo)->first(static fn (array $mensaje): bool => $mensaje[0] === 'crokis');
            $ultimo = $inicio->addMinutes((int) collect($hilo)->max(static fn (array $mensaje): int => $mensaje[1]));

            $ticket = DB::table('soporte.tickets')->insertGetId([
                'taller_id' => $plaza->taller->getKey(),
                'autor_id' => $plaza->personal->gerente,
                'asunto' => $asunto,
                'tema' => $tema,
                'pantalla_origen' => 'ayuda',
                'estado' => $estado,
                // El plan Multitaller incluye soporte prioritario: los tickets entran con prioridad alta.
                'prioridad' => 'alta',
                'canal' => 'hilo',
                'asignado_a_id' => $atiende,
                'primera_respuesta_at' => $atiende !== null && $respuesta !== null ? $inicio->addMinutes($respuesta[1])->toIso8601String() : null,
                'created_at' => $inicio->toIso8601String(),
                'updated_at' => $ultimo->toIso8601String(),
            ]);

            $mensajes = [];

            foreach ($hilo as [$origen, $despues, $texto]) {
                if ($origen === 'crokis' && $atiende === null) {
                    continue;
                }

                $mensajes[] = [
                    'taller_id' => $plaza->taller->getKey(),
                    'ticket_id' => $ticket,
                    'origen' => $origen,
                    'autor_id' => $origen === 'taller' ? $plaza->personal->gerente : $atiende,
                    'texto' => $texto,
                    'created_at' => $inicio->addMinutes($despues)->toIso8601String(),
                ];
            }

            DB::table('soporte.mensajes')->insert($mensajes);
        }
    }

    /**
     * El alta de la sucursal: quién la creó, a quién invitó la dirección y el cambio al plan Multitaller.
     */
    private function bitacora(Plaza $plaza): void
    {
        $taller = $plaza->taller;
        $nombre = $taller->nombre;
        $direccion = $plaza->personal->nombres[$plaza->personal->direccion];
        $alta = $taller->created_at;

        $eventos = [
            ['taller.creado', 'taller', "Creó el taller {$nombre}", null, 'Julio Mendoza', null, $alta->copy()->setTime(10, 5), []],
            ['usuario.invitado', 'usuario', "Invitó al equipo de {$nombre}", 'Gerencia, ventas y producción de la sucursal', $direccion, $plaza->personal->direccion, $alta->copy()->addDay()->setTime(9, 40), []],
            ['taller.plan_cambiado', 'plan', "Cambió el plan de {$nombre} a Crokis Pro · Multitaller", 'Ciclo: Mensual', 'Julio Mendoza', null, $alta->copy()->addDays(2)->setTime(11, 15), ['plan_anterior' => 'gratis', 'plan_nuevo' => 'multi', 'ciclo' => 'mensual']],
        ];

        DB::table('auditoria.registros')->insert(array_map(
            static fn (array $evento): array => [
                'taller_id' => $taller->getKey(),
                'usuario_id' => $evento[5],
                'actor_nombre' => $evento[4],
                'categoria' => $evento[1],
                'evento' => $evento[0],
                'descripcion' => $evento[2],
                'detalle' => $evento[3],
                'sujeto_tipo' => Taller::class,
                'sujeto_id' => $taller->getKey(),
                'datos' => json_encode([...$evento[7], 'demo' => self::MARCA]),
                'created_at' => $evento[6]->toIso8601String(),
            ],
            $eventos,
        ));
    }

    private function fecha(CarbonImmutable $fecha): string
    {
        // El locale agrega un punto a los meses cortos («dic.»); la frase ya trae el suyo.
        return rtrim($fecha->locale('es')->isoFormat('D MMM'), '.');
    }
}
