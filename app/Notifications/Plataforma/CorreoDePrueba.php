<?php

namespace App\Notifications\Plataforma;

use App\Models\Seguridad\Usuario;
use App\Services\Comunicacion\CorreoRegistrado;
use App\Services\Comunicacion\PlantillasDeCorreo;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * «Enviar prueba» de Configuración → Correos: la plantilla con datos de
 * ejemplo, para que el equipo vea cómo le llega a la gente. Asunto y cuerpo
 * llegan ya armados (con las variables puestas).
 */
final class CorreoDePrueba extends Notification implements CorreoRegistrado
{
    public function __construct(
        private readonly string $clave,
        private readonly string $asunto,
        private readonly string $cuerpo,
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
        $mensaje = app(PlantillasDeCorreo::class)->conRemitente(new MailMessage);

        $mensaje->subject("[Prueba] {$this->asunto}")
            ->greeting('Correo de prueba')
            ->line('Así le llega este correo a la gente. Los datos son de ejemplo.');

        foreach (preg_split('/\R+/', trim($this->cuerpo)) ?: [] as $parrafo) {
            $mensaje->line($parrafo);
        }

        return $mensaje;
    }

    public function claveDeCorreo(): string
    {
        return $this->clave;
    }

    public function tallerDeCorreo(): ?int
    {
        return null;
    }
}
