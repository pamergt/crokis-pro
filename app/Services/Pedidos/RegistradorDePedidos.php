<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoPedido;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Services\Auditoria\Bitacora;
use App\Services\Catalogo\PrecioDeServicio;
use App\Services\Taller\LimitesDelPlan;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra un pedido nuevo. Es el único camino por el que nace un pedido,
 * lo use la pantalla Crear pedido o el cajón «Nuevo pedido» de un cliente:
 * numeración correlativa por taller, precios congelados al momento de
 * cotizar, total (con el IVA y el redondeo que pide el taller, también
 * congelados: ver `ImpuestoDelPedido`) y primera línea del historial.
 *
 * Cada renglón es un arreglo con:
 *   servicio: Servicio           (activo y del taller actual)
 *   cantidad: int                (≥ 1)
 *   descripcion: string          (lo que ve el cliente)
 *   tecnica_detalle?: string     («Serigrafía · 2 tintas»)
 *   especificacion?: array       (valores de las características de la categoría)
 *   tallas?: array<string, int>  (cantidad por talla)
 *   precio_especial_centavos?: int  (acuerdo puntual para este pedido)
 *
 * El anticipo es el texto libre que se acordó con el cliente («50%»).
 */
final class RegistradorDePedidos
{
    public const ENTREGAS = ['taller', 'domicilio'];

    public function __construct(
        private readonly PrecioDeServicio $precios,
        private readonly ContextoTaller $contexto,
        private readonly AvisosDePedidos $avisos,
        private readonly LimitesDelPlan $limites,
        private readonly Bitacora $bitacora,
        private readonly ImpuestoDelPedido $impuesto,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $renglones
     *
     * @throws ValidationException
     */
    public function registrar(
        Usuario $actor,
        Cliente $cliente,
        array $renglones,
        CarbonInterface $fechaEntrega,
        string $formaEntrega = 'taller',
        ?string $notas = null,
        bool $borrador = false,
        ?string $anticipo = null,
    ): Pedido {
        $taller = $this->contexto->taller() ?? throw new \LogicException('Registrar un pedido necesita un taller en el contexto.');

        if (! in_array($formaEntrega, self::ENTREGAS, true)) {
            throw ValidationException::withMessages(['forma_entrega' => 'Elegí cómo se entrega el pedido.']);
        }

        if ($renglones === []) {
            throw ValidationException::withMessages(['renglones' => 'Agregá al menos un producto al pedido.']);
        }

        $cotizados = array_map(fn (array $renglon): array => $this->cotizar($renglon, $cliente), $renglones);

        $pedido = DB::transaction(function () use ($actor, $cliente, $cotizados, $fechaEntrega, $formaEntrega, $notas, $borrador, $anticipo, $taller): Pedido {
            // El correlativo se reserva con el taller bloqueado: dos pedidos a la vez no repiten número.
            // Con las mismas filas se leen las preferencias de IVA y redondeo: son las vigentes al registrar.
            $vigente = Taller::query()->whereKey($taller->getKey())
                ->lockForUpdate()->firstOrFail(['siguiente_numero_pedido', 'iva_modo', 'iva_porcentaje', 'redondear_totales']);
            $numero = $vigente->siguiente_numero_pedido;
            $desglose = $this->impuesto->paraTaller($vigente, array_sum(array_column($cotizados, 'total')));

            // Con el taller bloqueado, dos pedidos a la vez tampoco se pasan del cupo del mes.
            if (! $borrador) {
                $this->limites->exigirCupoDePedido($taller);
            } else {
                $this->exigirCupoDeBorradores($taller);
            }

            $taller->newQuery()->whereKey($taller->getKey())->update(['siguiente_numero_pedido' => $numero + 1]);

            $pedido = new Pedido([
                'numero' => $numero,
                'cliente_id' => $cliente->getKey(),
                'forma_entrega' => $formaEntrega,
                'fecha_entrega' => $fechaEntrega->toDateString(),
                'forma_pago' => $cliente->forma_pago,
                'anticipo_acordado' => filled($anticipo) ? trim($anticipo) : null,
                'total_centavos' => $desglose->totalCentavos,
                'notas' => $notas,
                'creado_por_id' => $actor->getKey(),
            ]);
            $pedido->forceFill([
                'estado' => $borrador ? EstadoPedido::Borrador : EstadoPedido::Recibido,
                'iva_centavos' => $desglose->ivaCentavos,
                'iva_porcentaje' => $desglose->ivaPorcentaje(),
                'redondeo_centavos' => $desglose->redondeoCentavos,
            ])->save();

            foreach ($cotizados as $renglon) {
                $pedido->items()->create($renglon['item']);
            }

            $this->anotarPreciosAjustados($pedido, $cotizados, $actor);

            PedidoHistorial::query()->create([
                'pedido_id' => $pedido->getKey(),
                'evento' => 'pedido.recibido',
                'etiqueta' => $borrador ? 'Borrador guardado' : 'Pedido recibido',
                'estado_nuevo' => $pedido->estado->value,
                'usuario_id' => $actor->getKey(),
                'ocurrido_at' => now(),
            ]);

            return $pedido;
        });

        if (! $borrador) {
            $this->avisos->nuevoPedido($pedido, $actor, $cliente->nombre);
        }

        return $pedido;
    }

    /**
     * Los borradores no cuentan para el plan, pero tampoco se acumulan sin fin: cada uno gasta un número de pedido.
     *
     * @throws ValidationException
     */
    private function exigirCupoDeBorradores(Taller $taller): void
    {
        $maximo = (int) config('crokis.topes.borradores_por_taller');

        if ($maximo > 0 && Pedido::query()->where('taller_id', $taller->getKey())->where('estado', EstadoPedido::Borrador->value)->count() >= $maximo) {
            throw ValidationException::withMessages([
                'borradores' => "Tenés {$maximo} borradores guardados. Registrá o eliminá alguno antes de guardar otro.",
            ]);
        }
    }

    /**
     * Un borrador pasa a ser un pedido registrado: queda «Recibido» con su
     * número de siempre y se avisa al equipo. Conserva el total, el IVA y el
     * redondeo con que se guardó: sus precios se congelaron al cotizarlo, y lo
     * que se le dijo al cliente no cambia porque el taller haya tocado sus
     * preferencias entre el borrador y la confirmación.
     *
     * @throws ValidationException
     */
    public function confirmar(Pedido $borrador, Usuario $actor): Pedido
    {
        $pedido = DB::transaction(function () use ($borrador, $actor): Pedido {
            $actual = Pedido::query()->whereKey($borrador->getKey())->lockForUpdate()->firstOrFail();

            if ($actual->estado !== EstadoPedido::Borrador) {
                throw ValidationException::withMessages(['estado' => 'Este pedido ya está registrado.']);
            }

            $taller = $this->contexto->taller() ?? throw new \LogicException('Confirmar un pedido necesita un taller en el contexto.');
            Taller::query()->whereKey($taller->getKey())->lockForUpdate()->value('id');
            $this->limites->exigirCupoDePedido($taller, 'estado');

            $actual->forceFill(['estado' => EstadoPedido::Recibido])->save();

            PedidoHistorial::query()->create([
                'pedido_id' => $actual->getKey(),
                'evento' => 'pedido.recibido',
                'etiqueta' => 'Pedido recibido',
                'estado_anterior' => EstadoPedido::Borrador->value,
                'estado_nuevo' => EstadoPedido::Recibido->value,
                'usuario_id' => $actor->getKey(),
                'ocurrido_at' => now(),
            ]);

            return $actual;
        });

        $this->avisos->nuevoPedido($pedido, $actor, $pedido->cliente()->first()->nombre);

        return $pedido;
    }

    /**
     * Valida un renglón y congela su precio.
     *
     * @param  array<string, mixed>  $renglon
     * @return array{total: int, item: array<string, mixed>}
     *
     * @throws ValidationException
     */
    private function cotizar(array $renglon, Cliente $cliente): array
    {
        /** @var Servicio $servicio */
        $servicio = $renglon['servicio'];
        $cantidad = (int) $renglon['cantidad'];

        if (! $servicio->activo) {
            throw ValidationException::withMessages(['servicio' => "«{$servicio->nombre}» está pausado: no se puede cotizar."]);
        }

        if ($cantidad < 1) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad tiene que ser al menos 1.']);
        }

        if ($servicio->respetar_minimo && $cantidad < $servicio->cantidad_minima) {
            throw ValidationException::withMessages(['cantidad' => "El mínimo de «{$servicio->nombre}» es de {$servicio->cantidad_minima} piezas."]);
        }

        $catalogo = $this->precios->deCatalogo($servicio, $cantidad);
        $especial = $renglon['precio_especial_centavos'] ?? $this->precios->especialDelCliente($servicio, $cliente);

        if ($catalogo === null && $especial === null) {
            throw ValidationException::withMessages(['cantidad' => "Esa cantidad no cae en ninguna escala de precio de «{$servicio->nombre}»."]);
        }

        // Si no hay escala, el precio especial es también la referencia de catálogo.
        $unitario = $catalogo ?? $especial;
        $aplicado = $especial ?? $unitario;

        return [
            'total' => $this->precios->total($cantidad, $aplicado),
            'item' => [
                'servicio_id' => $servicio->getKey(),
                'descripcion' => (string) $renglon['descripcion'],
                'tecnica_detalle' => $renglon['tecnica_detalle'] ?? null,
                'cantidad' => $cantidad,
                'especificacion' => $renglon['especificacion'] ?? [],
                'tallas' => $renglon['tallas'] ?? [],
                'precio_unitario_centavos' => $unitario,
                'precio_especial_centavos' => $especial !== null && $especial !== $unitario ? $especial : null,
            ],
            // Un precio que quien registra puso a mano y que no es el de catálogo deja rastro en la bitácora.
            'ajuste' => isset($renglon['precio_especial_centavos']) && $aplicado !== $unitario
                ? ['servicio' => $servicio->nombre, 'catalogo_centavos' => $unitario, 'aplicado_centavos' => $aplicado]
                : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $cotizados
     */
    private function anotarPreciosAjustados(Pedido $pedido, array $cotizados, Usuario $actor): void
    {
        $ajustes = array_values(array_filter(array_column($cotizados, 'ajuste')));

        if ($ajustes === []) {
            return;
        }

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'pedido.precio_ajustado',
            "Ajustó el precio del pedido PD-{$pedido->numero}",
            'Distinto al de catálogo en '.count($ajustes).(count($ajustes) === 1 ? ' producto.' : ' productos.'),
            sujeto: $pedido,
            datos: ['renglones' => $ajustes],
            actor: $actor,
            tallerId: $pedido->taller_id,
        );
    }
}
