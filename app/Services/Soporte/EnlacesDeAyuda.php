<?php

namespace App\Services\Soporte;

use App\Models\Seguridad\Usuario;
use App\Support\Navegacion\Menu;

/**
 * A dónde puede ir una persona desde una respuesta de la ayuda. Una pregunta
 * guarda el módulo (`maquinas`, `pedidos`, `config`…) y esto lo resuelve a la
 * ruta real, solo para los módulos a los que el rol de la persona puede entrar:
 * un enlace que no puede abrir no se dibuja.
 */
final class EnlacesDeAyuda
{
    /** Nombre que usan las preguntas → id del módulo en el menú. */
    private const ALIAS = ['config' => 'configuracion'];

    /**
     * Módulo → URL, solo con los módulos a los que la persona puede entrar.
     *
     * @return array<string, string>
     */
    public function para(Usuario $usuario): array
    {
        $menu = Menu::para('taller', $usuario);
        $urlsPorId = collect([...$menu['principal'], ...$menu['pie']])->pluck('url', 'id');

        $enlaces = $urlsPorId->all();

        foreach (self::ALIAS as $nombre => $id) {
            if (isset($urlsPorId[$id])) {
                $enlaces[$nombre] = $urlsPorId[$id];
            }
        }

        // Mi cuenta no es un módulo del menú: todas las personas del taller entran.
        $enlaces['cuenta'] = route('taller.cuenta');

        return $enlaces;
    }
}
