<?php

namespace App\Services\Finanzas;

use App\Models\Finanzas\Pago;
use App\Services\Pedidos\PlazoDeEntrega;

/**
 * Un pago de un pedido como se lee en «Abonos ya registrados»:
 * «Anticipo 50%», «2 sep · Transferencia · Ref. 88412» y el monto. Un pago
 * anulado se sigue mostrando, con su motivo.
 */
final readonly class AbonoDelPedido
{
    public function __construct(
        public string $uuid,
        public string $concepto,
        public string $detalle,
        public int $montoCentavos,
        public bool $anulado,
        public ?string $motivoDeAnulacion,
        public ?string $anuladoEl,
    ) {}

    public static function de(Pago $pago, PlazoDeEntrega $plazo): self
    {
        $referencia = filled($pago->referencia) ? $pago->forma->textoDeReferencia($pago->referencia) : null;

        return new self(
            uuid: $pago->uuid,
            concepto: $pago->concepto,
            detalle: implode(' · ', array_filter([FechaCorta::de($pago->fecha, $plazo), $pago->forma->etiqueta(), $referencia])),
            montoCentavos: $pago->monto_centavos,
            anulado: $pago->estaAnulado(),
            motivoDeAnulacion: $pago->motivo_anulacion,
            anuladoEl: $pago->anulado_at !== null ? $plazo->fechaCorta($pago->anulado_at) : null,
        );
    }
}
