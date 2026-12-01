<?php

namespace App\Services\Finanzas;

use App\Models\Ventas\Pedido;

/**
 * Lo que el panel «Registrar pago» muestra de un pedido: quién es, cuánto
 * vale, cuánto se ha abonado y los pagos que ya tiene (también los anulados).
 */
final readonly class CobroDelPedido
{
    /**
     * @param  list<AbonoDelPedido>  $abonos
     */
    public function __construct(
        public string $uuid,
        public string $numero,
        public string $cliente,
        public string $producto,
        public SaldoDePedido $saldo,
        public array $abonos,
    ) {}

    /**
     * El pedido debe traer cargados `cliente` e `items`.
     *
     * @param  list<AbonoDelPedido>  $abonos
     */
    public static function de(Pedido $pedido, SaldoDePedido $saldo, array $abonos): self
    {
        return new self(
            uuid: $pedido->uuid,
            numero: $pedido->etiquetaNumero(),
            cliente: $pedido->cliente->nombre,
            producto: DescripcionDelPedido::de($pedido),
            saldo: $saldo,
            abonos: $abonos,
        );
    }

    /**
     * «Colegio Belén · 120 camisas cuello redondo»: la línea bajo el título del panel.
     */
    public function resumen(): string
    {
        return $this->cliente.' · '.$this->producto;
    }

    public function tieneAbonosVigentes(): bool
    {
        return $this->saldo->abonos > 0;
    }
}
