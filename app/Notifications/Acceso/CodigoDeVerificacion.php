<?php

namespace App\Notifications\Acceso;

use App\Models\Seguridad\Usuario;
use App\Services\Comunicacion\CorreoRegistrado;
use App\Services\Comunicacion\PlantillasDeCorreo;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Código de la verificación en dos pasos. Se envía en el momento (no va a
 * la cola): la persona lo está esperando con la pantalla abierta.
 */
final class CodigoDeVerificacion extends Notification implements CorreoRegistrado
{
    public function __construct(
        private readonly string $codigo,
        private readonly int $minutos,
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
        return app(PlantillasDeCorreo::class)->conRemitente(new MailMessage)
            ->subject("{$this->codigo} es tu código de Crokis Pro")
            ->greeting("Hola {$usuario->primerNombre()},")
            ->line('Usá este código para terminar de iniciar sesión:')
            ->line("**{$this->codigo}**")
            ->line("Vence en {$this->minutos} minutos y sirve una sola vez.")
            ->line('Si no fuiste vos, cambiá tu contraseña: alguien más la conoce.');
    }

    public function claveDeCorreo(): string
    {
        return 'codigo';
    }

    public function tallerDeCorreo(): ?int
    {
        return null;
    }
}
