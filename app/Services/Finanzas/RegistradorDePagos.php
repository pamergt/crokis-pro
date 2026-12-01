<?php

namespace App\Services\Finanzas;

use App\Enums\MedioDePago;
use App\Enums\TipoDeCobro;
use App\Models\Finanzas\Pago;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Auditoria\Bitacora;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Registra y anula los pagos de un pedido. Es el único camino por el que
 * cambian: un pago nunca se edita ni se borra, se anula, y la anulación
 * guarda cuándo, quién y por qué.
 *
 * Los dos movimientos corren en una transacción con el pedido bloqueado
 * (`lockForUpdate`): dos cobros a la vez se ordenan uno tras otro, así el
 * concepto («Saldo contra entrega», «Pago completo»…) se decide con el
 * saldo que de verdad quedó. Cada uno deja su línea en la bitácora.
 *
 * Quien llama debe haber comprobado `finanzas.gestionar`; acá solo se
 * alcanzan los pedidos que la persona ve (`ConsultaDeCobros::pedidos`).
 */
final class RegistradorDePagos
{
    public const EVENTO_REGISTRADO = 'finanzas.pago_registrado';

    public const EVENTO_ANULADO = 'finanzas.pago_anulado';

    public function __construct(
        private readonly ConsultaDeCobros $consulta,
        private readonly SaldoDePedidos $saldos,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * Anticipo → «Anticipo 50%». Si no, y el monto cubre el saldo: «Saldo
     * contra entrega» cuando ya había abonos o «Pago completo» cuando no; lo
     * demás es un «Abono parcial».
     */
    public static function concepto(TipoDeCobro $tipo, int $montoCentavos, SaldoDePedido $antes): string
    {
        return match (true) {
            $tipo === TipoDeCobro::Anticipo => 'Anticipo 50%',
            $montoCentavos >= $antes->saldoCentavos() => $antes->abonos > 0 ? 'Saldo contra entrega' : 'Pago completo',
            default => 'Abono parcial',
        };
    }

    /**
     * Cobrar de más que el saldo se permite (puede ser un pago adelantado):
     * no es un error.
     *
     * @throws ValidationException
     */
    public function registrar(
        Usuario $actor,
        string $pedidoUuid,
        TipoDeCobro $tipo,
        int $montoCentavos,
        CarbonInterface $fecha,
        MedioDePago $forma,
        ?string $referencia = null,
    ): Pago {
        if ($montoCentavos <= 0) {
            throw ValidationException::withMessages(['montoCentavos' => 'Poné el monto que recibiste.']);
        }

        return DB::transaction(function () use ($actor, $pedidoUuid, $tipo, $montoCentavos, $fecha, $forma, $referencia): Pago {
            $pedido = $this->pedidoBloqueado($actor, 'uuid', $pedidoUuid)
                ?? throw ValidationException::withMessages(['pedido' => 'Ese pedido ya no está disponible. Elegí otro.']);

            $concepto = self::concepto($tipo, $montoCentavos, $this->saldos->deUnPedido($pedido));

            $pago = new Pago([
                'pedido_id' => $pedido->getKey(),
                'tipo' => $tipo,
                'monto_centavos' => $montoCentavos,
                'fecha' => $fecha->toDateString(),
                'forma' => $forma,
                'referencia' => filled($referencia) ? trim($referencia) : null,
                'concepto' => $concepto,
                'registrado_por_id' => $actor->getKey(),
            ]);
            $pago->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                self::EVENTO_REGISTRADO,
                'Registró un pago de '.Quetzal::exacto($montoCentavos).' en '.$pedido->etiquetaNumero(),
                implode(' · ', array_filter([$concepto, $forma->etiqueta(), $pago->referencia])),
                $pago,
                [
                    'pedido' => $pedido->etiquetaNumero(),
                    'tipo' => $tipo->value,
                    'forma' => $forma->value,
                    'monto_centavos' => $montoCentavos,
                    'concepto' => $concepto,
                ],
                $actor,
            );

            return $pago;
        });
    }

    /**
     * Excluye el pago de los cálculos sin borrarlo.
     *
     * @throws ValidationException
     */
    public function anular(Usuario $actor, string $pagoUuid, string $motivo): Pago
    {
        $motivo = trim($motivo);

        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Contanos por qué anulás este pago.']);
        }

        return DB::transaction(function () use ($actor, $pagoUuid, $motivo): Pago {
            $pedidoId = Str::isUuid($pagoUuid) ? Pago::query()->where('uuid', $pagoUuid)->value('pedido_id') : null;
            // Con el pedido bloqueado, otro cobro o anulación sobre él espera su turno.
            $pedido = $pedidoId === null ? null : $this->pedidoBloqueado($actor, 'id', $pedidoId);

            $pago = $pedido === null ? null : Pago::query()->where('uuid', $pagoUuid)->first();

            if ($pago === null) {
                throw ValidationException::withMessages(['motivo' => 'Ese pago ya no está disponible. Actualizá la pantalla.']);
            }

            if ($pago->estaAnulado()) {
                throw ValidationException::withMessages(['motivo' => 'Ese pago ya estaba anulado.']);
            }

            $pago->forceFill(['anulado_at' => now(), 'motivo_anulacion' => Str::limit($motivo, 255, '')])->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                self::EVENTO_ANULADO,
                'Anuló un pago de '.Quetzal::exacto($pago->monto_centavos).' en '.$pedido->etiquetaNumero(),
                $motivo,
                $pago,
                [
                    'pedido' => $pedido->etiquetaNumero(),
                    'concepto' => $pago->concepto,
                    'monto_centavos' => $pago->monto_centavos,
                    'motivo' => $motivo,
                ],
                $actor,
            );

            return $pago;
        });
    }

    /**
     * El pedido cobrable que la persona ve, leído con la fila bloqueada hasta
     * que termine la transacción.
     */
    private function pedidoBloqueado(Usuario $actor, string $columna, string|int $valor): ?Pedido
    {
        if ($columna === 'uuid' && ! Str::isUuid((string) $valor)) {
            return null;
        }

        return $this->consulta->pedidos($actor)->where('ventas.pedidos.'.$columna, $valor)->lockForUpdate()->first();
    }
}
