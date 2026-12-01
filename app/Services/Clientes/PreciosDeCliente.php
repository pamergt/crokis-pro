<?php

namespace App\Services\Clientes;

use App\Models\Catalogo\Servicio;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\PrecioCliente;
use App\Services\Auditoria\Bitacora;
use Illuminate\Validation\ValidationException;

/**
 * Precio especial acordado con un cliente para un servicio. Queda guardado
 * para el cliente y reemplaza al precio de catálogo en sus próximas
 * cotizaciones (ver `PrecioDeServicio::especialDelCliente`).
 *
 * Todo en centavos. Quien llama ya comprobó el permiso `clientes.gestionar`.
 */
final class PreciosDeCliente
{
    /** Mismo tope que el campo de dinero: Q 99,999,999.99. */
    public const MAXIMO_CENTAVOS = 99_999_999_99;

    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * El precio especial vigente del cliente para ese servicio, si lo tiene.
     */
    public function de(Cliente $cliente, Servicio $servicio): ?int
    {
        return PrecioCliente::query()
            ->where('cliente_id', $cliente->getKey())
            ->where('servicio_id', $servicio->getKey())
            ->value('precio_centavos');
    }

    /**
     * Fija o cambia el precio especial. Si no cambió nada, no deja rastro.
     *
     * @throws ValidationException
     */
    public function guardar(Usuario $actor, Cliente $cliente, Servicio $servicio, int $precioCentavos): void
    {
        if ($precioCentavos < 1 || $precioCentavos > self::MAXIMO_CENTAVOS) {
            throw ValidationException::withMessages(['especialCentavos' => 'Poné el precio acordado con este cliente.']);
        }

        $anterior = $this->de($cliente, $servicio);

        if ($anterior === $precioCentavos) {
            return;
        }

        PrecioCliente::query()->updateOrCreate(
            ['cliente_id' => $cliente->getKey(), 'servicio_id' => $servicio->getKey()],
            ['taller_id' => $cliente->taller_id, 'precio_centavos' => $precioCentavos],
        );

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'cliente.precio_guardado',
            "Fijó un precio especial de {$servicio->nombre} para {$cliente->nombre}",
            $anterior === null
                ? FormatoDeDinero::exacto($precioCentavos)
                : 'De '.FormatoDeDinero::exacto($anterior).' a '.FormatoDeDinero::exacto($precioCentavos),
            sujeto: $cliente,
            datos: ['servicio_id' => $servicio->getKey(), 'antes' => $anterior, 'despues' => $precioCentavos],
            actor: $actor,
            tallerId: $cliente->taller_id,
        );
    }

    /**
     * Devuelve al cliente al precio de catálogo para ese servicio.
     */
    public function quitar(Usuario $actor, Cliente $cliente, Servicio $servicio): void
    {
        $anterior = $this->de($cliente, $servicio);

        if ($anterior === null) {
            return;
        }

        PrecioCliente::query()
            ->where('cliente_id', $cliente->getKey())
            ->where('servicio_id', $servicio->getKey())
            ->delete();

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'cliente.precio_quitado',
            "Quitó el precio especial de {$servicio->nombre} para {$cliente->nombre}",
            'Tenía '.FormatoDeDinero::exacto($anterior),
            sujeto: $cliente,
            datos: ['servicio_id' => $servicio->getKey(), 'antes' => $anterior],
            actor: $actor,
            tallerId: $cliente->taller_id,
        );
    }
}
