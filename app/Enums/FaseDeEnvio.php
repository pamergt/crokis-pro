<?php

namespace App\Enums;

/**
 * Las siete fases manuales de un envío a domicilio, en el orden del tablero
 * de Entregas. No hay integración con transportistas: la persona mueve el
 * envío a la fase en que va el paquete.
 */
enum FaseDeEnvio: string
{
    case PorEmpacar = 'por_empacar';
    case Empacado = 'empacado';
    case GuiaGenerada = 'guia_generada';
    case Recolectado = 'recolectado';
    case EnTransito = 'en_transito';
    case Entregado = 'entregado';
    case Devuelto = 'devuelto';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PorEmpacar => 'Por empacar',
            self::Empacado => 'Empacado',
            self::GuiaGenerada => 'Guía generada',
            self::Recolectado => 'Recolectado',
            self::EnTransito => 'En tránsito',
            self::Entregado => 'Entregado',
            self::Devuelto => 'Devuelto o rechazado',
        };
    }

    /**
     * Fondo, texto y punto de la fase, con los colores del diseño.
     *
     * Los tonos de acento van como variables CSS (`var(--color-primario…)`), no como hexadecimal, para que
     * sigan el color de marca del taller; los semánticos (ámbar, verde, coral) quedan fijos.
     *
     * @return array{bg: string, fg: string, punto: string}
     */
    public function colores(): array
    {
        return match ($this) {
            self::PorEmpacar => ['bg' => '#EEF3F3', 'fg' => '#3F5B60', 'punto' => '#8FA3A6'],
            self::Empacado, self::GuiaGenerada => ['bg' => 'var(--color-primario-suave)', 'fg' => 'var(--color-primario-fuerte)', 'punto' => 'var(--color-primario)'],
            self::Recolectado, self::EnTransito => ['bg' => '#FEF7EA', 'fg' => '#A5690A', 'punto' => '#F3A712'],
            self::Entregado => ['bg' => '#EEF9F3', 'fg' => '#1F7A50', 'punto' => '#2E9E6B'],
            self::Devuelto => ['bg' => '#FFF0EC', 'fg' => '#C4462A', 'punto' => '#FF5A3C'],
        };
    }

    /**
     * Lo que dice la columna cuando no tiene envíos.
     */
    public function textoVacio(): string
    {
        return match ($this) {
            self::PorEmpacar => 'Nada esperando empaque',
            self::Empacado => 'Nada empacado todavía',
            self::GuiaGenerada => 'Sin guías pendientes',
            self::Recolectado => 'Nada recolectado hoy',
            self::EnTransito => 'Nada en camino',
            self::Entregado => 'Sin entregas esta semana',
            self::Devuelto => 'Ninguna devolución',
        };
    }

    /**
     * Posición en el flujo (0 = Por empacar).
     */
    public function orden(): int
    {
        return array_search($this, self::cases(), true);
    }

    /**
     * «Entregado» y «Devuelto o rechazado» cierran el envío.
     */
    public function estaCerrada(): bool
    {
        return in_array($this, self::cerradas(), true);
    }

    /**
     * Un envío nacional necesita su número de guía desde «Guía generada».
     */
    public function exigeGuiaEnNacional(): bool
    {
        return $this->orden() >= self::GuiaGenerada->orden();
    }

    /**
     * Todavía en el taller: «Por salir del taller».
     *
     * @return list<self>
     */
    public static function porSalir(): array
    {
        return [self::PorEmpacar, self::Empacado, self::GuiaGenerada];
    }

    /**
     * Ya salió con el transportista: «En camino».
     *
     * @return list<self>
     */
    public static function enCamino(): array
    {
        return [self::Recolectado, self::EnTransito];
    }

    /**
     * @return list<self>
     */
    public static function cerradas(): array
    {
        return [self::Entregado, self::Devuelto];
    }

    /**
     * Valores guardados de las fases cerradas, para las consultas.
     *
     * @return list<string>
     */
    public static function valoresCerrados(): array
    {
        return array_map(static fn (self $fase): string => $fase->value, self::cerradas());
    }
}
