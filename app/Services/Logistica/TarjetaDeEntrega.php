<?php

namespace App\Services\Logistica;

use App\Enums\FaseDeEnvio;
use App\Enums\ModoDeEnvio;

/**
 * Una tarjeta del tablero de Entregas: un pedido a domicilio con lo que se
 * ve de su envío. `registrado` es falso mientras el pedido solo está listo
 * para entregar y nadie le abrió el envío (se muestra en «Por empacar»).
 */
final readonly class TarjetaDeEntrega
{
    public function __construct(
        /** Identifica la tarjeta en el navegador: el uuid del pedido, nunca un id numérico. */
        public string $pedido,
        /** «PD-1041». */
        public string $numero,
        public string $cliente,
        public ?string $destino,
        public string $transportista,
        public ModoDeEnvio $modo,
        public ?string $guia,
        /** «17 sep». */
        public string $llega,
        public FaseDeEnvio $fase,
        /** El pedido ya pasó su fecha de entrega y el envío sigue abierto. */
        public bool $atrasada,
        public bool $registrado,
    ) {}

    public function sinGuia(): bool
    {
        return $this->modo === ModoDeEnvio::Nacional && blank($this->guia);
    }
}
