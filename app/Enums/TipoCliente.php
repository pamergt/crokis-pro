<?php

namespace App\Enums;

/**
 * Qué clase de cliente es, como lo clasifica el taller en su cartera.
 * Los valores son los que acepta la columna `ventas.clientes.tipo`.
 */
enum TipoCliente: string
{
    case Empresa = 'empresa';
    case Colegio = 'colegio';
    case Institucion = 'institucion';
    case Evento = 'evento';
    case Persona = 'persona';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Empresa => 'Empresa',
            self::Colegio => 'Colegio',
            self::Institucion => 'Institución',
            self::Evento => 'Evento',
            self::Persona => 'Persona individual',
        };
    }

    /**
     * Valor guardado → texto de pantalla, en el orden del selector.
     *
     * @return array<string, string>
     */
    public static function opciones(): array
    {
        $opciones = [];

        foreach (self::cases() as $tipo) {
            $opciones[$tipo->value] = $tipo->etiqueta();
        }

        return $opciones;
    }
}
