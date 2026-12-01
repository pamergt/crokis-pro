<?php

namespace App\Enums;

/**
 * Unidad en la que se cuenta un insumo. Los valores son los que acepta la
 * columna `unidad` de `inventario.insumos` y también lo que se lee en pantalla.
 */
enum UnidadDeInsumo: string
{
    case Unidades = 'unidades';
    case Galones = 'galones';
    case Litros = 'litros';
    case Conos = 'conos';
    case Rollos = 'rollos';
    case Kilos = 'kilos';
    case Metros = 'metros';

    /** Lo que se asume al agregar un insumo. */
    public const PREDETERMINADA = self::Unidades;

    public function etiqueta(): string
    {
        return $this->value;
    }

    /**
     * Valor guardado → texto de pantalla, en el orden del selector.
     *
     * @return array<string, string>
     */
    public static function opciones(): array
    {
        $opciones = [];

        foreach (self::cases() as $unidad) {
            $opciones[$unidad->value] = $unidad->etiqueta();
        }

        return $opciones;
    }
}
