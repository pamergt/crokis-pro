<?php

namespace App\Enums;

/**
 * Categoría de un insumo del inventario. Los valores son los que acepta la
 * columna `categoria` de `inventario.insumos`; el orden es el del selector.
 */
enum CategoriaDeInsumo: string
{
    case Prendas = 'prendas';
    case Tintas = 'tintas';
    case Hilos = 'hilos';
    case FilmsTransfers = 'films_transfers';
    case Vinil = 'vinil';
    case Consumibles = 'consumibles';
    case Papel = 'papel';

    /** Lo que se asume al agregar un insumo. */
    public const PREDETERMINADA = self::Prendas;

    public function etiqueta(): string
    {
        return match ($this) {
            self::Prendas => 'Prendas',
            self::Tintas => 'Tintas',
            self::Hilos => 'Hilos',
            self::FilmsTransfers => 'Films y transfers',
            self::Vinil => 'Vinil',
            self::Consumibles => 'Consumibles',
            self::Papel => 'Papel y cartulina',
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

        foreach (self::cases() as $categoria) {
            $opciones[$categoria->value] = $categoria->etiqueta();
        }

        return $opciones;
    }

    /**
     * Posición en el selector: así se ordena la lista de insumos.
     */
    public function orden(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
