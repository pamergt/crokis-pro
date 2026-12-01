<?php

namespace App\Notifications\Acceso;

use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Usuario;
use App\Services\Comunicacion\CorreoRegistrado;
use App\Services\Comunicacion\PlantillasDeCorreo;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Enlace de activación: al dueño de un taller nuevo, a un empleado
 * invitado o a alguien del equipo interno.
 *
 * El texto de las dos primeras sale de las plantillas `activacion` e
 * `invitacion` (Configuración → Correos); sin plantilla activa, el de siempre.
 */
final class InvitacionEnviada extends Notification implements CorreoRegistrado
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
        $plantillas = app(PlantillasDeCorreo::class);
        $enlace = route('acceso.invitacion', ['token' => $this->token]);
        $dias = (int) config('crokis.acceso.invitacion.dias_vigencia');
        $taller = $this->invitacion->taller;
        $invitador = $this->invitacion->invitadoPor;
        $mensaje = $plantillas->conRemitente(new MailMessage);

        if ($taller === null) {
            return $mensaje
                ->subject('Te invitaron al equipo de Crokis Pro')
                ->greeting("Hola {$usuario->primerNombre()},")
                ->line("Te invitaron al panel de administración de Crokis Pro con el rol de {$this->invitacion->rol->nombre}.")
                ->action('Activar mi cuenta', $enlace)
                ->line("El enlace vence en {$dias} días.");
        }

        if ($invitador === null || $invitador->esInterno()) {
            $mensaje->greeting("Hola {$usuario->primerNombre()},");

            if ($plantillas->aplicar($mensaje, 'activacion', ['nombre' => $usuario->primerNombre(), 'taller' => $taller->nombre, 'enlace' => $enlace])) {
                return $mensaje->action('Activar mi cuenta', $enlace);
            }

            return $mensaje
                ->subject("Activá tu cuenta de {$taller->nombre} en Crokis Pro")
                ->line("Ya creamos el taller {$taller->nombre} en Crokis Pro.")
                ->action('Activar mi cuenta', $enlace)
                ->line("Entrá al enlace para definir tu contraseña y terminar de configurar tu taller. El enlace vence en {$dias} días.");
        }

        $mensaje->greeting('Hola,');
        $variables = ['invitador' => $invitador->primerNombre(), 'taller' => $taller->nombre, 'rol' => $this->invitacion->rol->nombre, 'enlace' => $enlace];

        if ($plantillas->aplicar($mensaje, 'invitacion', $variables)) {
            return $mensaje->action('Activar mi cuenta', $enlace);
        }

        return $mensaje
            ->subject("{$invitador->primerNombre()} te invitó a {$taller->nombre}")
            ->line("{$invitador->nombre} te invitó a trabajar en {$taller->nombre} con el rol de {$this->invitacion->rol->nombre}.")
            ->action('Activar mi cuenta', $enlace)
            ->line("Entrá al enlace para definir tu contraseña. Vence en {$dias} días.");
    }

    public function claveDeCorreo(): string
    {
        $invitador = $this->invitacion->invitadoPor;

        return match (true) {
            $this->invitacion->taller === null => 'invitacion_interna',
            $invitador === null || $invitador->esInterno() => 'activacion',
            default => 'invitacion',
        };
    }

    public function tallerDeCorreo(): ?int
    {
        return $this->invitacion->taller_id;
    }
}
