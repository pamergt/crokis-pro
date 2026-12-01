<?php

namespace App\Services\Soporte;

use App\Models\Soporte\PreguntaFrecuente;
use App\Models\Soporte\TemaAyuda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lo que muestra el centro de ayuda: los temas con su conteo, las preguntas
 * agrupadas por tema y la búsqueda. El contenido es global (no es de un taller)
 * y solo cuenta lo activo.
 */
final class CentroDeAyuda
{
    /** Lo más largo que se busca: lo demás no cambia el resultado. */
    public const LARGO_MAXIMO_DE_BUSQUEDA = 100;

    /** Valor de «tema» para ver todos. */
    public const TODOS = 'todos';

    /**
     * Los temas en su orden, cada uno con `preguntas_count` (solo las activas).
     * Un tema sin preguntas activas no se ofrece.
     *
     * @return Collection<int, TemaAyuda>
     */
    public function temas(): Collection
    {
        return TemaAyuda::query()
            ->withCount(['preguntas' => fn (Builder $preguntas) => $preguntas->activas()])
            ->enOrden()
            ->get()
            ->filter(static fn (TemaAyuda $tema): bool => $tema->preguntas_count > 0)
            ->values();
    }

    public function total(): int
    {
        return PreguntaFrecuente::query()->activas()->count();
    }

    /**
     * Las preguntas que pasan el filtro, agrupadas por tema y en orden. Cada
     * tema trae sus preguntas en la relación `preguntas`; los que se quedan sin
     * ninguna no aparecen.
     *
     * @param  string  $tema  clave de un tema o `todos`
     * @return Collection<int, TemaAyuda>
     */
    public function grupos(string $tema = self::TODOS, string $busqueda = ''): Collection
    {
        $preguntas = PreguntaFrecuente::query()
            ->activas()
            ->when($tema !== self::TODOS, fn (Builder $consulta) => $consulta->whereHas(
                'tema',
                fn (Builder $filtro) => $filtro->where('clave', $tema),
            ))
            ->when(self::normalizar($busqueda) !== '', fn (Builder $consulta) => $this->coincidiendoCon($consulta, $busqueda))
            ->enOrden()
            ->get();

        return TemaAyuda::query()
            ->whereIn('id', $preguntas->pluck('tema_id')->unique())
            ->enOrden()
            ->get()
            ->each(static fn (TemaAyuda $grupo) => $grupo->setRelation(
                'preguntas',
                $preguntas->where('tema_id', $grupo->getKey())->values(),
            ))
            ->values();
    }

    /**
     * La primera pregunta de la ayuda: la que se muestra abierta al entrar.
     */
    public function primeraClave(): ?string
    {
        return PreguntaFrecuente::query()
            ->activas()
            ->join('soporte.temas_ayuda as temas', 'temas.id', '=', 'soporte.preguntas_frecuentes.tema_id')
            ->orderBy('temas.orden')
            ->orderBy('temas.id')
            ->orderBy('soporte.preguntas_frecuentes.orden')
            ->orderBy('soporte.preguntas_frecuentes.id')
            ->value('soporte.preguntas_frecuentes.clave');
    }

    /**
     * ¿Existe el tema (o es «todos»)? Lo que llega del navegador se comprueba
     * antes de usarlo.
     */
    public function existeElTema(string $tema): bool
    {
        return $tema === self::TODOS || TemaAyuda::query()->where('clave', $tema)->exists();
    }

    /**
     * Texto de búsqueda sin mayúsculas, tildes ni eñes, y sin espacios de más.
     * Es la misma forma a la que se lleva el texto de la base al comparar.
     */
    public static function normalizar(string $texto): string
    {
        return strtr(
            mb_strtolower(trim(mb_substr($texto, 0, self::LARGO_MAXIMO_DE_BUSQUEDA))),
            ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'],
        );
    }

    /**
     * Busca el texto en la pregunta, la respuesta y los pasos, sin distinguir
     * mayúsculas ni tildes. PostgreSQL no trae `unaccent` acá: se quitan las
     * tildes del texto de la base con `translate` y se compara con `ilike`.
     *
     * @param  Builder<PreguntaFrecuente>  $consulta
     */
    private function coincidiendoCon(Builder $consulta, string $busqueda): void
    {
        $patron = '%'.addcslashes(self::normalizar($busqueda), '\\%_').'%';

        $consulta->whereRaw(
            <<<'SQL'
            translate(
                preguntas_frecuentes.pregunta || ' ' || preguntas_frecuentes.respuesta || ' '
                    || coalesce((select string_agg(paso, ' ') from jsonb_array_elements_text(preguntas_frecuentes.pasos) as paso), ''),
                'áéíóúüñÁÉÍÓÚÜÑ',
                'aeiouunAEIOUUN'
            ) ilike ?
            SQL,
            [$patron],
        );
    }
}
