<?php

namespace App\Enums;

/**
 * Cómo sale un pedido a domicilio: con el mensajero del taller (entrega
 * local) o por un transportista a cualquier parte del país.
 */
enum ModoDeEnvio: string
{
    case Mensajero = 'mensajero';
    case Nacional = 'nacional';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Mensajero => 'Entrega local con mensajero propio',
            self::Nacional => 'Envío nacional con transportista',
        };
    }

    /**
     * Para espacios chicos (la tarjeta del tablero).
     */
    public function etiquetaCorta(): string
    {
        return match ($this) {
            self::Mensajero => 'Mensajero propio',
            self::Nacional => 'Envío nacional',
        };
    }

    public function pista(): string
    {
        return match ($this) {
            self::Mensajero => 'Sale con tu gente dentro de la ciudad. Registrás quién lo lleva y el costo.',
            self::Nacional => 'Va por Cargo Expreso, Forza o Guatex. Necesita número de guía.',
        };
    }

    /**
     * Fondo, texto y punto del modo, con los colores del diseño.
     *
     * El tono de acento va como variable CSS (`var(--color-primario…)`), no como hexadecimal, para que
     * siga el color de marca del taller; el semántico (coral) queda fijo.
     *
     * @return array{bg: string, fg: string, punto: string}
     */
    public function colores(): array
    {
        return match ($this) {
            self::Mensajero => ['bg' => 'var(--color-primario-suave)', 'fg' => 'var(--color-primario-fuerte)', 'punto' => 'var(--color-primario)'],
            self::Nacional => ['bg' => '#FFF0EC', 'fg' => '#C4462A', 'punto' => '#FF5A3C'],
        };
    }

    /**
     * Clave del transportista que se propone al elegir el modo.
     */
    public function claveDeTransportistaPorDefecto(): string
    {
        return match ($this) {
            self::Mensajero => 'propio',
            self::Nacional => 'cargo',
        };
    }
}
