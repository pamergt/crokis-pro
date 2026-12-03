<?php

namespace Database\Seeders\VisionDigital;

use Carbon\CarbonImmutable;

/**
 * Un pedido por sembrar: todo lo que se decidió de él antes de escribirlo en
 * la base (cliente, renglones, estado, fechas, cómo se entrega y se cobra).
 */
final class PedidoPlaneado
{
    public int $numero = 0;

    public int $id = 0;

    public ?string $notas = null;

    public ?string $hora = null;

    /** Si es a domicilio: [modo, transportista, fase] con que se arma su envío. */
    public ?array $envio = null;

    public bool $conArte = false;

    /** El cobro que se deja a propósito pagado de más. */
    public bool $sobrepago = false;

    /** Entregado y todavía con saldo por cobrar. */
    public bool $conSaldoPendiente = false;

    public bool $atrasado = false;

    /**
     * @param  list<RenglonPlaneado>  $renglones
     */
    public function __construct(
        public readonly string $uuid,
        public readonly string $estado,
        public readonly ClienteSembrado $cliente,
        public readonly array $renglones,
        public readonly CarbonImmutable $creado,
        public CarbonImmutable $entrega,
        public readonly ?CarbonImmutable $entregadoAt,
        public readonly string $formaDeEntrega,
        public readonly int $creadoPorId,
    ) {}

    public function totalCentavos(): int
    {
        return array_sum(array_map(static fn (RenglonPlaneado $renglon): int => $renglon->totalCentavos(), $this->renglones));
    }

    public function totalDePiezas(): int
    {
        return array_sum(array_map(static fn (RenglonPlaneado $renglon): int => $renglon->cantidad, $this->renglones));
    }

    /** Lo que pesa lo que se entrega, en kilos: los gramos por pieza de cada servicio, con un mínimo de 100 g de empaque. */
    public function pesoEnKilos(): float
    {
        $gramos = array_sum(array_map(static fn (RenglonPlaneado $renglon): int => $renglon->cantidad * $renglon->servicio->gramos, $this->renglones));

        return max(0.1, round($gramos / 1000, 2));
    }

    public function esADomicilio(): bool
    {
        return $this->formaDeEntrega === 'domicilio';
    }

    /** Ya pasó por la aprobación: de «aprobado» en adelante. */
    public function fueAprobado(): bool
    {
        return in_array($this->estado, ['aprobado', 'en_produccion', 'listo', 'listo_para_entregar', 'entregado_en_taller'], true);
    }

    /** Ya entró a producción. */
    public function entroAProduccion(): bool
    {
        return in_array($this->estado, ['en_produccion', 'listo', 'listo_para_entregar', 'entregado_en_taller'], true);
    }

    public function estaCobrable(): bool
    {
        return ! in_array($this->estado, ['borrador', 'rechazado'], true);
    }
}
