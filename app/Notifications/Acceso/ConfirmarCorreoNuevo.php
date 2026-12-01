<?php

namespace App\Notifications\Acceso;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Va al buzón NUEVO: solo quien lo controla puede completar el cambio.
 */
final class ConfirmarCorreoNuevo extends Notification
{
    public function __construct(
        private readonly string $nombre,
        private readonly string $token,
        private readonly int $minutos,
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
        $horas = (int) ceil($this->minutos / 60);

        return (new MailMessage)
            ->subject('Confirmá tu correo nuevo de Crokis Pro')
            ->greeting("Hola {$this->nombre},")
            ->line('Pediste usar este correo para entrar a Crokis Pro.')
            ->action('Confirmar este correo', route('acceso.correo.confirmar', $this->token))
            ->line("El enlace vence en {$horas} horas. Hasta que lo confirmés, seguís entrando con tu correo de siempre.")
            ->line('Si no fuiste vos, ignorá este mensaje: no cambia nada.');
    }
}
