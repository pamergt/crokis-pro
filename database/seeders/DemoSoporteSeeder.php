<?php

namespace Database\Seeders;

use App\Enums\CanalDeTicket;
use App\Enums\EstadoDeTicket;
use App\Enums\OrigenDeMensaje;
use App\Enums\PrioridadDeTicket;
use App\Enums\TemaDeTicket;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\Ticket;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Tickets de ejemplo de «Mono Branding», los que dibuja el prototipo de Soporte
 * del panel admin: el #482 sin asignar (de hace tres horas) y el #473 ya
 * resuelto por correo. Cada uno con su hilo de mensajes.
 *
 * Es idempotente: un ticket se busca por su número y, si ya existe, no se toca.
 * La consola corre con ámbito de plataforma, por eso cada fila lleva su
 * `taller_id`. Nunca corre en producción.
 */
class DemoSoporteSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    private const AUTOR = 'paolo@monobranding.gt';

    /**
     * Cada ticket: número, asunto, tema, estado, prioridad, canal, correo de quien
     * lo atiende (nulo = sin asignar), minutos desde que lo escribió el taller
     * hasta ahora y el hilo: [origen, minutos después del primer mensaje, texto].
     *
     * @var list<array{0: int, 1: string, 2: TemaDeTicket, 3: EstadoDeTicket, 4: PrioridadDeTicket, 5: CanalDeTicket, 6: string|null, 7: int, 8: list<array{0: OrigenDeMensaje, 1: int, 2: string}>}>
     */
    private const TICKETS = [
        [
            482, 'No me deja agregar la bordadora nueva', TemaDeTicket::Produccion, EstadoDeTicket::Abierto,
            PrioridadDeTicket::Alta, CanalDeTicket::Hilo, null, 3 * 60,
            [
                [OrigenDeMensaje::Taller, 0, 'Buenos días. Compré una bordadora de 6 cabezas y al agregarla en Máquinas me sale error al guardar. Ya probé desde la compu y el celular.'],
                [OrigenDeMensaje::Taller, 3, 'Le pongo 6 cabezales, 12 hilos y 20×30 cm de área. Al darle Agregar máquina se queda pensando y no pasa nada.'],
            ],
        ],
        [
            473, 'Pregunta por la factura de la suscripción', TemaDeTicket::Cobros, EstadoDeTicket::Resuelto,
            PrioridadDeTicket::Baja, CanalDeTicket::Correo, 'ana@crokis.com', 4 * 24 * 60,
            [
                [OrigenDeMensaje::Taller, 0, '¿La factura de Crokis Pro me la pueden emitir a nombre de la empresa con NIT?'],
                [OrigenDeMensaje::Crokis, 25, 'Sí. En Configuración → Plan y facturación puede poner los datos fiscales y las próximas facturas ya salen con ese NIT.'],
            ],
        ],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoSoporteSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();
        $autor = Usuario::query()->where('correo', self::AUTOR)->first();

        if ($taller === null || $autor === null) {
            return;
        }

        DB::transaction(function () use ($taller, $autor): void {
            foreach (self::TICKETS as $ticket) {
                $this->ticket($taller, $autor, $ticket);
            }
        });
    }

    /**
     * @param  array{0: int, 1: string, 2: TemaDeTicket, 3: EstadoDeTicket, 4: PrioridadDeTicket, 5: CanalDeTicket, 6: string|null, 7: int, 8: list<array{0: OrigenDeMensaje, 1: int, 2: string}>}  $fila
     */
    private function ticket(Taller $taller, Usuario $autor, array $fila): void
    {
        [$numero, $asunto, $tema, $estado, $prioridad, $canal, $atiende, $minutosAtras, $hilo] = $fila;

        if (Ticket::query()->where('numero', $numero)->exists()) {
            return;
        }

        $inicio = Carbon::now()->subMinutes($minutosAtras);
        $respuesta = collect($hilo)->first(fn (array $mensaje): bool => $mensaje[0] === OrigenDeMensaje::Crokis);
        $respondidoEn = $respuesta === null ? null : $inicio->copy()->addMinutes($respuesta[1]);

        // El número lo asigna una secuencia que arranca en 1001: acá se fija el del prototipo.
        $ticket = (new Ticket)->forceFill([
            'numero' => $numero,
            'taller_id' => $taller->getKey(),
            'autor_id' => $autor->getKey(),
            'asunto' => $asunto,
            'tema' => $tema,
            'pantalla_origen' => 'ayuda',
            'estado' => $estado,
            'prioridad' => $prioridad,
            'canal' => $canal,
            'asignado_a_id' => $atiende === null ? null : Usuario::query()->where('correo', $atiende)->value('id'),
            'primera_respuesta_at' => $respondidoEn,
            'resuelto_at' => $estado === EstadoDeTicket::Resuelto ? $respondidoEn : null,
            'created_at' => $inicio,
            'updated_at' => $respondidoEn ?? $inicio,
        ]);
        $ticket->save();

        foreach ($hilo as [$origen, $minutos, $texto]) {
            (new MensajeTicket)->forceFill([
                'taller_id' => $taller->getKey(),
                'ticket_id' => $ticket->getKey(),
                'origen' => $origen,
                'autor_id' => $origen === OrigenDeMensaje::Taller
                    ? $autor->getKey()
                    : Usuario::query()->where('correo', $atiende)->value('id'),
                'texto' => $texto,
                'created_at' => $inicio->copy()->addMinutes($minutos),
            ])->save();
        }
    }
}
