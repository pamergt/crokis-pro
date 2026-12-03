<?php

namespace App\Enums;

/**
 * Estado de un pedido, en el orden del flujo. `rechazado` cierra el pedido
 * sin entregarlo y `borrador` todavía no cuenta como pedido registrado.
 */
enum EstadoPedido: string
{
    case Borrador = 'borrador';
    case Recibido = 'recibido';
    case Aprobado = 'aprobado';
    case EnProduccion = 'en_produccion';
    case Listo = 'listo';
    case ListoParaEntregar = 'listo_para_entregar';
    case EntregadoEnTaller = 'entregado_en_taller';
    case Rechazado = 'rechazado';

    /**
     * Los seis estados del flujo, en orden: son las columnas del tablero.
     *
     * @return list<self>
     */
    public static function flujo(): array
    {
        return [self::Recibido, self::Aprobado, self::EnProduccion, self::Listo, self::ListoParaEntregar, self::EntregadoEnTaller];
    }

    /**
     * Estados de un pedido en curso: ya se registró y todavía no se cierra.
     *
     * @return list<self>
     */
    public static function enCurso(): array
    {
        return [self::Recibido, self::Aprobado, self::EnProduccion, self::Listo, self::ListoParaEntregar];
    }

    /**
     * Estados que no cuentan como pedido del taller: sin registrar o descartado.
     *
     * @return list<self>
     */
    public static function descartados(): array
    {
        return [self::Borrador, self::Rechazado];
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Recibido => 'Recibido',
            self::Aprobado => 'Cotizado / Aprobado',
            self::EnProduccion => 'En producción',
            self::Listo => 'Listo',
            self::ListoParaEntregar => 'Listo para entregar',
            self::EntregadoEnTaller => 'Entregado en taller',
            self::Rechazado => 'Rechazado',
        };
    }

    /**
     * Etiqueta para espacios chicos (móvil).
     */
    public function etiquetaCorta(): string
    {
        return match ($this) {
            self::Aprobado => 'Aprobado',
            self::ListoParaEntregar => 'Listo p/ entregar',
            self::EntregadoEnTaller => 'En taller',
            default => $this->etiqueta(),
        };
    }

    /**
     * Colores de la píldora del diseño: fondo, texto y punto.
     *
     * Los tonos de acento van como variables CSS (`var(--color-primario…)`), no como hexadecimal, para que
     * sigan el color de marca del taller; los semánticos (ámbar, verde, coral, rojo) quedan fijos.
     *
     * @return array{bg: string, fg: string, punto: string}
     */
    public function colores(): array
    {
        [$bg, $fg, $punto] = match ($this) {
            self::Borrador => ['#F4F8F8', '#667A7E', '#CFE1E3'],
            self::Recibido => ['#F4F8F8', '#667A7E', '#8FA3A6'],
            self::Aprobado => ['#FEF7EA', '#A5690A', '#F3A712'],
            self::EnProduccion => ['var(--color-primario-suave)', 'var(--color-primario)', 'var(--color-primario)'],
            self::Listo => ['#EEF9F3', '#2E9E6B', '#2E9E6B'],
            self::ListoParaEntregar => ['var(--color-primario-suave)', 'var(--color-primario-fuerte)', 'var(--color-primario)'],
            self::EntregadoEnTaller => ['#EEF9F3', '#1F7A50', '#2E9E6B'],
            self::Rechazado => ['#FDF0F0', '#E5484D', '#E5484D'],
        };

        return ['bg' => $bg, 'fg' => $fg, 'punto' => $punto];
    }
}
