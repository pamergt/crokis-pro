<?php

namespace App\Services\Inventario;

use App\Enums\CategoriaDeInsumo;
use App\Enums\UnidadDeInsumo;
use App\Models\Inventario\Insumo;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Alta y baja de los insumos del taller actual.
 *
 * Quien llama ya comprobó el permiso `inventario.gestionar`; acá viven las
 * reglas del dato y su rastro en la bitácora. Dar de alta un insumo con
 * existencia no crea un movimiento: la existencia inicial queda en la
 * bitácora. Así un insumo cargado por error se puede eliminar mientras no
 * tenga movimientos; desde el primero, el historial manda.
 *
 * Datos que acepta `crear()` (`$datos`):
 *   nombre: string                    obligatorio
 *   categoria: string                 valor de CategoriaDeInsumo
 *   unidad: string                    valor de UnidadDeInsumo
 *   existencia, punto_reorden: string cantidades con hasta dos decimales; vacío es 0
 *   costo_unitario_centavos: int      en centavos
 *   proveedor?: ?string               texto libre
 *   avisar_reorden?: bool             avisar al llegar al punto de reorden (sí por defecto)
 */
final class GestorDeInsumos
{
    public const MAX_NOMBRE = 160;

    public const MAX_PROVEEDOR = 120;

    /** Q 999,999.99 por unidad: más que eso es un error de captura. */
    public const MAX_COSTO_CENTAVOS = 99_999_999;

    private const MENSAJES = [
        'nombre.required' => 'Poné el nombre del insumo.',
        'nombre.max' => 'El nombre no puede tener más de :max caracteres.',
        'categoria.required' => 'Elegí una categoría de la lista.',
        'categoria.enum' => 'Elegí una categoría de la lista.',
        'unidad.required' => 'Elegí una unidad de la lista.',
        'unidad.enum' => 'Elegí una unidad de la lista.',
        'costo_unitario_centavos.integer' => 'Poné el costo por unidad.',
        'costo_unitario_centavos.min' => 'El costo no puede ser negativo.',
        'costo_unitario_centavos.max' => 'El costo por unidad no puede pasar de Q 999,999.99.',
        'proveedor.max' => 'El proveedor no puede tener más de :max caracteres.',
    ];

    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function crear(Usuario $actor, array $datos): Insumo
    {
        $datos = [
            ...$datos,
            'nombre' => trim((string) ($datos['nombre'] ?? '')),
            'proveedor' => ($proveedor = trim((string) ($datos['proveedor'] ?? ''))) === '' ? null : $proveedor,
        ];

        $validados = Validator::make($datos, [
            'nombre' => ['required', 'string', 'max:'.self::MAX_NOMBRE],
            'categoria' => ['required', Rule::enum(CategoriaDeInsumo::class)],
            'unidad' => ['required', Rule::enum(UnidadDeInsumo::class)],
            'costo_unitario_centavos' => ['required', 'integer', 'min:0', 'max:'.self::MAX_COSTO_CENTAVOS],
            'proveedor' => ['nullable', 'string', 'max:'.self::MAX_PROVEEDOR],
            'existencia' => ['nullable', 'string', self::cantidad()],
            'punto_reorden' => ['nullable', 'string', self::cantidad()],
        ], self::MENSAJES)->validate();

        $existencia = Cantidades::leer((string) ($validados['existencia'] ?? '')) ?? 0;
        $puntoDeReorden = Cantidades::leer((string) ($validados['punto_reorden'] ?? '')) ?? 0;

        return DB::transaction(function () use ($actor, $validados, $existencia, $puntoDeReorden, $datos): Insumo {
            $this->exigirNombreLibre($validados['nombre']);

            $insumo = Insumo::query()->create([
                ...Arr::except($validados, ['existencia', 'punto_reorden']),
                'existencia' => Cantidades::adecimal($existencia),
                'punto_reorden' => Cantidades::adecimal($puntoDeReorden),
                'avisar_reorden' => (bool) ($datos['avisar_reorden'] ?? true),
            ])->refresh();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'inventario.insumo_creado',
                "Agregó el insumo «{$insumo->nombre}» al inventario",
                'Existencia inicial: '.Cantidades::formato($insumo->existencia)." {$insumo->unidad} · reorden en ".Cantidades::formato($insumo->punto_reorden),
                $insumo,
                actor: $actor,
                tallerId: $insumo->taller_id,
            );

            return $insumo;
        });
    }

    /**
     * Borrado lógico. Solo si el insumo no tiene movimientos: los movimientos
     * no se borran ni se editan, así que un insumo con historial se queda.
     *
     * @throws ValidationException
     */
    public function eliminar(Usuario $actor, Insumo $insumo): void
    {
        DB::transaction(function () use ($actor, $insumo): void {
            // Con la fila bloqueada, un movimiento que se registre a la vez espera y no se pierde.
            $fila = Insumo::query()->whereKey($insumo->getKey())->lockForUpdate()->firstOrFail();

            if ($fila->movimientos()->exists()) {
                throw ValidationException::withMessages([
                    'insumo' => 'Este insumo ya tiene movimientos y no se puede eliminar. Si no lo vas a usar, dejalo en cero.',
                ]);
            }

            $fila->delete();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'inventario.insumo_eliminado',
                "Eliminó el insumo «{$fila->nombre}» del inventario",
                sujeto: $fila,
                actor: $actor,
                tallerId: $fila->taller_id,
            );
        });
    }

    /**
     * Una cantidad con hasta dos decimales; vacía es 0.
     */
    private static function cantidad(): Closure
    {
        return static function (string $campo, mixed $valor, Closure $falla): void {
            if (trim((string) $valor) !== '' && Cantidades::leer((string) $valor) === null) {
                $falla('Poné un número, por ejemplo 12 o 2.5 (hasta dos decimales y menos de diez millones).');
            }
        };
    }

    /**
     * @throws ValidationException
     */
    private function exigirNombreLibre(string $nombre): void
    {
        $repetido = Insumo::query()->whereRaw('lower(nombre) = lower(?)', [$nombre])->exists();

        if ($repetido) {
            throw ValidationException::withMessages(['nombre' => 'Ya tenés un insumo con ese nombre. Sumale la talla, el color o la medida.']);
        }
    }
}
