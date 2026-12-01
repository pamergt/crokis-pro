<?php

namespace App\Services\Inventario;

use App\Enums\MotivoDeMovimiento;
use App\Enums\TipoDeMovimiento;
use App\Models\Inventario\Insumo;
use App\Models\Inventario\Movimiento;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Registra entradas, salidas y ajustes de inventario. Es el único camino por
 * el que cambia la existencia de un insumo.
 *
 * Quien llama ya comprobó el permiso `inventario.gestionar`. Cada movimiento
 * se registra en una transacción con la fila del insumo bloqueada
 * (`FOR UPDATE`): dos movimientos a la vez se hacen en fila y cada uno parte
 * de la existencia que dejó el anterior, así que nunca se pisan ni se vende
 * lo que no hay. La base lo respalda: rechaza existencias negativas.
 *
 * Un movimiento no se edita ni se borra; corregir es registrar otro (un ajuste).
 *
 * Datos que acepta `registrar()` (`$datos`):
 *   tipo: string          valor de TipoDeMovimiento
 *   cantidad: string      con hasta dos decimales; en un ajuste es lo contado
 *   motivo: string        valor de MotivoDeMovimiento que admita el tipo
 *   nota?: ?string        referencia, por ejemplo el número de factura
 *   pedido?: ?string      uuid del pedido, solo en un «Consumo en pedido»
 */
final class RegistradorDeMovimientos
{
    public const MAX_NOTA = 255;

    private const MENSAJES = [
        'tipo.in' => 'Elegí el tipo de movimiento.',
        'motivo.required' => 'Elegí el motivo.',
        'motivo.in' => 'Elegí un motivo de la lista.',
        'nota.max' => 'La nota no puede tener más de :max caracteres.',
    ];

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly AvisosDeStock $avisos,
        private readonly PedidosParaConsumo $pedidos,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function registrar(Usuario $actor, Insumo $insumo, array $datos): Movimiento
    {
        $tipo = TipoDeMovimiento::tryFrom((string) ($datos['tipo'] ?? ''))
            ?? throw ValidationException::withMessages(['tipo' => self::MENSAJES['tipo.in']]);

        $validados = Validator::make($datos, [
            'motivo' => ['required', Rule::in(array_map(static fn (MotivoDeMovimiento $motivo): string => $motivo->value, $tipo->motivos()))],
            'nota' => ['nullable', 'string', 'max:'.self::MAX_NOTA],
        ], self::MENSAJES)->validate();

        $motivo = MotivoDeMovimiento::from($validados['motivo']);
        $cantidad = $this->leerCantidad($tipo, (string) ($datos['cantidad'] ?? ''));
        $nota = ($nota = trim((string) ($validados['nota'] ?? ''))) === '' ? null : $nota;

        return DB::transaction(function () use ($actor, $insumo, $datos, $tipo, $motivo, $cantidad, $nota): Movimiento {
            // Se relee con la fila bloqueada: lo que trae `$insumo` pudo cambiar mientras tanto.
            $fila = Insumo::query()->whereKey($insumo->getKey())->lockForUpdate()->firstOrFail();
            $antes = $fila->estado();

            $anterior = Cantidades::acentesimas($fila->existencia);
            $resultante = $tipo->aplicar($anterior, $cantidad);

            if ($resultante < 0) {
                throw ValidationException::withMessages([
                    'cantidad' => 'No podés sacar más de lo que hay: solo quedan '.Cantidades::formato($fila->existencia)." {$fila->unidad}.",
                ]);
            }

            if ($resultante > Cantidades::MAXIMO) {
                throw ValidationException::withMessages(['cantidad' => 'La existencia no puede pasar de 9,999,999.99.']);
            }

            $pedido = $this->pedidoDe($motivo, $datos['pedido'] ?? null);

            $fila->forceFill(['existencia' => Cantidades::adecimal($resultante)])->save();

            $movimiento = Movimiento::query()->create([
                'taller_id' => $fila->taller_id,
                'insumo_id' => $fila->getKey(),
                'tipo' => $tipo,
                'cantidad' => Cantidades::adecimal($cantidad),
                'existencia_resultante' => Cantidades::adecimal($resultante),
                'motivo' => $motivo,
                // Con un pedido elegido, la referencia es el pedido: la nota libre no va.
                'nota' => $pedido === null ? $nota : null,
                'costo_centavos' => $tipo === TipoDeMovimiento::Ajuste ? null : Cantidades::costo($cantidad, $fila->costo_unitario_centavos),
                'pedido_id' => $pedido?->getKey(),
                'usuario_id' => $actor->getKey(),
                'ocurrido_at' => now(),
            ]);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'inventario.movimiento_registrado',
                $this->descripcion($tipo, $fila, $cantidad),
                "{$motivo->etiqueta()} · existencia: ".Cantidades::formato($anterior / 100).' → '.Cantidades::formato($resultante / 100)." {$fila->unidad}",
                $fila,
                ['movimiento' => $movimiento->getKey(), 'motivo' => $motivo->value, 'pedido' => $pedido?->uuid],
                $actor,
                $fila->taller_id,
            );

            $this->avisos->alCambiar($fila->refresh(), $antes);

            return $movimiento;
        });
    }

    /**
     * @throws ValidationException
     */
    private function leerCantidad(TipoDeMovimiento $tipo, string $texto): int
    {
        $cantidad = Cantidades::leer($texto);

        if ($cantidad === null) {
            throw ValidationException::withMessages([
                'cantidad' => $tipo === TipoDeMovimiento::Ajuste
                    ? 'Poné la cantidad contada con números, aunque sea 0. Por ejemplo 12 o 2.5.'
                    : 'Poné la cantidad con números, por ejemplo 12 o 2.5.',
            ]);
        }

        if ($cantidad === 0 && $tipo !== TipoDeMovimiento::Ajuste) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad tiene que ser mayor que cero.']);
        }

        return $cantidad;
    }

    /**
     * El pedido de un «Consumo en pedido», si se eligió uno; en cualquier otro motivo no aplica.
     *
     * @throws ValidationException
     */
    private function pedidoDe(MotivoDeMovimiento $motivo, mixed $uuid): ?Pedido
    {
        if ($motivo !== MotivoDeMovimiento::ConsumoPedido || ! is_string($uuid) || $uuid === '') {
            return null;
        }

        return $this->pedidos->encontrar($uuid)
            ?? throw ValidationException::withMessages(['nota' => 'Ese pedido no está en tu taller. Elegilo de nuevo.']);
    }

    private function descripcion(TipoDeMovimiento $tipo, Insumo $insumo, int $cantidad): string
    {
        $texto = Cantidades::formato($cantidad / 100)." {$insumo->unidad}";

        return match ($tipo) {
            TipoDeMovimiento::Entrada => "Registró una entrada de {$texto} de «{$insumo->nombre}»",
            TipoDeMovimiento::Salida => "Registró una salida de {$texto} de «{$insumo->nombre}»",
            TipoDeMovimiento::Ajuste => "Ajustó «{$insumo->nombre}» por conteo: quedó en {$texto}",
        };
    }
}
