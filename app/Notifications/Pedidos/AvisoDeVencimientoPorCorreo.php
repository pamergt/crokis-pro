<?php

namespace App\Notifications\Pedidos;

use App\Enums\TipoDeVencimiento;
use App\Models\Seguridad\Usuario;
use App\Services\Comunicacion\CorreoRegistrado;
use App\Services\Comunicacion\PlantillasDeCorreo;
use App\Services\Pedidos\AvisosDeVencimiento;
use App\Services\Pedidos\AvisosDeVencimientoPedido;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo de un pedido por vencer o atrasado (o de un resumen de varios). El
 * de un pedido por vencer sale de la plantilla `entrega` (Configuración →
 * Correos); sin plantilla activa, y en los de atraso y los resúmenes, que no
 * tienen plantilla, va un texto fijo. Va en el momento, como los demás correos.
 */
final class AvisoDeVencimientoPorCorreo extends Notification implements CorreoRegistrado
{
    /**
     * @param  non-empty-list<AvisosDeVencimientoPedido>  $pedidos  uno, o varios si es un resumen
     */
    public function __construct(
        private readonly TipoDeVencimiento $tipo,
        private readonly int $tallerId,
        private readonly array $pedidos,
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

        if (count($this->pedidos) === 1) {
            $pedido = $this->pedidos[0];

            return $this->deUnPedido($plantillas, $mensaje, $usuario, $pedido)
                ->action('Ver el pedido', route('taller.pedidos.detalle', $pedido->uuid));
        }

        return $this->resumen($plantillas, $mensaje)->action('Ver los pedidos', route('taller.pedidos'));
    }

    public function claveDeCorreo(): string
    {
        return $this->tipo->claveDeCorreo();
    }

    public function tallerDeCorreo(): ?int
    {
        return $this->tallerId;
    }

    private function deUnPedido(PlantillasDeCorreo $plantillas, MailMessage $mensaje, Usuario $usuario, AvisosDeVencimientoPedido $pedido): MailMessage
    {
        $variables = ['nombre' => $usuario->primerNombre(), 'pedido' => $pedido->etiqueta, 'cliente' => $pedido->cliente, 'fecha' => $pedido->fecha, 'dias' => $pedido->dias];

        if (! $this->tipo->esAtrasado() && $plantillas->aplicar($mensaje, 'entrega', $variables)) {
            return $mensaje;
        }

        if ($this->tipo->esAtrasado()) {
            return $mensaje
                ->subject($plantillas->reemplazarEnTexto('Atraso: {pedido} de {cliente}', $variables))
                ->line($plantillas->reemplazarEnCorreo('El pedido {pedido} de {cliente} venció el {fecha} y sigue sin entregarse. Lleva {dias} '.($pedido->dias === 1 ? 'día' : 'días').' de atraso. Revisalo para avisarle al cliente o reprogramar la entrega.', $variables));
        }

        return $mensaje
            ->subject($plantillas->reemplazarEnTexto('En dos días entregás {pedido}', $variables))
            ->line($plantillas->reemplazarEnCorreo('El pedido {pedido} de {cliente} se entrega el {fecha}. Revisá que esté listo.', $variables));
    }

    private function resumen(PlantillasDeCorreo $plantillas, MailMessage $mensaje): MailMessage
    {
        $cuantos = count($this->pedidos);

        $mensaje
            ->subject($this->tipo->esAtrasado() ? "Tenés {$cuantos} pedidos atrasados" : "Tenés {$cuantos} pedidos por vencer")
            ->line($this->tipo->esAtrasado()
                ? "Estos {$cuantos} pedidos ya pasaron su fecha de entrega y siguen sin entregarse:"
                : 'Estos '.$cuantos.' pedidos se entregan en '.AvisosDeVencimiento::DIAS_DE_ANTICIPACION.' días:');

        foreach ($this->pedidos as $pedido) {
            $mensaje->line($plantillas->reemplazarEnCorreo('{pedido} de {cliente}: {fecha}', ['pedido' => $pedido->etiqueta, 'cliente' => $pedido->cliente, 'fecha' => $pedido->fecha]));
        }

        return $mensaje;
    }
}
