<?php

namespace App\Listeners;

use App\Notifications\Plataforma\CorreoDePrueba;
use App\Services\Comunicacion\CorreoRegistrado;
use App\Services\Comunicacion\PlantillasDeCorreo;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Cada correo de una notificación `CorreoRegistrado` que sale de verdad deja su
 * fila en `comunicacion.envios_correo`, con la que se cuentan los envíos de
 * cada plantilla en Configuración → Correos. Laravel la descubre sola.
 */
final class RegistrarEnvioDeCorreo
{
    public function __construct(private readonly PlantillasDeCorreo $plantillas) {}

    public function handle(NotificationSent $evento): void
    {
        $aviso = $evento->notification;
        $destinatario = $evento->notifiable->routeNotificationFor('mail', $aviso);

        if ($evento->channel !== 'mail' || ! $aviso instanceof CorreoRegistrado || ! is_string($destinatario)) {
            return;
        }

        $this->plantillas->registrarEnvio(
            $aviso->claveDeCorreo(),
            $destinatario,
            $aviso->tallerDeCorreo(),
            prueba: $aviso instanceof CorreoDePrueba,
        );
    }
}
