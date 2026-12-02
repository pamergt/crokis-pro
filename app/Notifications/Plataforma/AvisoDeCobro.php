<?php

namespace App\Notifications\Plataforma;

use App\Models\Seguridad\Usuario;
use App\Services\Comunicacion\CorreoRegistrado;
use App\Services\Comunicacion\PlantillasDeCorreo;
use App\Services\Plataforma\Planes\InstruccionesDePago;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo al Dueño de un taller por el cobro de su suscripción: que se acerca la
 * renovación, que ya está la factura, que el pago venció o que Crokis lo confirmó.
 * Dice lo mismo que el aviso de la campana (`AvisosDePlan`); los dos avisos que piden
 * pagar (la factura y el pago vencido) además traen las instrucciones de pago que
 * Crokis escribió en Configuración → General, o, si todavía no hay, el consejo de
 * pedirlas desde Ayuda. No tiene plantilla en
 * Configuración → Correos ni preferencia en Mi cuenta: son avisos de sistema. Va
 * en el momento, como los demás correos.
 */
final class AvisoDeCobro extends Notification implements CorreoRegistrado
{
    /**
     * Tipo de aviso de la campana → [asunto, línea final, línea final cuando ya hay instrucciones de pago].
     * La línea final con instrucciones es la que va después de ellas; sin ella, el correo cierra igual.
     */
    private const TEXTOS = [
        'plan.renovacion_proxima' => ['Tu plan se renueva pronto', null, null],
        'plan.factura_generada' => [
            'Tenés una factura pendiente de pago',
            'Pedí los datos para pagar desde Ayuda: Crokis confirma tu pago y deja tu suscripción al día.',
            'Cuando pagues, Crokis confirma tu pago y deja tu suscripción al día.',
        ],
        'plan.pago_vencido' => [
            'Tu pago está vencido',
            'Pedí los datos para pagar desde Ayuda. Mientras tanto, podés seguir consultando tu taller.',
            'Mientras tanto, podés seguir consultando tu taller.',
        ],
        'plan.pago_confirmado' => ['Recibimos tu pago', null, null],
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
        [$asunto, $cierre, $cierreConInstrucciones] = self::TEXTOS[$this->tipo] ?? ['Tu suscripción a Crokis Pro', null, null];

        $mensaje = $plantillas->conRemitente(new MailMessage)
            ->subject($asunto)
            ->greeting("Hola {$usuario->primerNombre()},")
            ->line($plantillas->reemplazarEnCorreo('{texto}', ['texto' => $this->texto]));

        $lineas = $cierreConInstrucciones === null ? [] : app(InstruccionesDePago::class)->lineas();

        if ($lineas !== []) {
            $mensaje->line('Cómo pagar:');

            // Un párrafo por línea, como en las plantillas de Correos; el texto va escapado.
            foreach ($lineas as $linea) {
                $mensaje->line($plantillas->reemplazarEnCorreo('{texto}', ['texto' => $linea]));
            }

            $cierre = $cierreConInstrucciones;
        }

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
