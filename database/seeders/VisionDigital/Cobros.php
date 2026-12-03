<?php

namespace Database\Seeders\VisionDigital;

use Carbon\CarbonImmutable;

/**
 * Los cobros de los pedidos según cómo paga cada cliente: contado, anticipo
 * del 50 % o del 70 % con el saldo contra entrega, o crédito a 30 o 60 días.
 * Lo abonado nunca pasa del total (salvo un pago de más que se deja a
 * propósito), y algunos pedidos entregados quedan con saldo por cobrar.
 */
final class Cobros
{
    /** Lo que se pagó de más en el caso a propósito: Q 50.00. */
    public const SOBREPAGO_CENTAVOS = 5_000;

    /**
     * Las filas de `finanzas.pagos` de un pedido (sin `pedido_id`).
     *
     * @return list<array<string, mixed>>
     */
    public function de(Plaza $plaza, PedidoPlaneado $pedido, Cronologia $cronologia): array
    {
        if (! $pedido->estaCobrable() || $pedido->estado === 'recibido') {
            return [];
        }

        $total = $pedido->totalCentavos();
        $entrega = $pedido->entregadoAt;
        $pagos = [];

        if ($pedido->sobrepago) {
            $pagos[] = ['saldo', $total + self::SOBREPAGO_CENTAVOS, $entrega, 'Pago completo'];

            return $this->filas($plaza, $pedido, $pagos);
        }

        $forma = $pedido->cliente->formaPago;
        $porcentaje = match ($forma) {
            'anticipo_50' => 50,
            'anticipo_70' => 70,
            default => 0,
        };
        $entregado = $entrega !== null;

        if ($porcentaje > 0) {
            $anticipo = (int) round($total * $porcentaje / 100);
            $pagos[] = ['anticipo', $anticipo, $cronologia->aprobado, "Anticipo {$porcentaje}%"];

            if ($entregado && ! $pedido->conSaldoPendiente) {
                $pagos[] = ['saldo', $total - $anticipo, $entrega, 'Saldo contra entrega'];
            } elseif ($entregado && $plaza->azar->chance(0.5)) {
                $pagos[] = ['parcial', (int) round(($total - $anticipo) * 0.3), $entrega->addDays($plaza->azar->entre(3, 9)), 'Abono parcial'];
            }
        } elseif ($entregado && ! $pedido->conSaldoPendiente) {
            $dias = match ($forma) {
                'credito_30' => $plaza->azar->entre(24, 34),
                'credito_60' => $plaza->azar->entre(50, 66),
                default => 0,
            };
            $fecha = $entrega->addDays($dias);

            // Un pedido a crédito se paga cuando vence; si todavía no vence, sigue por cobrar.
            if ($fecha <= $plaza->ahora) {
                $pagos[] = ['saldo', $total, $fecha, 'Pago completo'];
            }
        }

        return $this->filas($plaza, $pedido, $pagos);
    }

    /**
     * @param  list<array{0: string, 1: int, 2: ?CarbonImmutable, 3: string}>  $pagos
     * @return list<array<string, mixed>>
     */
    private function filas(Plaza $plaza, PedidoPlaneado $pedido, array $pagos): array
    {
        $azar = $plaza->azar;
        $filas = [];

        foreach ($pagos as [$tipo, $monto, $momento, $concepto]) {
            // Nunca antes de que exista el pedido ni después de hoy.
            $momento = Calendario::habil(($momento ?? $pedido->creado)->max($pedido->creado)->min($plaza->ahora), -1);
            $forma = $this->medio($pedido->cliente->tipo, $pedido->cliente->formaPago, $azar);

            $filas[] = [
                'taller_id' => $plaza->taller->getKey(),
                'tipo' => $tipo,
                'monto_centavos' => $monto,
                'fecha' => $momento->toDateString(),
                'forma' => $forma,
                'referencia' => match ($forma) {
                    'transferencia' => (string) $azar->entre(10_000, 99_999),
                    'cheque' => str_pad((string) $azar->entre(1, 9_999), 4, '0', STR_PAD_LEFT),
                    default => null,
                },
                'concepto' => $concepto,
                'registrado_por_id' => $azar->chance(0.7) ? $azar->uno($plaza->personal->ventas) : $plaza->personal->gerente,
                'anulado_at' => null,
                'motivo_anulacion' => null,
                'created_at' => $momento->setTime(10, 0)->min($plaza->ahora)->toIso8601String(),
                'updated_at' => $momento->setTime(10, 0)->min($plaza->ahora)->toIso8601String(),
            ];
        }

        return $filas;
    }

    private function medio(string $tipoDeCliente, string $formaDePago, Azar $azar): string
    {
        return (string) match (true) {
            $tipoDeCliente === 'persona' => $azar->ponderado(['efectivo' => 55, 'tarjeta' => 25, 'transferencia' => 20]),
            str_starts_with($formaDePago, 'credito') => $azar->ponderado(['transferencia' => 60, 'cheque' => 40]),
            default => $azar->ponderado(['transferencia' => 45, 'efectivo' => 25, 'cheque' => 15, 'tarjeta' => 15]),
        };
    }
}
