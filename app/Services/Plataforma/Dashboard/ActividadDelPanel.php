<?php

namespace App\Services\Plataforma\Dashboard;

use App\Enums\TipoDeNovedad;

/**
 * Las novedades más recientes, juntas y por tipo (lo que filtra «Actividad
 * reciente»).
 */
final readonly class ActividadDelPanel
{
    /** Filtro que reúne todos los tipos. */
    public const TODO = 'todo';

    /**
     * @param  list<NovedadDelPanel>  $todo
     * @param  array<string, list<NovedadDelPanel>>  $porTipo  por el valor de TipoDeNovedad
     */
    public function __construct(
        public array $todo,
        private array $porTipo,
    ) {}

    /**
     * Las novedades de cada filtro: «todo» y un tipo cada uno, en el orden del diseño.
     *
     * @return array<string, array{etiqueta: string, novedades: list<NovedadDelPanel>}>
     */
    public function filtros(): array
    {
        $filtros = [self::TODO => ['etiqueta' => 'Todo', 'novedades' => $this->todo]];

        foreach (TipoDeNovedad::cases() as $tipo) {
            $filtros[$tipo->value] = ['etiqueta' => $tipo->etiqueta(), 'novedades' => $this->porTipo[$tipo->value] ?? []];
        }

        return $filtros;
    }
}
