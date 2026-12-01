<?php

namespace App\Services\Clientes;

use App\Models\Catalogo\Servicio;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Services\Pedidos\RegistradorDePedidos;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El cajón «Nuevo pedido» de un cliente: un pedido de un solo producto, y de
 * paso el precio especial que se acordó para ese servicio. El pedido nace en
 * `RegistradorDePedidos`; acá solo se arma el renglón y se guarda el precio
 * en la misma transacción, así un pedido rechazado no deja un precio cambiado.
 *
 * Quien llama ya comprobó `pedidos.gestionar` y, si pide cambiar el precio,
 * `clientes.gestionar`.
 */
final class PedidoDesdeCliente
{
    public function __construct(
        private readonly RegistradorDePedidos $registrador,
        private readonly PreciosDeCliente $precios,
    ) {}

    /**
     * @param  array<string, string>  $especificacion  clave de la característica → valor
     * @param  list<string>  $tallas  las tallas elegidas; la cantidad se reparte entre ellas
     * @param  bool  $cambiarPrecio  si se toca el precio guardado del cliente para este servicio
     * @param  int|null  $precioEspecialCentavos  con `$cambiarPrecio`: el precio acordado, o nulo para volver al de catálogo
     *
     * @throws ValidationException
     */
    public function registrar(
        Usuario $actor,
        Cliente $cliente,
        Servicio $servicio,
        int $cantidad,
        CarbonInterface $fechaEntrega,
        array $especificacion = [],
        array $tallas = [],
        ?string $nota = null,
        bool $cambiarPrecio = false,
        ?int $precioEspecialCentavos = null,
    ): Pedido {
        $servicio->loadMissing('categoria.tecnica');

        $renglon = [
            'servicio' => $servicio,
            'cantidad' => $cantidad,
            'descripcion' => $servicio->nombre,
            'tecnica_detalle' => $servicio->categoria?->tecnica?->nombre ?? $servicio->categoria?->nombre,
            'especificacion' => array_filter(array_map('trim', $especificacion), static fn (string $valor): bool => $valor !== ''),
            'tallas' => self::repartir($tallas, $cantidad),
        ];

        return DB::transaction(function () use ($actor, $cliente, $servicio, $renglon, $fechaEntrega, $nota, $cambiarPrecio, $precioEspecialCentavos): Pedido {
            if ($cambiarPrecio) {
                $precioEspecialCentavos === null
                    ? $this->precios->quitar($actor, $cliente, $servicio)
                    : $this->precios->guardar($actor, $cliente, $servicio, $precioEspecialCentavos);
            }

            return $this->registrador->registrar($actor, $cliente, [$renglon], $fechaEntrega, notas: $nota);
        });
    }

    /**
     * Reparte las piezas por igual entre las tallas elegidas (la primera se
     * lleva el resto), para que la suma siempre dé la cantidad del pedido.
     *
     * @param  list<string>  $tallas
     * @return array<string, int>
     */
    public static function repartir(array $tallas, int $cantidad): array
    {
        $tallas = array_values(array_unique($tallas));

        if ($tallas === []) {
            return [];
        }

        $base = intdiv($cantidad, count($tallas));
        $resto = $cantidad % count($tallas);
        $reparto = [];

        foreach ($tallas as $posicion => $talla) {
            $reparto[$talla] = $base + ($posicion < $resto ? 1 : 0);
        }

        return array_filter($reparto);
    }
}
