<?php

namespace App\Services\Finanzas;

use App\Enums\CategoriaDeGasto;
use App\Models\Finanzas\Gasto;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use App\Services\Pedidos\PlazoDeEntrega;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Registra y anula los gastos del taller. Es el único camino por el que
 * cambian: un gasto nunca se edita ni se borra, se anula, y la anulación
 * guarda cuándo y por qué (la bitácora, quién).
 *
 * Los dos movimientos corren en una transacción y dejan su línea en la
 * bitácora. Anular bloquea la fila (`lockForUpdate`): dos anulaciones a la vez
 * se ordenan una tras otra y la segunda se entera de que ya estaba anulado.
 *
 * Quien llama debe haber comprobado `finanzas.gestionar`. Las reglas de cada
 * dato viven acá (`reglas()`, `MENSAJES`) y las usan tanto el panel, para
 * mostrar el error junto al campo, como este servicio, que no confía en nadie.
 */
final class RegistradorDeGastos
{
    public const EVENTO_REGISTRADO = 'finanzas.gasto_registrado';

    public const EVENTO_ANULADO = 'finanzas.gasto_anulado';

    /** Igual que un pago: hasta Q 99,999,999.99. */
    public const MONTO_MAXIMO_CENTAVOS = 9_999_999_999;

    public const FECHA_MINIMA = '2000-01-01';

    public const MENSAJES = [
        'categoria.*' => 'Elegí la categoría del gasto.',
        'concepto.required' => 'Contanos en qué se gastó.',
        'concepto.max' => 'El concepto es muy largo (máximo 160 caracteres).',
        'montoCentavos.max' => 'Ese monto es demasiado grande.',
        'montoCentavos.*' => 'Poné el monto que gastaste.',
        'fecha.required' => 'Poné la fecha del gasto.',
        'fecha.date_format' => 'Poné una fecha válida.',
        'fecha.after_or_equal' => 'Poné una fecha válida.',
        'fecha.before_or_equal' => 'La fecha del gasto no puede ser futura.',
        'proveedor.max' => 'El nombre del proveedor es muy largo (máximo 120 caracteres).',
        'nota.max' => 'La nota es muy larga (máximo 255 caracteres).',
    ];

    public const MENSAJES_DEL_MOTIVO = [
        'motivo.required' => 'Contanos por qué anulás este gasto.',
        'motivo.min' => 'Contanos por qué anulás este gasto.',
        'motivo.max' => 'El motivo es muy largo (máximo 255 caracteres).',
    ];

    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * Reglas de los datos de un gasto nuevo; la fecha no puede ser posterior a `$hoy`.
     *
     * @return array<string, list<mixed>>
     */
    public static function reglas(string $hoy): array
    {
        return [
            'categoria' => ['required', Rule::enum(CategoriaDeGasto::class)],
            'concepto' => ['required', 'string', 'max:160'],
            'montoCentavos' => ['required', 'integer', 'min:1', 'max:'.self::MONTO_MAXIMO_CENTAVOS],
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::FECHA_MINIMA, 'before_or_equal:'.$hoy],
            'proveedor' => ['nullable', 'string', 'max:120'],
            'nota' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function reglasDelMotivo(): array
    {
        return ['motivo' => ['required', 'string', 'min:3', 'max:255']];
    }

    /**
     * @throws ValidationException
     */
    public function registrar(
        Usuario $actor,
        CategoriaDeGasto $categoria,
        string $concepto,
        int $montoCentavos,
        CarbonInterface $fecha,
        ?string $proveedor = null,
        ?string $nota = null,
    ): Gasto {
        $taller = $this->contexto->taller() ?? throw new LogicException('Registrar un gasto pide un taller en el contexto.');

        Validator::make(
            ['categoria' => $categoria->value, 'concepto' => $concepto, 'montoCentavos' => $montoCentavos, 'fecha' => $fecha->toDateString(), 'proveedor' => $proveedor, 'nota' => $nota],
            self::reglas(PlazoDeEntrega::para($taller)->hoy()->toDateString()),
            self::MENSAJES,
        )->validate();

        return DB::transaction(function () use ($actor, $categoria, $concepto, $montoCentavos, $fecha, $proveedor, $nota): Gasto {
            $gasto = new Gasto([
                'concepto' => trim($concepto),
                'categoria' => $categoria,
                'monto_centavos' => $montoCentavos,
                'fecha' => $fecha->toDateString(),
                'proveedor' => filled($proveedor) ? trim($proveedor) : null,
                'nota' => filled($nota) ? trim($nota) : null,
                'registrado_por_id' => $actor->getKey(),
            ]);
            $gasto->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                self::EVENTO_REGISTRADO,
                'Registró un gasto de '.Quetzal::exacto($montoCentavos).' en '.$categoria->etiqueta(),
                implode(' · ', array_filter([$gasto->concepto, $gasto->proveedor])),
                $gasto,
                [
                    'categoria' => $categoria->value,
                    'concepto' => $gasto->concepto,
                    'monto_centavos' => $montoCentavos,
                    'fecha' => $gasto->fecha->toDateString(),
                ],
                $actor,
            );

            return $gasto;
        });
    }

    /**
     * Excluye el gasto de los totales sin borrarlo.
     *
     * @throws ValidationException
     */
    public function anular(Usuario $actor, string $gastoUuid, string $motivo): Gasto
    {
        $motivo = trim($motivo);

        Validator::make(['motivo' => $motivo], self::reglasDelMotivo(), self::MENSAJES_DEL_MOTIVO)->validate();

        return DB::transaction(function () use ($actor, $gastoUuid, $motivo): Gasto {
            $gasto = Str::isUuid($gastoUuid) ? Gasto::query()->where('uuid', $gastoUuid)->lockForUpdate()->first() : null;

            if ($gasto === null) {
                throw ValidationException::withMessages(['motivo' => 'Ese gasto ya no está disponible. Actualizá la pantalla.']);
            }

            if ($gasto->estaAnulado()) {
                throw ValidationException::withMessages(['motivo' => 'Ese gasto ya estaba anulado.']);
            }

            $gasto->forceFill(['anulado_at' => now(), 'motivo_anulacion' => $motivo])->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                self::EVENTO_ANULADO,
                'Anuló un gasto de '.Quetzal::exacto($gasto->monto_centavos).' en '.$gasto->categoria->etiqueta(),
                $motivo,
                $gasto,
                [
                    'categoria' => $gasto->categoria->value,
                    'concepto' => $gasto->concepto,
                    'monto_centavos' => $gasto->monto_centavos,
                    'motivo' => $motivo,
                ],
                $actor,
            );

            return $gasto;
        });
    }
}
