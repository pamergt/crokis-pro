<?php

namespace App\Notifications\Soporte;

use App\Models\Seguridad\Usuario;
use App\Services\Comunicacion\CorreoRegistrado;
use App\Services\Comunicacion\PlantillasDeCorreo;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo a quien escribió a soporte cuando el equipo de Crokis le contesta. El
 * texto sale de la plantilla `soporte` (Configuración → Correos: «Respondimos
 * tu consulta #{ticket}»); sin plantilla activa, el de siempre. Va en el
 * momento, como los demás correos de la aplicación.
 */
final class RespuestaDeSoporte extends Notification implements CorreoRegistrado
{
    public function __construct(
        private readonly int $numero,
        private readonly int $tallerId,
        private readonly string $respuesta,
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
        $plantillas = app(PlantillasDeCorreo::class);
        $mensaje = $plantillas->conRemitente(new MailMessage)->greeting("Hola {$usuario->primerNombre()},");

        $conPlantilla = $plantillas->aplicar($mensaje, 'soporte', [
            'nombre' => $usuario->primerNombre(),
            'ticket' => $this->numero,
            'respuesta' => $this->respuesta,
        ]);

        if (! $conPlantilla) {
            $mensaje
                ->subject("Respondimos tu consulta #{$this->numero}")
                ->line("Respondimos tu consulta #{$this->numero}. Podés seguir la conversación desde tu panel.");
        }

        return $mensaje->action('Abrir Ayuda', route('taller.ayuda'));
    }

    public function claveDeCorreo(): string
    {
        return 'soporte';
    }

    public function tallerDeCorreo(): ?int
    {
        return $this->tallerId;
    }
}
