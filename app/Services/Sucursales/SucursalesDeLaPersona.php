<?php

namespace App\Services\Sucursales;

use App\Enums\EstadoTaller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Las sucursales de una persona: los talleres donde tiene una membresía
 * activa. La pantalla «Sucursales» existe solo para quien tiene dos o más
 * sin pausar; con una sola no hay nada que juntar. Quien del equipo de
 * Crokis entra como un taller para dar soporte no la ve: no es su grupo.
 *
 * Es la única fuente de esa regla: la ruta, el menú y el cambio de sucursal
 * preguntan acá.
 */
final class SucursalesDeLaPersona
{
    /** Cuántas sucursales sin pausar hacen falta para que la pantalla exista. */
    public const MINIMO = 2;

    public function __construct(private readonly GestorSesiones $sesiones) {}

    /**
     * La pantalla existe para esta persona en esta petición.
     */
    public function disponiblePara(Usuario $usuario, Request $request): bool
    {
        if (! $usuario->esDeTaller() || $this->sesiones->impersonadorDe($request) !== null) {
            return false;
        }

        return $this->sinPausar($usuario)->count() >= self::MINIMO;
    }

    /**
     * Con las que puede entrar hoy (activas, en un taller que existe), de la A a la Z.
     * Trae el taller y el rol: el rol es lo que decide qué ve en cada una.
     *
     * @return Collection<int, Membresia>
     */
    public function membresias(Usuario $usuario): Collection
    {
        return $usuario->membresiasVigentes()
            ->with(['taller', 'rol'])
            ->get()
            ->sortBy(static fn (Membresia $membresia): string => Str::lower(Str::ascii($membresia->taller->nombre)))
            ->values();
    }

    /**
     * La membresía de la persona en el taller con ese uuid; nulo si no es suya.
     * Nadie elige una sucursal ajena.
     */
    public function membresiaDe(Usuario $usuario, string $uuid): ?Membresia
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }

        return $usuario->membresiasVigentes()
            ->with(['taller', 'rol'])
            ->whereHas('taller', static fn (Builder $taller) => $taller->where('uuid', $uuid))
            ->first();
    }

    /**
     * @return HasMany<Membresia, Usuario>
     */
    private function sinPausar(Usuario $usuario): HasMany
    {
        return $usuario->membresiasVigentes()
            ->whereHas('taller', static fn (Builder $taller) => $taller->where('estado', '!=', EstadoTaller::Suspendido));
    }
}
