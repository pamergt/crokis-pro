<?php

namespace App\Enums;

/**
 * Tipo de producto de un servicio del catálogo. Define si lleva tallas y
 * cuáles: cambiar el tipo descarta las tallas que ya no existen en el nuevo.
 */
enum TipoProducto: string
{
    case Playera = 'playera';
    case Polo = 'polo';
    case Sudadero = 'sudadero';
    case Overol = 'overol';
    case Gorra = 'gorra';
    case Delantal = 'delantal';
    case BolsaManta = 'bolsa_manta';
    case Toalla = 'toalla';
    case Taza = 'taza';
    case Llavero = 'llavero';
    case Impreso = 'impreso';
    case Otro = 'otro';

    /** Tallas de prenda (playera, polo y sudadero). */
    private const TALLAS_DE_PRENDA = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];

    /** Técnicas de imprenta: sus servicios son impresos, no prendas. */
    private const TECNICAS_GRAFICAS = ['offset', 'digital', 'gran_formato', 'acabados'];

    /**
     * El tipo que conviene al crear un servicio de esa técnica: material impreso para las de imprenta, o
     * nulo si la técnica no dice nada (el tipo lo elige la persona).
     */
    public static function sugeridoPara(?string $claveDeTecnica): ?self
    {
        return in_array($claveDeTecnica, self::TECNICAS_GRAFICAS, true) ? self::Impreso : null;
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Playera => 'Playera',
            self::Polo => 'Polo',
            self::Sudadero => 'Sudadero',
            self::Overol => 'Overol',
            self::Gorra => 'Gorra',
            self::Delantal => 'Delantal',
            self::BolsaManta => 'Bolsa de manta',
            self::Toalla => 'Toalla',
            self::Taza => 'Taza',
            self::Llavero => 'Llavero',
            self::Impreso => 'Material impreso',
            self::Otro => 'Otro producto',
        };
    }

    /**
     * Tallas que ofrece el tipo; vacío si el producto no lleva tallas.
     *
     * @return list<string>
     */
    public function tallas(): array
    {
        return match ($this) {
            self::Playera, self::Polo, self::Sudadero => self::TALLAS_DE_PRENDA,
            self::Overol => ['28', '30', '32', '34', '36', '38', '40'],
            self::Gorra => ['Ajustable', 'Talla única', 'S/M', 'L/XL'],
            default => [],
        };
    }

    public function llevaTallas(): bool
    {
        return $this->tallas() !== [];
    }

    /**
     * Título del bloque de tallas, o nulo si el tipo no lleva tallas.
     */
    public function etiquetaDeTallas(): ?string
    {
        return match ($this) {
            self::Playera, self::Polo, self::Sudadero => 'Tallas disponibles',
            self::Overol => 'Tallas de overol',
            self::Gorra => 'Tallas de gorra',
            default => null,
        };
    }
}
