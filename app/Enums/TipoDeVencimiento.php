<?php

namespace App\Enums;

/**
 * Las dos cosas de las que avisa el paso del tiempo sobre un pedido
 * (`crokis:avisar-vencimientos`): que está por vencer o que ya se atrasó.
 */
enum TipoDeVencimiento: string
{
    case PorVencer = 'por_vencer';
    case Atrasado = 'atrasado';

    /**
     * El aviso de «Mi cuenta» que la persona enciende o apaga (config/avisos.php). Por vencer y atrasado
     * comparten el de «Pedido próximo a vencer»: la pantalla de preferencias se queda como la del diseño.
     */
    public function aviso(): string
    {
        return 'pedido_proximo_a_vencer';
    }

    /** El `tipo` de la fila en la campana. */
    public function tipoDeNotificacion(): string
    {
        return 'pedido.'.$this->value;
    }

    public function tono(): TonoNotificacion
    {
        return match ($this) {
            self::PorVencer => TonoNotificacion::Aviso,
            self::Atrasado => TonoNotificacion::Alerta,
        };
    }

    /** Clave con la que el correo queda en el registro de envíos; `entrega` es la de su plantilla. */
    public function claveDeCorreo(): string
    {
        return match ($this) {
            self::PorVencer => 'entrega',
            self::Atrasado => 'pedido_atrasado',
        };
    }

    public function esAtrasado(): bool
    {
        return $this === self::Atrasado;
    }
}
