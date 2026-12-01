<?php

namespace App\Enums;

/**
 * Cómo va un pedido de cara a su entrega: la píldora de «Próximos a
 * entregar». Se deriva del estado del pedido, de su fecha y de su mockup.
 */
enum SituacionEntrega: string
{
    case Atrasado = 'atrasado';
    case PorAprobar = 'por_aprobar';
    case EnCola = 'en_cola';
    case EnProduccion = 'en_produccion';
    case Listo = 'listo';
    case ListoParaEntregar = 'listo_para_entregar';

    /**
     * El atraso manda sobre todo lo demás; un mockup sin respuesta frena al
     * pedido que todavía no entró a producción.
     */
    public static function de(EstadoPedido $estado, bool $atrasado, bool $esperaMockup): self
    {
        if ($atrasado) {
            return self::Atrasado;
        }

        return match ($estado) {
            EstadoPedido::EnProduccion => self::EnProduccion,
            EstadoPedido::Listo => self::Listo,
            EstadoPedido::ListoParaEntregar => self::ListoParaEntregar,
            default => $esperaMockup ? self::PorAprobar : self::EnCola,
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Atrasado => 'Atrasado',
            self::PorAprobar => 'Por aprobar',
            self::EnCola => 'En cola',
            self::EnProduccion => 'En producción',
            self::Listo => 'Listo',
            self::ListoParaEntregar => 'Listo para entregar',
        };
    }

    /**
     * Etiqueta para espacios chicos (móvil).
     */
    public function etiquetaCorta(): string
    {
        return $this === self::ListoParaEntregar ? 'Listo p/ entregar' : $this->etiqueta();
    }

    /**
     * Fondo y texto de la píldora, con los colores del diseño.
     */
    public function clasesDePildora(): string
    {
        return match ($this) {
            self::Atrasado => 'bg-error-suave text-error',
            self::PorAprobar => 'bg-ambar-suave text-ambar-fuerte',
            self::EnCola => 'bg-superficie text-gris',
            self::EnProduccion => 'bg-primario-suave text-primario',
            self::Listo => 'bg-exito-suave text-exito',
            self::ListoParaEntregar => 'bg-primario-suave text-primario-fuerte',
        };
    }
}
