<?php

namespace App\Services\Plataforma\Configuracion;

use App\Models\Plataforma\FeatureFlag;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Enciende, apaga y reparte las funciones (feature flags) de la plataforma.
 * Quien llama ya comprobó `admin.configuracion.gestionar`. Cada cambio deja su
 * entrada en la bitácora y vacía la caché de `FeatureFlags`.
 */
final class GestorDeFeatureFlags
{
    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * Enciende o apaga varias funciones a la vez.
     *
     * @param  array<string, bool>  $estados  clave → encendida
     * @return int cuántas cambiaron
     */
    public function aplicarEstados(array $estados, Usuario $actor): int
    {
        $cantidad = DB::transaction(function () use ($estados, $actor): int {
            $cantidad = 0;

            foreach (FeatureFlag::query()->whereIn('clave', array_keys($estados))->orderBy('id')->lockForUpdate()->get() as $flag) {
                $encendida = $estados[$flag->clave];

                if ($flag->encendido === $encendida) {
                    continue;
                }

                $flag->forceFill(['encendido' => $encendida])->save();

                $this->anotar(
                    ($encendida ? 'Encendió' : 'Apagó')." la función «{$flag->etiqueta}»",
                    $flag,
                    $actor,
                    ['antes' => ['encendido' => ! $encendida], 'despues' => ['encendido' => $encendida]],
                    $flag->clave,
                );

                $cantidad++;
            }

            return $cantidad;
        });

        FeatureFlags::olvidar();

        return $cantidad;
    }

    /**
     * A quién le llega la función. Solo cuenta la lista del alcance elegido: las otras quedan vacías.
     *
     * @param  list<string>  $clavesDePlanes  claves de plan (con alcance `planes`)
     * @param  list<string>  $uuidsDeTalleres  uuid de taller (con alcance `talleres`)
     *
     * @throws ValidationException si falta elegir planes o talleres, o alguno no existe
     */
    public function definirAlcance(FeatureFlag $flag, string $alcance, array $clavesDePlanes, array $uuidsDeTalleres, Usuario $actor): void
    {
        if (! array_key_exists($alcance, FeatureFlag::ALCANCES)) {
            throw ValidationException::withMessages(['alcance' => 'Elegí uno de los alcances de la lista.']);
        }

        $claves = array_values(array_unique($clavesDePlanes));
        $uuids = array_values(array_unique($uuidsDeTalleres));

        $planes = $alcance === FeatureFlag::ALCANCE_PLANES ? Plan::query()->whereIn('clave', $claves)->orderBy('orden')->get() : collect();
        $talleres = $alcance === FeatureFlag::ALCANCE_TALLERES
            ? Taller::query()->whereIn('uuid', array_filter($uuids, Str::isUuid(...)))->orderBy('nombre')->get()
            : collect();

        if ($alcance === FeatureFlag::ALCANCE_PLANES && ($planes->isEmpty() || $planes->count() !== count($claves))) {
            throw ValidationException::withMessages(['planes' => 'Elegí al menos un plan de la lista.']);
        }

        if ($alcance === FeatureFlag::ALCANCE_TALLERES && ($talleres->isEmpty() || $talleres->count() !== count($uuids))) {
            throw ValidationException::withMessages(['talleres' => 'Elegí al menos un taller de la lista.']);
        }

        $descripcion = match ($alcance) {
            FeatureFlag::ALCANCE_PLANES => 'Planes: '.$planes->pluck('nombre')->implode(', '),
            FeatureFlag::ALCANCE_TALLERES => $talleres->count() === 1 ? '1 taller en prueba' : "{$talleres->count()} talleres en prueba",
            default => FeatureFlag::ALCANCES[$alcance][0],
        };

        DB::transaction(function () use ($flag, $alcance, $descripcion, $planes, $talleres, $actor): void {
            $antes = ['alcance' => $flag->alcance, 'descripcion' => $flag->alcance_descripcion];

            $flag->forceFill(['alcance' => $alcance, 'alcance_descripcion' => $descripcion])->save();
            $flag->planes()->sync($planes->modelKeys());
            $flag->talleres()->sync($talleres->modelKeys());

            $this->anotar(
                "Cambió el alcance de la función «{$flag->etiqueta}»",
                $flag,
                $actor,
                ['antes' => $antes, 'despues' => ['alcance' => $alcance, 'descripcion' => $descripcion]],
                "{$flag->clave}: {$descripcion}",
            );
        });

        FeatureFlags::olvidar();
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function anotar(string $descripcion, FeatureFlag $flag, Usuario $actor, array $datos, string $detalle): void
    {
        $this->bitacora->registrar(
            Bitacora::CATEGORIA_INTERNO,
            'configuracion.flag',
            $descripcion,
            $detalle,
            sujeto: $flag,
            datos: ['clave' => $flag->clave, ...$datos],
            actor: $actor,
        );
    }
}
