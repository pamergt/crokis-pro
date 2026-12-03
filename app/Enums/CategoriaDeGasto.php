<?php

namespace App\Enums;

/**
 * En qué se gastó: la lista cerrada de categorías de `finanzas.gastos`. El
 * orden es el del selector y el de los filtros de Finanzas.
 */
enum CategoriaDeGasto: string
{
    case Insumos = 'insumos';
    case Mantenimiento = 'mantenimiento';
    case Servicios = 'servicios';
    case Renta = 'renta';
    case Nomina = 'nomina';
    case Transporte = 'transporte';
    case Otros = 'otros';

    /** Lo que viene elegido al registrar un gasto. */
    public const PREDETERMINADA = self::Insumos;

    public function etiqueta(): string
    {
        return match ($this) {
            self::Insumos => 'Insumos',
            self::Mantenimiento => 'Mantenimiento',
            self::Servicios => 'Servicios',
            self::Renta => 'Renta',
            self::Nomina => 'Nómina',
            self::Transporte => 'Transporte',
            self::Otros => 'Otros',
        };
    }

    /**
     * Qué entra en la categoría: la pista que acompaña al selector del panel.
     */
    public function ejemplos(): string
    {
        return match ($this) {
            self::Insumos => 'Tintas, hilos, prendas en blanco, papel y demás materiales.',
            self::Mantenimiento => 'Repuestos y arreglos de máquinas y del local.',
            self::Servicios => 'Luz, agua, internet y teléfono.',
            self::Renta => 'Alquiler del local o de la bodega.',
            self::Nomina => 'Sueldos y pagos al personal.',
            self::Transporte => 'Fletes, gasolina y mensajería.',
            self::Otros => 'Lo que no entra en las otras categorías.',
        };
    }

    /**
     * Colores de la píldora y del punto del filtro: fondo, texto y punto.
     *
     * Los tonos de acento van como variables CSS (`var(--color-primario…)`), no como hexadecimal, para que
     * sigan el color de marca del taller; los semánticos (ámbar, verde, coral) quedan fijos.
     *
     * @return array{bg: string, fg: string, punto: string}
     */
    public function colores(): array
    {
        [$bg, $fg, $punto] = match ($this) {
            self::Insumos => ['var(--color-primario-suave)', 'var(--color-primario)', 'var(--color-primario)'],
            self::Mantenimiento => ['#FEF7EA', '#A5690A', '#F3A712'],
            self::Servicios => ['#EEF9F3', '#1F7A50', '#2E9E6B'],
            self::Renta => ['#FFF0EC', '#C4462A', '#FF5A3C'],
            self::Nomina => ['#EEF4F5', '#12333A', '#3F5B60'],
            self::Transporte => ['var(--color-primario-suave)', 'var(--color-primario-fuerte)', 'var(--color-primario-apagado)'],
            self::Otros => ['#F4F8F8', '#667A7E', '#8FA3A6'],
        };

        return ['bg' => $bg, 'fg' => $fg, 'punto' => $punto];
    }
}
