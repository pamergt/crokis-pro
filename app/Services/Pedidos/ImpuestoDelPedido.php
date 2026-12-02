<?php

namespace App\Services\Pedidos;

use App\Models\Plataforma\Taller;
use InvalidArgumentException;

/**
 * El IVA y el redondeo de un pedido según las preferencias del taller
 * (Configuración → Preferencias). Es el único lugar donde se calculan: la
 * pantalla Crear pedido, el cajón «Nuevo pedido» de un cliente y
 * `RegistradorDePedidos` llaman acá, así lo que se muestra es lo que se registra.
 *
 *  - `incluido`: los precios ya traen el IVA; el total es el subtotal.
 *  - `sin_iva`: igual que `incluido`, sin ninguna mención del impuesto.
 *  - `separado`: los precios son sin IVA; el total es subtotal + IVA.
 *
 * Con «Redondear totales al quetzal más cercano» el total (ya con IVA) se
 * lleva al quetzal más cercano, la mitad hacia arriba, en cualquiera de los
 * tres modos. Todo es aritmética entera: el IVA se redondea una sola vez,
 * al centavo más cercano (la mitad hacia arriba), sobre el subtotal completo.
 */
final class ImpuestoDelPedido
{
    public const INCLUIDO = 'incluido';

    public const SEPARADO = 'separado';

    public const SIN_IVA = 'sin_iva';

    /** Lo que trae la base cuando el taller no eligió nada (columnas `iva_modo` e `iva_porcentaje`). */
    public const PORCENTAJE_POR_OMISION = '12.00';

    /** Centésimas de punto porcentual que caben en el 100 %. */
    private const CIEN_POR_CIENTO = 10_000;

    private const CENTAVOS_POR_QUETZAL = 100;

    /**
     * El desglose de un subtotal con las preferencias vigentes del taller.
     */
    public function paraTaller(Taller $taller, int $subtotalCentavos): DesgloseDeTotal
    {
        return $this->calcular(
            $subtotalCentavos,
            $taller->iva_modo ?? self::INCLUIDO,
            (string) ($taller->iva_porcentaje ?? self::PORCENTAJE_POR_OMISION),
            (bool) $taller->redondear_totales,
        );
    }

    /**
     * @param  string  $porcentaje  como lo guarda la base («12.00»); solo cuenta con IVA por separado
     *
     * @throws InvalidArgumentException si el modo o el porcentaje no existen
     */
    public function calcular(int $subtotalCentavos, string $modo, string $porcentaje, bool $redondear): DesgloseDeTotal
    {
        if ($subtotalCentavos < 0) {
            throw new InvalidArgumentException('El subtotal de un pedido no puede ser negativo.');
        }

        $separado = match ($modo) {
            self::SEPARADO => true,
            self::INCLUIDO, self::SIN_IVA => false,
            default => throw new InvalidArgumentException("Modo de IVA desconocido: {$modo}."),
        };

        $centesimas = $separado ? self::centesimasDePorcentaje($porcentaje) : 0;
        $iva = $this->mitadHaciaArriba($subtotalCentavos * $centesimas, self::CIEN_POR_CIENTO);
        $total = $subtotalCentavos + $iva;
        $redondeo = $redondear ? $this->mitadHaciaArriba($total, self::CENTAVOS_POR_QUETZAL) * self::CENTAVOS_POR_QUETZAL - $total : 0;

        return new DesgloseDeTotal($subtotalCentavos, $separado, $centesimas, $iva, $redondeo, $total + $redondeo);
    }

    /**
     * Si el taller cobra el IVA aparte.
     */
    public function separaIva(Taller $taller): bool
    {
        return ($taller->iva_modo ?? self::INCLUIDO) === self::SEPARADO;
    }

    /**
     * «12.00» → 1200; también «12» y «12.5».
     */
    public static function centesimasDePorcentaje(string $porcentaje): int
    {
        if (preg_match('/^(\d{1,3})(?:\.(\d{1,2})\d*)?$/', trim($porcentaje), $partes) !== 1) {
            throw new InvalidArgumentException("Porcentaje de IVA no válido: {$porcentaje}.");
        }

        return (int) $partes[1] * 100 + (int) str_pad($partes[2] ?? '', 2, '0');
    }

    /**
     * 1200 → «12.00», como se guarda en la base.
     */
    public static function porcentajeDeCentesimas(int $centesimas): string
    {
        return intdiv($centesimas, 100).'.'.str_pad((string) ($centesimas % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * «IVA (12 %)»; con decimales, «IVA (12.5 %)».
     */
    public static function etiquetaDeIva(string $porcentaje): string
    {
        $limpio = rtrim(rtrim(self::porcentajeDeCentesimas(self::centesimasDePorcentaje($porcentaje)), '0'), '.');

        return "IVA ({$limpio} %)";
    }

    /**
     * El cociente entero más cercano a `$numerador / $denominador`, con la mitad hacia arriba.
     */
    private function mitadHaciaArriba(int $numerador, int $denominador): int
    {
        return intdiv(2 * $numerador + $denominador, 2 * $denominador);
    }
}
