<?php

namespace App\Notifications\Acceso;

use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Usuario;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Enlace de activación: al dueño de un taller nuevo, a un empleado
 * invitado o a alguien del equipo interno.
 */
final class InvitacionEnviada extends Notification
{
    public function __construct(
        private readonly Invitacion $invitacion,
        private readonly string $token,
    ) {}

    /**
     * @return list<string>
     */
    public function via(Usuario $usuario): array
    {
        return ['mail'];
    }

    public function toMail(Usuario $usuario): MailMessage
    {
        $enlace = route('acceso.invitacion', ['token' => $this->token]);
        $dias = (int) config('crokis.acceso.invitacion.dias_vigencia');
        $taller = $this->invitacion->taller;
        $invitador = $this->invitacion->invitadoPor;
        $mensaje = new MailMessage;

        if ($taller === null) {
            return $mensaje
                ->subject('Te invitaron al equipo de Crokis Pro')
                ->greeting("Hola {$usuario->primerNombre()},")
                ->line("Te invitaron al panel de administración de Crokis Pro con el rol de {$this->invitacion->rol->nombre}.")
                ->action('Activar mi cuenta', $enlace)
                ->line("El enlace vence en {$dias} días.");
        }

        if ($invitador === null || $invitador->esInterno()) {
            return $mensaje
                ->subject("Activá tu cuenta de {$taller->nombre} en Crokis Pro")
                ->greeting("Hola {$usuario->primerNombre()},")
                ->line("Ya creamos el taller {$taller->nombre} en Crokis Pro.")
                ->action('Activar mi cuenta', $enlace)
                ->line("Entrá al enlace para definir tu contraseña y terminar de configurar tu taller. El enlace vence en {$dias} días.");
        }

        return $mensaje
            ->subject("{$invitador->primerNombre()} te invitó a {$taller->nombre}")
            ->greeting('Hola,')
            ->line("{$invitador->nombre} te invitó a trabajar en {$taller->nombre} con el rol de {$this->invitacion->rol->nombre}.")
            ->action('Activar mi cuenta', $enlace)
            ->line("Entrá al enlace para definir tu contraseña. Vence en {$dias} días.");
    }
}
