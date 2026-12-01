<?php

namespace App\Support\Navegacion;

use App\Models\Seguridad\Usuario;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Arma el menú de un shell para la persona actual: filtra por permisos y
 * resuelve a dónde lleva cada ítem.
 */
final class Menu
{
    /**
     * @return array{principal: list<array<string, mixed>>, pie: list<array<string, mixed>>, movil: list<array<string, mixed>>}
     */
    public static function para(string $shell, Usuario $usuario): array
    {
        $config = config("navegacion.{$shell}");

        $principal = self::visibles($config['principal'] ?? [], $shell, $usuario);
        $pie = self::visibles($config['pie'] ?? [], $shell, $usuario);
        $todos = collect([...$principal, ...$pie])->keyBy('id');

        return [
            'principal' => $principal,
            'pie' => $pie,
            'movil' => collect($config['movil'] ?? [])
                ->map(static fn (string $id) => $todos->get($id))
                ->filter()
                ->values()
                ->all(),
        ];
    }

    /**
     * Ítem del menú por su id, sin filtrar por permisos.
     *
     * @return array<string, mixed>|null
     */
    public static function item(string $shell, string $id): ?array
    {
        $config = config("navegacion.{$shell}");

        return collect([...($config['principal'] ?? []), ...($config['pie'] ?? [])])->firstWhere('id', $id);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private static function visibles(array $items, string $shell, Usuario $usuario): array
    {
        return collect($items)
            ->filter(static fn (array $item): bool => Gate::forUser($usuario)->any($item['permisos']))
            ->map(static function (array $item) use ($shell): array {
                $item['url'] = $item['ruta'] !== null && Route::has($item['ruta'])
                    ? route($item['ruta'])
                    : route("{$shell}.modulo", ['modulo' => $item['id']]);

                return $item;
            })
            ->values()
            ->all();
    }
}
