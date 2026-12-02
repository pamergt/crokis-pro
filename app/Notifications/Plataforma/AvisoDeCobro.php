<?php

namespace App\Notifications\Plataforma;

use App\Models\Seguridad\Usuario;
use App\Services\Comunicacion\CorreoRegistrado;
use App\Services\Comunicacion\PlantillasDeCorreo;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo al Dueño de un taller por el cobro de su suscripción: que se acerca la
 * renovación, que ya está la factura, que el pago venció o que Crokis lo confirmó.
 * Dice lo mismo que el aviso de la campana (`AvisosDePlan`). No tiene plantilla en
 * Configuración → Correos ni preferencia en Mi cuenta: son avisos de sistema. Va
 * en el momento, como los demás correos.
 */
final class AvisoDeCobro extends Notification implements CorreoRegistrado
{
    /** Tipo de aviso de la campana → [asunto, línea final]. */
    private const TEXTOS = [
        'plan.renovacion_proxima' => ['Tu plan se renueva pronto', null],
        'plan.factura_generada' => ['Tenés una factura pendiente de pago', 'Pedí los datos para pagar desde Ayuda: Crokis confirma tu pago y deja tu suscripción al día.'],
        'plan.pago_vencido' => ['Tu pago está vencido', 'Pedí los datos para pagar desde Ayuda. Mientras tanto, podés seguir consultando tu taller.'],
        'plan.pago_confirmado' => ['Recibimos tu pago', null],
    ];

    public function __construct(
        private readonly string $tipo,
        private readonly int $tallerId,
        private readonly string $texto,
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
        [$asunto, $cierre] = self::TEXTOS[$this->tipo] ?? ['Tu suscripción a Crokis Pro', null];

        $mensaje = $plantillas->conRemitente(new MailMessage)
            ->subject($asunto)
            ->greeting("Hola {$usuario->primerNombre()},")
            ->line($plantillas->reemplazarEnCorreo('{texto}', ['texto' => $this->texto]));

        if ($cierre !== null) {
            $mensaje->line($cierre);
        }

        return $mensaje->action('Ver mi plan', route('taller.configuracion', ['seccion' => 'plan']));
    }

    public function claveDeCorreo(): string
    {
        return str_replace('.', '_', $this->tipo);
    }

    public function tallerDeCorreo(): ?int
    {
        return $this->tallerId;
    }
}
