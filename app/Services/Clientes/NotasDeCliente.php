<?php

namespace App\Services\Clientes;

use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\NotaCliente;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Notas internas de un cliente: las ve el equipo, nunca el cliente.
 * Quien llama ya comprobó el permiso `clientes.gestionar`.
 */
final class NotasDeCliente
{
    public const LARGO_MAXIMO = 2000;

    /**
     * @throws ValidationException
     */
    public function agregar(Usuario $actor, Cliente $cliente, string $texto): NotaCliente
    {
        $datos = Validator::make(
            ['nota' => trim($texto)],
            ['nota' => ['required', 'string', 'max:'.self::LARGO_MAXIMO]],
            [
                'nota.required' => 'Escribí la nota antes de guardarla.',
                'nota.max' => 'La nota no puede tener más de :max caracteres.',
            ],
        )->validate();

        return NotaCliente::query()->create([
            'taller_id' => $cliente->taller_id,
            'cliente_id' => $cliente->getKey(),
            'usuario_id' => $actor->getKey(),
            'texto' => $datos['nota'],
        ]);
    }
}
