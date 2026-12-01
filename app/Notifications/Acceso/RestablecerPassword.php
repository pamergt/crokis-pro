<?php

namespace App\Notifications\Acceso;

use App\Models\Seguridad\Usuario;
use App\Services\Comunicacion\CorreoRegistrado;
use App\Services\Comunicacion\PlantillasDeCorreo;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Enlace para crear una contraseña nueva. El texto sale de la plantilla
 * `recuperar` (Configuración → Correos); sin plantilla activa, el de siempre.
 */
final class RestablecerPassword extends Notification implements CorreoRegistrado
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
        $plantillas = app(PlantillasDeCorreo::class);
        $enlace = route('acceso.restablecer', ['token' => $this->token, 'correo' => $usuario->correo]);
        $horas = (int) (config('auth.passwords.usuarios.expire') / 60);
        $mensaje = $plantillas->conRemitente(new MailMessage)->greeting("Hola {$usuario->primerNombre()},");

        if ($plantillas->aplicar($mensaje, 'recuperar', ['nombre' => $usuario->primerNombre(), 'enlace' => $enlace])) {
            return $mensaje->action('Crear contraseña nueva', $enlace);
        }

        return $mensaje
            ->subject('Restablecé tu contraseña de Crokis Pro')
            ->line('Recibimos una solicitud para cambiar tu contraseña.')
            ->action('Crear contraseña nueva', $enlace)
            ->line("Si fuiste vos, entrá al enlace; vence en {$horas} horas.")
            ->line('Si no fuiste vos, ignorá este correo.');
    }

    public function claveDeCorreo(): string
    {
        return 'recuperar';
    }

    public function tallerDeCorreo(): ?int
    {
        return null;
    }
}
