<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoMembresia;
use App\Enums\TonoNotificacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Comunicacion\Notificador;
use App\Support\Tenencia\ContextoTaller;

/**
 * Los avisos de la campana que nacen de un pedido: un pedido nuevo y un
 * mockup aprobado. Le llegan a quien mueve el flujo (permiso
 * `pedidos.cambiar_estado`) y a quien creó el pedido, nunca a quien lo
 * provocó; cada persona puede apagarlos en Mi cuenta.
 */
final class AvisosDePedidos
{
    public function __construct(
        private readonly Notificador $notificador,
        private readonly ContextoTaller $contexto,
    ) {}

    public function nuevoPedido(Pedido $pedido, Usuario $actor, string $cliente): void
    {
        $this->avisar(
            $pedido, $actor, tipo: 'pedido.nuevo', aviso: 'nuevo_pedido', tono: TonoNotificacion::Info,
            titulo: "{$actor->primerNombre()} registró el pedido {$pedido->etiquetaNumero()} de {$cliente}.",
        );
    }

    public function mockupAprobado(Pedido $pedido, Usuario $actor, string $cliente): void
    {
        $this->avisar(
            $pedido, $actor, tipo: 'pedido.mockup_aprobado', aviso: 'mockup_aprobado', tono: TonoNotificacion::Exito,
            titulo: "{$cliente} aprobó el mockup del pedido {$pedido->etiquetaNumero()}.",
        );
    }

    private function avisar(Pedido $pedido, Usuario $actor, string $tipo, string $aviso, TonoNotificacion $tono, string $titulo): void
    {
        $taller = $this->contexto->taller() ?? throw new \LogicException('Avisar de un pedido necesita un taller en el contexto.');

        $destinatarios = $taller->membresias()
            ->with(['usuario', 'rol'])
            ->where('estado', EstadoMembresia::Activo)
            ->get()
            ->filter(fn ($membresia): bool => $membresia->usuario_id === $pedido->creado_por_id || $membresia->rol->permite('pedidos.cambiar_estado'))
            ->pluck('usuario')
            ->unique('id')
            ->reject(fn (Usuario $usuario): bool => $usuario->is($actor));

        foreach ($destinatarios as $usuario) {
            $this->notificador->avisar(
                $usuario, tipo: $tipo, titulo: $titulo, tono: $tono, tallerId: $taller->getKey(),
                url: route('taller.pedidos.detalle', $pedido), datos: ['pedido' => $pedido->uuid], aviso: $aviso,
            );
        }
    }
}
