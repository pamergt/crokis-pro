<?php

namespace App\Enums;

/**
 * De qué trata una novedad de «Actividad reciente» del dashboard del panel
 * admin: lo que pasó con un taller, con su cuenta o con un ticket.
 */
enum TipoDeNovedad: string
{
    case Taller = 'taller';
    case Cuenta = 'cuenta';
    case Ticket = 'ticket';

    /** Nombre del filtro que agrupa las novedades de este tipo. */
    public function etiqueta(): string
    {
        return match ($this) {
            self::Taller => 'Talleres',
            self::Cuenta => 'Cuentas',
            self::Ticket => 'Tickets',
        };
    }

    /** Ícono de `config/iconos.php` y tono de su caja. */
    public function icono(): string
    {
        return match ($this) {
            self::Taller => 'talleres',
            self::Cuenta => 'check',
            self::Ticket => 'ticket',
        };
    }

    public function tono(): TonoDelPanel
    {
        return match ($this) {
            self::Taller => TonoDelPanel::Primario,
            self::Cuenta => TonoDelPanel::Exito,
            self::Ticket => TonoDelPanel::Ambar,
        };
    }
}
