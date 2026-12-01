<?php

namespace App\Services\Clientes;

use App\Enums\FormaDePago;
use App\Enums\TipoCliente;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Alta, edición y baja de clientes del taller actual. Es el único camino
 * por el que cambia un cliente, lo use la pantalla Clientes o Crear pedido.
 *
 * Valida, normaliza (teléfono «5548 2210», NIT, correo en minúsculas) y deja
 * rastro en la bitácora. Quien llama ya comprobó el permiso que corresponda
 * (`clientes.gestionar` en Clientes); acá solo viven las reglas del dato.
 *
 * Datos que acepta (`$datos`):
 *   nombre: string          (obligatorio al crear)
 *   telefono: string        (obligatorio al crear; 8 dígitos, con o sin +502)
 *   tipo?: string           (valor de TipoCliente; «empresa» por defecto)
 *   contacto?, puesto?, correo?, nit? («CF» o número con dígito final), direccion?: ?string
 *   forma_pago?: string     (valor de FormaDePago; «anticipo_50» por defecto)
 */
final class RegistroDeClientes
{
    public const MAX_NOMBRE = 160;

    private const MAX_CONTACTO = 120;

    private const MAX_CORREO = 190;

    private const MAX_DIRECCION = 255;

    /** Ocho dígitos, con espacios o guiones y, si acaso, el prefijo de Guatemala. */
    private const TELEFONO = '/^\s*(?:\+?502[\s-]?)?(?:\d[\s-]?){8}\s*$/';

    /** «CF» o el número del NIT con su dígito final (un número o K), con o sin guion. */
    private const NIT = '/^(?:CF|\d{1,9}-?[0-9K])$/';

    private const MENSAJES = [
        'nombre.required' => 'Poné el nombre del cliente.',
        'nombre.max' => 'El nombre no puede tener más de :max caracteres.',
        'tipo.in' => 'Elegí un tipo de cliente de la lista.',
        'contacto.max' => 'El nombre de contacto no puede tener más de :max caracteres.',
        'puesto.max' => 'El puesto no puede tener más de :max caracteres.',
        'telefono.required' => 'Poné un teléfono para poder contactarlo.',
        'telefono.regex' => 'Poné un teléfono de 8 dígitos, por ejemplo 5548 2210.',
        'correo.email' => 'Ese correo no se ve bien. Revisalo.',
        'correo.max' => 'El correo no puede tener más de :max caracteres.',
        'nit.regex' => 'El NIT se escribe con números y un dígito final, por ejemplo 2841902-6, o CF.',
        'direccion.max' => 'La dirección no puede tener más de :max caracteres.',
        'forma_pago.in' => 'Elegí una forma de pago de la lista.',
    ];

    /** Nombre de cada dato en la bitácora. */
    private const ETIQUETAS = [
        'nombre' => 'nombre',
        'tipo' => 'tipo',
        'contacto' => 'contacto',
        'puesto' => 'puesto',
        'telefono' => 'teléfono',
        'correo' => 'correo',
        'nit' => 'NIT',
        'direccion' => 'dirección',
        'forma_pago' => 'forma de pago',
    ];

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly NotasDeCliente $notas,
    ) {}

    /**
     * Agrega un cliente a la cartera. La nota, si viene, queda como la
     * primera nota interna.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function crear(Usuario $actor, array $datos, ?string $nota = null): Cliente
    {
        $validados = $this->validar($datos, parcial: false);
        $nota = $nota === null ? null : trim($nota);

        return DB::transaction(function () use ($actor, $validados, $nota): Cliente {
            $cliente = Cliente::query()->create([
                'tipo' => TipoCliente::Empresa->value,
                'forma_pago' => FormaDePago::PREDETERMINADA->value,
                ...$validados,
            ]);

            if ($nota !== null && $nota !== '') {
                $this->notas->agregar($actor, $cliente, $nota);
            }

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'cliente.creado',
                "Agregó al cliente {$cliente->nombre}",
                sujeto: $cliente,
                actor: $actor,
                tallerId: $cliente->taller_id,
            );

            return $cliente;
        });
    }

    /**
     * Cambia los datos que vengan en `$datos`; lo demás queda como estaba.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function actualizar(Usuario $actor, Cliente $cliente, array $datos): Cliente
    {
        $validados = $this->validar($datos, parcial: true);

        $cambios = [];

        foreach ($validados as $campo => $valor) {
            if ($cliente->getAttribute($campo) !== $valor) {
                $cambios[$campo] = ['antes' => $cliente->getAttribute($campo), 'despues' => $valor];
            }
        }

        if ($cambios === []) {
            return $cliente;
        }

        $cliente->fill($validados)->save();

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'cliente.editado',
            "Editó los datos de {$cliente->nombre}",
            'Cambió: '.implode(', ', array_map(static fn (string $campo): string => self::ETIQUETAS[$campo], array_keys($cambios))),
            sujeto: $cliente,
            datos: $cambios,
            actor: $actor,
            tallerId: $cliente->taller_id,
        );

        return $cliente;
    }

    /**
     * Quita al cliente de la cartera (borrado lógico). Un cliente con
     * pedidos se queda: su historial no se pierde.
     *
     * @throws ValidationException
     */
    public function eliminar(Usuario $actor, Cliente $cliente): void
    {
        DB::transaction(function () use ($actor, $cliente): void {
            // Se bloquea al cliente mientras se cuentan sus pedidos.
            Cliente::query()->whereKey($cliente->getKey())->lockForUpdate()->first();

            if (self::tienePedidos($cliente)) {
                throw ValidationException::withMessages([
                    'cliente' => 'No se puede eliminar a un cliente que tiene pedidos: perderías su historial. Dejalo en tu cartera.',
                ]);
            }

            $cliente->delete();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'cliente.eliminado',
                "Eliminó al cliente {$cliente->nombre}",
                sujeto: $cliente,
                actor: $actor,
                tallerId: $cliente->taller_id,
            );
        });
    }

    /**
     * Cualquier pedido, incluso uno en borrador, impide eliminar al cliente.
     */
    public static function tienePedidos(Cliente $cliente): bool
    {
        return Pedido::query()->where('cliente_id', $cliente->getKey())->exists();
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validar(array $datos, bool $parcial): array
    {
        $datos = array_intersect_key($this->limpiar($datos), self::ETIQUETAS);

        $validados = Validator::make($datos, $this->reglas($parcial), self::MENSAJES)->validate();

        if (isset($validados['telefono'])) {
            $validados['telefono'] = self::telefonoCanonico($validados['telefono']);
        }

        if (isset($validados['nit'])) {
            $validados['nit'] = self::nitCanonico($validados['nit']);
        }

        return $validados;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglas(bool $parcial): array
    {
        // Al editar, un dato que no viene no se toca; al crear, nombre y teléfono son obligatorios.
        // «tipo» y «forma_pago» sin valor se asumen al crear (ver `crear()`).
        $cuando = $parcial ? ['sometimes'] : [];

        return [
            'nombre' => [...$cuando, 'required', 'string', 'max:'.self::MAX_NOMBRE],
            'tipo' => ['sometimes', 'required', Rule::in(array_keys(TipoCliente::opciones()))],
            'contacto' => ['nullable', 'string', 'max:'.self::MAX_CONTACTO],
            'puesto' => ['nullable', 'string', 'max:'.self::MAX_CONTACTO],
            'telefono' => [...$cuando, 'required', 'string', 'regex:'.self::TELEFONO],
            'correo' => ['nullable', 'string', 'email', 'max:'.self::MAX_CORREO],
            'nit' => ['nullable', 'string', 'regex:'.self::NIT],
            'direccion' => ['nullable', 'string', 'max:'.self::MAX_DIRECCION],
            'forma_pago' => ['sometimes', 'required', Rule::in(array_keys(FormaDePago::opciones()))],
        ];
    }

    /**
     * Quita espacios de más: un texto vacío es «sin dato», el correo va en
     * minúsculas y el NIT en mayúsculas y sin espacios.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function limpiar(array $datos): array
    {
        foreach ($datos as $campo => $valor) {
            if (is_string($valor)) {
                $valor = trim($valor);
                $datos[$campo] = $valor === '' ? null : $valor;
            }
        }

        // «tipo» y «forma_pago» no aceptan vacío: sin valor, se asume el predeterminado al crear.
        foreach (['tipo', 'forma_pago'] as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] === null) {
                unset($datos[$campo]);
            }
        }

        if (isset($datos['correo'])) {
            $datos['correo'] = mb_strtolower($datos['correo']);
        }

        if (isset($datos['nit'])) {
            $datos['nit'] = str_replace(['C/F', ' '], ['CF', ''], mb_strtoupper($datos['nit']));
        }

        return $datos;
    }

    /**
     * «+502 55482210» → «5548 2210».
     */
    private static function telefonoCanonico(string $telefono): string
    {
        $digitos = (string) preg_replace('/\D/', '', $telefono);

        if (strlen($digitos) === 11 && str_starts_with($digitos, '502')) {
            $digitos = substr($digitos, 3);
        }

        return substr($digitos, 0, 4).' '.substr($digitos, 4);
    }

    /**
     * «28419026» → «2841902-6»; «CF» queda como está.
     */
    private static function nitCanonico(string $nit): string
    {
        if ($nit === 'CF' || str_contains($nit, '-')) {
            return $nit;
        }

        return substr($nit, 0, -1).'-'.substr($nit, -1);
    }
}
