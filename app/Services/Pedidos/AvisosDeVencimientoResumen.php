<?php

namespace App\Services\Pedidos;

/**
 * Lo que dejó una corrida de `crokis:avisar-vencimientos`. Un aviso es lo que
 * le llega a una persona: uno por pedido o, si son muchos, un resumen.
 */
final readonly class AvisosDeVencimientoResumen
{
    public function __construct(
        public int $talleres,
        public int $porVencer,
        public int $atrasados,
        public int $fallidos,
    ) {}
}
