<?php

namespace App\Notifications\Soporte;

use App\Models\Seguridad\Usuario;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo a quien escribió a soporte cuando el equipo de Crokis le contesta.
 * El texto es el de la plantilla de correo `soporte`: «Respondimos tu consulta
 * #{ticket}». Va en el momento, como los demás correos de la aplicación.
 */
final class RespuestaDeSoporte extends Notification
{
    public function __construct(
        private readonly int $numero,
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
        return (new MailMessage)
            ->subject("Respondimos tu consulta #{$this->numero}")
            ->greeting("Hola {$usuario->primerNombre()},")
            ->line("Respondimos tu consulta #{$this->numero}. Podés seguir la conversación desde tu panel.")
            ->action('Abrir Ayuda', route('taller.ayuda'));
    }
}
