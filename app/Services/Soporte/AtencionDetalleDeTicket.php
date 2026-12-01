<?php

namespace App\Services\Soporte;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Enums\OrigenDeMensaje;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\Ticket;
use App\Models\Ventas\Pedido;
use Illuminate\Support\Carbon;

/**
 * Todo lo que la pantalla de un ticket lee, ya resuelto para dibujarlo: el
 * hilo, la ficha del taller y sus otros tickets. Solo consulta; quien llama
 * ya comprobó `admin.soporte.ver` y trabaja en ámbito de plataforma.
 */
final class AtencionDetalleDeTicket
{
    /** Cuántos otros tickets del taller se listan. */
    private const OTROS = 5;

    /**
     * @return array{
     *     ticket: Ticket,
     *     abierto: string,
     *     linea: string,
     *     autor: string,
     *     conteo: string,
     *     mensajes: list<array{esDelTaller: bool, autor: string, iniciales: string, hora: string, texto: string}>,
     *     taller: array{nombre: string, iniciales: string, ubicacion: string|null, datos: list<array{etiqueta: string, valor: string, aviso: bool}>},
     *     otros: list<Ticket>
     * }
     */
    public function ver(string $uuid): array
    {
        $ticket = Ticket::query()
            ->with([
                'taller' => fn ($taller) => $taller->withTrashed(),
                'autor', 'asignadoA', 'mensajes.autor',
            ])
            ->where('uuid', $uuid)
            ->firstOrFail();

        $taller = $ticket->taller;
        $autor = $ticket->autor?->nombre ?? 'Persona del taller';
        $abierto = BandejaFechas::relativa($ticket->created_at);

        return [
            'ticket' => $ticket,
            'abierto' => $abierto,
            'linea' => "{$taller->nombre} · {$autor} · ".BandejaFechas::abierto($ticket->created_at),
            'autor' => $autor,
            'conteo' => $ticket->mensajes->count().($ticket->mensajes->count() === 1 ? ' mensaje' : ' mensajes'),
            'mensajes' => $ticket->mensajes->map(fn (MensajeTicket $mensaje): array => $this->mensaje($mensaje, $autor))->all(),
            'taller' => $this->ficha($taller),
            'otros' => $this->otros($ticket),
        ];
    }

    /**
     * @return array{esDelTaller: bool, autor: string, iniciales: string, hora: string, texto: string}
     */
    private function mensaje(MensajeTicket $mensaje, string $autorDelTicket): array
    {
        $nombre = $mensaje->autor?->nombre
            ?? ($mensaje->origen === OrigenDeMensaje::Taller ? $autorDelTicket : 'Equipo de Crokis');

        return [
            'esDelTaller' => $mensaje->esDelTaller(),
            'autor' => $nombre,
            'iniciales' => Usuario::inicialesDe($nombre),
            'hora' => BandejaFechas::conHora($mensaje->created_at),
            'texto' => $mensaje->texto,
        ];
    }

    /**
     * @return array{nombre: string, iniciales: string, ubicacion: string|null, datos: list<array{etiqueta: string, valor: string, aviso: bool}>}
     */
    private function ficha(Taller $taller): array
    {
        $usuarios = Membresia::query()
            ->where('taller_id', $taller->getKey())
            ->where('estado', '!=', EstadoMembresia::Desactivado)
            ->count();

        return [
            'nombre' => $taller->nombre,
            'iniciales' => $taller->iniciales(),
            'ubicacion' => implode(' · ', array_filter([$taller->departamento, $taller->municipio_zona])) ?: null,
            'datos' => [
                ['etiqueta' => 'Estado del taller', 'valor' => $taller->estado->etiqueta(), 'aviso' => $taller->estado !== EstadoTaller::Activo],
                ['etiqueta' => 'Plan', 'valor' => $this->plan($taller), 'aviso' => false],
                ['etiqueta' => 'Usuarios', 'valor' => (string) $usuarios, 'aviso' => false],
                ['etiqueta' => 'Uso', 'valor' => $this->uso($taller), 'aviso' => false],
            ],
        ];
    }

    private function plan(Taller $taller): string
    {
        $suscripcion = Suscripcion::query()
            ->with('plan')
            ->where('taller_id', $taller->getKey())
            ->where('vigente', true)
            ->first();

        if ($suscripcion === null) {
            return 'Sin plan';
        }

        $nombre = $suscripcion->plan->clave === Plan::CLAVE_GRATIS ? 'Plan gratis' : $suscripcion->plan->nombre;

        return $suscripcion->ciclo === 'prueba' ? "{$nombre} (prueba 30 días)" : $nombre;
    }

    private function uso(Taller $taller): string
    {
        if ($taller->estado === EstadoTaller::Pendiente) {
            return 'Sin ingresar';
        }

        $pedidos = Pedido::query()
            ->where('taller_id', $taller->getKey())
            ->where('created_at', '>=', Carbon::now()->startOfMonth())
            ->count();

        return $pedidos.($pedidos === 1 ? ' pedido' : ' pedidos').' este mes';
    }

    /**
     * Otros tickets del mismo taller, los más nuevos primero.
     *
     * @return list<Ticket>
     */
    private function otros(Ticket $ticket): array
    {
        return Ticket::query()
            ->where('taller_id', $ticket->taller_id)
            ->whereKeyNot($ticket->getKey())
            ->recientes()
            ->limit(self::OTROS)
            ->get()
            ->all();
    }
}
