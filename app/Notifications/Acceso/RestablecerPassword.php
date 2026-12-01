<?php

namespace App\Notifications\Acceso;

use App\Models\Seguridad\Usuario;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class RestablecerPassword extends Notification
{
    public function __construct(private readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(Usuario $usuario): array
    {
        return ['mail'];
    }

    public function toMail(Usuario $usuario): MailMessage
    {
        $enlace = route('acceso.restablecer', ['token' => $this->token, 'correo' => $usuario->correo]);
        $horas = (int) (config('auth.passwords.usuarios.expire') / 60);

        return (new MailMessage)
            ->subject('Restablecé tu contraseña de Crokis Pro')
            ->greeting("Hola {$usuario->primerNombre()},")
            ->line('Recibimos una solicitud para cambiar tu contraseña.')
            ->action('Crear contraseña nueva', $enlace)
            ->line("Si fuiste vos, entrá al enlace; vence en {$horas} horas.")
            ->line('Si no fuiste vos, ignorá este correo.');
    }
}
