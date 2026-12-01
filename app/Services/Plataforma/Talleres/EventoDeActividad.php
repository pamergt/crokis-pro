<?php

namespace App\Services\Plataforma\Talleres;

/**
 * Una entrada de la actividad reciente de un taller, tomada de la bitácora.
 */
final readonly class EventoDeActividad
{
    /**
     * @param  string  $tipo  clave del ícono y los colores (ver tipoDe())
     */
    public function __construct(
        public string $texto,
        public string $meta,
        public string $tipo,
    ) {}

    /**
     * Qué ícono lleva un evento de la bitácora.
     */
    public static function tipoDe(string $evento): string
    {
        return match (true) {
            $evento === 'taller.creado' => 'talleres',
            $evento === 'taller.suspendido' => 'pausa',
            $evento === 'taller.plan_cambiado' => 'plan',
            in_array($evento, ['taller.enlace_reenviado', 'usuario.invitacion_reenviada'], true) => 'sobre',
            in_array($evento, ['usuario.activado', 'usuario.se_unio'], true) => 'check',
            str_starts_with($evento, 'usuario.') => 'usuarios',
            str_starts_with($evento, 'impersonacion.') => 'ojo',
            str_starts_with($evento, 'pedido.') => 'pedido',
            str_starts_with($evento, 'ticket.'), str_starts_with($evento, 'soporte.') => 'ticket',
            default => 'check',
        };
    }
}
