<?php

namespace App\Services\Soporte;

use App\Models\Seguridad\Usuario;
use App\Models\Soporte\PreguntaFrecuente;
use App\Models\Soporte\VotoPregunta;

/**
 * El «¿Te sirvió?» de las respuestas de la ayuda: un voto por persona y
 * pregunta. Votar otra vez cambia el voto en lugar de sumar uno nuevo.
 */
final class VotosDeAyuda
{
    /**
     * @param  string  $clave  clave de una pregunta activa; si no existe, 404
     */
    public function votar(Usuario $usuario, string $clave, bool $util): VotoPregunta
    {
        $pregunta = PreguntaFrecuente::query()->activas()->where('clave', $clave)->firstOrFail();

        return VotoPregunta::query()->updateOrCreate(
            ['pregunta_id' => $pregunta->getKey(), 'usuario_id' => $usuario->getKey()],
            ['util' => $util],
        );
    }

    /**
     * Lo que votó la persona: id de pregunta → útil o no. Las que no votó no aparecen.
     *
     * @param  iterable<int>  $preguntaIds
     * @return array<int, bool>
     */
    public function deLaPersona(Usuario $usuario, iterable $preguntaIds): array
    {
        return VotoPregunta::query()
            ->where('usuario_id', $usuario->getKey())
            ->whereIn('pregunta_id', collect($preguntaIds)->all())
            ->pluck('util', 'pregunta_id')
            ->map(static fn (mixed $util): bool => (bool) $util)
            ->all();
    }
}
