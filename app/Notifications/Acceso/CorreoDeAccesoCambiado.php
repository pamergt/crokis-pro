<?php

namespace App\Notifications\Acceso;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Va al buzón ANTERIOR: si el cambio no lo hizo su dueño, se entera.
 */
final class CorreoDeAccesoCambiado extends Notification
{
    public function __construct(
        private readonly string $nombre,
        private readonly string $correoNuevo,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $destino): array
    {
        return ['mail'];
    }

    public function toMail(object $destino): MailMessage
    {
        return (new MailMessage)
            ->subject('Cambió el correo de tu cuenta de Crokis Pro')
            ->greeting("Hola {$this->nombre},")
            ->line("Tu cuenta ahora se usa con {$this->correoNuevo}. Este correo ya no sirve para entrar.")
            ->line('Si no fuiste vos, escribinos cuanto antes a '.config('crokis.soporte.correo').'.');
    }
}
