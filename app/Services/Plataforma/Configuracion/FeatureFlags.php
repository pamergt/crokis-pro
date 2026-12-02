<?php

namespace App\Services\Plataforma\Configuracion;

use App\Models\Plataforma\FeatureFlag;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use Illuminate\Support\Facades\Cache;

/**
 * ¿Está activa esta función? Es lo que consultan los demás módulos:
 *
 *     app(FeatureFlags::class)->activa('reportes.v2', $taller)
 *
 * Según el alcance de la función:
 *  - apagada, o una clave que no existe → falso para todos.
 *  - `todos` → verdadero.
 *  - `planes` → el plan vigente del taller está entre los elegidos.
 *  - `talleres` → el taller está entre los elegidos.
 *  - `nuevos` → el taller se dio de alta hace menos de 30 días.
 *  - `interno` → verdadero solo sin taller (el equipo de Crokis en el panel); falso para cualquier taller.
 * Sin taller, `planes`, `talleres` y `nuevos` dan falso.
 *
 * Las funciones se leen de una caché que `GestorDeFeatureFlags` vacía al
 * cambiarlas: un cambio llega a los talleres en la siguiente petición.
 */
final class FeatureFlags
{
    private const CLAVE_DE_CACHE = 'plataforma.feature_flags';

    /** Segundos que dura la caché si nadie la invalida. */
    private const SEGUNDOS_DE_CACHE = 600;

    public static function olvidar(): void
    {
        Cache::forget(self::CLAVE_DE_CACHE);
    }

    /**
     * Si la función está registrada (encendida o no). Sirve para lo que es «activo salvo que
     * el equipo lo apague»: una función que no existe todavía no apaga nada.
     */
    public function existe(string $clave): bool
    {
        return array_key_exists($clave, $this->todas());
    }

    public function activa(string $clave, ?Taller $taller = null): bool
    {
        $flag = $this->todas()[$clave] ?? null;

        if ($flag === null || ! $flag['encendido']) {
            return false;
        }

        return match ($flag['alcance']) {
            FeatureFlag::ALCANCE_TODOS => true,
            FeatureFlag::ALCANCE_INTERNO => $taller === null,
            FeatureFlag::ALCANCE_PLANES => $taller !== null && in_array($this->planDe($taller), $flag['planes'], true),
            FeatureFlag::ALCANCE_TALLERES => $taller !== null && in_array($taller->getKey(), $flag['talleres'], true),
            FeatureFlag::ALCANCE_NUEVOS => $taller !== null && $taller->created_at->greaterThan(now()->subDays(FeatureFlag::DIAS_DE_TALLER_NUEVO)),
            default => false,
        };
    }

    /**
     * @return array<string, array{encendido: bool, alcance: string, planes: list<int>, talleres: list<int>}> clave → configuración
     */
    private function todas(): array
    {
        return Cache::remember(self::CLAVE_DE_CACHE, self::SEGUNDOS_DE_CACHE, static function (): array {
            $flags = [];

            foreach (FeatureFlag::query()->with(['planes:id', 'talleres:id'])->get() as $flag) {
                $flags[$flag->clave] = [
                    'encendido' => $flag->encendido,
                    'alcance' => $flag->alcance,
                    'planes' => $flag->planes->modelKeys(),
                    'talleres' => $flag->talleres->modelKeys(),
                ];
            }

            return $flags;
        });
    }

    private function planDe(Taller $taller): ?int
    {
        return Suscripcion::query()->where('taller_id', $taller->getKey())->where('vigente', true)->value('plan_id');
    }
}
