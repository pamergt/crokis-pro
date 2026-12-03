<?php

namespace Database\Seeders\VisionDigital;

use Carbon\CarbonImmutable;

/**
 * Cuándo ocurrió cada paso de la vida de un pedido: aprobación, mockups,
 * entrada a producción, listo, listo para entregar y entrega. Los pasos van en
 * orden, ninguno es anterior a la creación del pedido y ninguno cae en el
 * futuro ni después de la entrega.
 */
final readonly class Cronologia
{
    /**
     * @param  list<array{version: int, estado: string, enviado: CarbonImmutable, aprobado: ?CarbonImmutable, rechazado: ?CarbonImmutable}>  $mockups
     */
    public function __construct(
        public ?CarbonImmutable $aprobado,
        public array $mockups,
        public ?CarbonImmutable $produccion,
        public ?CarbonImmutable $listo,
        public ?CarbonImmutable $listoParaEntregar,
        public ?CarbonImmutable $entregado,
        public CarbonImmutable $ultimo,
    ) {}

    public static function de(Plaza $plaza, PedidoPlaneado $pedido): self
    {
        $azar = $plaza->azar;
        $creado = $pedido->creado;
        $pasos = [];

        if ($pedido->fueAprobado()) {
            $pasos['aprobado'] = Calendario::laboral($creado->addMinutes($azar->entre(180, 600)), $azar, $plaza->sucursal);
        }

        $mockups = self::mockups($plaza, $pedido);

        foreach ($mockups as $posicion => $mockup) {
            $pasos["m{$posicion}e"] = $mockup['enviado'];

            if ($mockup['rechazado'] !== null) {
                $pasos["m{$posicion}r"] = $mockup['rechazado'];
            }

            if ($mockup['aprobado'] !== null) {
                $pasos["m{$posicion}a"] = $mockup['aprobado'];
            }
        }

        // El orden de los pasos es el de su momento, no el de su creación.
        uasort($pasos, static fn (CarbonImmutable $a, CarbonImmutable $b): int => $a <=> $b);
        $ultimoPrevio = $pasos === [] ? $creado : max($pasos);

        if ($pedido->entroAProduccion()) {
            $pasos['produccion'] = Calendario::laboral($ultimoPrevio->addMinutes($azar->entre(120, 1200)), $azar, $plaza->sucursal);
        }

        if (in_array($pedido->estado, ['listo', 'listo_para_entregar', 'entregado_en_taller'], true)) {
            $pasos['listo'] = Calendario::laboral($pasos['produccion']->addDays($azar->entre(1, 4))->setTime($azar->entre(14, 16), $azar->entre(0, 59)), $azar, $plaza->sucursal);
        }

        if (in_array($pedido->estado, ['listo_para_entregar', 'entregado_en_taller'], true)) {
            $pasos['listoParaEntregar'] = Calendario::laboral($pasos['listo']->addMinutes($azar->entre(60, 1200)), $azar, $plaza->sucursal);
        }

        if ($pedido->entregadoAt !== null) {
            $pasos['entregado'] = $pedido->entregadoAt;
        }

        $pasos = self::acomodar($pasos, $creado, $pedido->entregadoAt ?? $plaza->ahora);

        return new self(
            aprobado: $pasos['aprobado'] ?? null,
            mockups: array_map(static fn (int $posicion): array => [
                ...$mockups[$posicion],
                'enviado' => $pasos["m{$posicion}e"],
                'rechazado' => isset($pasos["m{$posicion}r"]) ? $pasos["m{$posicion}r"] : null,
                'aprobado' => isset($pasos["m{$posicion}a"]) ? $pasos["m{$posicion}a"] : null,
            ], array_keys($mockups)),
            produccion: $pasos['produccion'] ?? null,
            listo: $pasos['listo'] ?? null,
            listoParaEntregar: $pasos['listoParaEntregar'] ?? null,
            entregado: $pasos['entregado'] ?? null,
            ultimo: $pasos === [] ? $creado : max($pasos),
        );
    }

    /**
     * Las versiones del mockup (la prueba de arte) según el estado del pedido: un servicio que
     * lo pide lo tiene aprobado antes de producir; algunas versiones se rechazan.
     *
     * @return list<array{version: int, estado: string, enviado: CarbonImmutable, aprobado: ?CarbonImmutable, rechazado: ?CarbonImmutable}>
     */
    private static function mockups(Plaza $plaza, PedidoPlaneado $pedido): array
    {
        $azar = $plaza->azar;
        $requiere = array_reduce($pedido->renglones, static fn (bool $pide, RenglonPlaneado $renglon): bool => $pide || $renglon->servicio->requiereMockup, false);
        $creado = $pedido->creado;

        $laboral = static fn (CarbonImmutable $momento): CarbonImmutable => Calendario::laboral($momento, $azar, $plaza->sucursal);
        $enviado = $laboral($creado->addMinutes($azar->entre(600, 1800)));
        $nueva = static fn (int $version, string $estado, CarbonImmutable $envio, ?CarbonImmutable $aprobado = null, ?CarbonImmutable $rechazado = null): array => [
            'version' => $version, 'estado' => $estado, 'enviado' => $envio, 'aprobado' => $aprobado, 'rechazado' => $rechazado,
        ];

        return match (true) {
            $pedido->estado === 'recibido' => $requiere && $azar->chance(0.4) ? [$nueva(1, 'esperando_aprobacion', $enviado)] : [],
            $pedido->estado === 'aprobado' => match (true) {
                $requiere && $azar->chance(0.5) => [$nueva(1, 'esperando_aprobacion', $enviado)],
                $requiere || $azar->chance(0.2) => [$nueva(1, 'aprobado', $enviado, $laboral($enviado->addMinutes($azar->entre(360, 2160))))],
                default => [],
            },
            $pedido->entroAProduccion() && ($requiere || $azar->chance(0.3)) => $azar->chance(0.15)
                ? [
                    $nueva(1, 'rechazado', $enviado, null, $laboral($enviado->addMinutes($azar->entre(240, 1200)))),
                    $nueva(2, 'aprobado', $laboral($enviado->addMinutes($azar->entre(1500, 2200))), $laboral($enviado->addMinutes($azar->entre(2300, 3600)))),
                ]
                : [$nueva(1, 'aprobado', $enviado, $laboral($enviado->addMinutes($azar->entre(360, 2160))))],
            default => [],
        };
    }

    /**
     * Pone los pasos en orden, sin pasar de `$hasta` y sin que ninguno anteceda a `$desde`.
     *
     * @param  array<string, CarbonImmutable>  $pasos
     * @return array<string, CarbonImmutable>
     */
    private static function acomodar(array $pasos, CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        uasort($pasos, static fn (CarbonImmutable $a, CarbonImmutable $b): int => $a <=> $b);
        $claves = array_keys($pasos);

        $cota = $hasta;

        foreach (array_reverse($claves) as $clave) {
            $pasos[$clave] = $pasos[$clave]->min($cota);
            $cota = $pasos[$clave]->subMinutes(10);
        }

        $cota = $desde;

        foreach ($claves as $clave) {
            $pasos[$clave] = $pasos[$clave]->max($cota);
            $cota = $pasos[$clave]->addMinute();
        }

        return $pasos;
    }
}
