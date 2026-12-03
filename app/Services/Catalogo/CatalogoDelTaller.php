<?php

namespace App\Services\Catalogo;

use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Catalogo\Tecnica;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lo que las pantallas del catálogo leen: la lista agrupada por categoría,
 * las opciones del editor y las características de cada categoría. Todo
 * sale ya listo para dibujar; nada de acá cambia datos.
 */
final class CatalogoDelTaller
{
    public function __construct(private readonly EscalasDeServicio $escalas) {}

    /**
     * La lista del catálogo con el filtro y la búsqueda aplicados.
     *
     * Los conteos de los chips cuentan todo el catálogo: no cambian al buscar.
     *
     * @param  string|null  $categoriaUuid  solo los servicios de esa categoría; una que no existe se ignora
     * @return array{
     *     hayServicios: bool,
     *     elegida: string,
     *     chips: list<array{uuid: string, etiqueta: string, cuenta: int}>,
     *     grupos: list<array{categoria: string, meta: string, metaActivos: string, servicios: list<array<string, mixed>>}>,
     *     sinResultados: bool
     * }
     */
    public function lista(string $busqueda = '', ?string $categoriaUuid = null): array
    {
        $categorias = $this->categorias();
        $servicios = Servicio::query()->with('escalas')->orderBy('id')->get();
        $porCategoria = $servicios->groupBy('categoria_id');

        $elegida = $categorias->firstWhere('uuid', $categoriaUuid);
        $buscado = self::normalizar($busqueda);

        $chips = [['uuid' => '', 'etiqueta' => 'Todas', 'cuenta' => $servicios->count()]];

        foreach ($categorias as $categoria) {
            $chips[] = ['uuid' => $categoria->uuid, 'etiqueta' => $categoria->nombre, 'cuenta' => $porCategoria->get($categoria->getKey(), collect())->count()];
        }

        $grupos = [];

        foreach ($categorias as $categoria) {
            if ($elegida !== null && ! $elegida->is($categoria)) {
                continue;
            }

            $coinciden = $porCategoria->get($categoria->getKey(), collect())
                ->filter(fn (Servicio $servicio): bool => $buscado === '' || str_contains(self::normalizar("{$servicio->nombre} {$servicio->sustrato} {$categoria->nombre}"), $buscado))
                ->values();

            if ($coinciden->isNotEmpty()) {
                $grupos[] = [
                    'categoria' => $categoria->nombre,
                    'meta' => $coinciden->count() === 1 ? '1 servicio' : "{$coinciden->count()} servicios",
                    'metaActivos' => self::resumenDeActivos($coinciden),
                    'servicios' => $coinciden->map(fn (Servicio $servicio): array => $this->fila($servicio))->all(),
                ];
            }
        }

        return [
            'hayServicios' => $servicios->isNotEmpty(),
            'elegida' => $elegida?->uuid ?? '',
            'chips' => $chips,
            'grupos' => $grupos,
            'sinResultados' => $servicios->isNotEmpty() && $grupos === [],
        ];
    }

    /**
     * Las categorías del taller, en su orden.
     *
     * @return Collection<int, Categoria>
     */
    public function categorias(): Collection
    {
        return Categoria::query()->orderBy('orden')->orderBy('id')->get();
    }

    /**
     * Qué se puede elegir como categoría de un servicio: las del taller y las
     * técnicas que todavía no tienen una (se crea al guardar el servicio).
     *
     * @return list<array{valor: string, etiqueta: string}>
     */
    public function opcionesDeCategoria(): array
    {
        $categorias = $this->categorias();
        $opciones = $categorias
            ->map(static fn (Categoria $categoria): array => ['valor' => GestorDeCategorias::CATEGORIA.$categoria->uuid, 'etiqueta' => $categoria->nombre])
            ->all();

        $conCategoria = $categorias->pluck('tecnica_id')->filter()->all();

        foreach (Tecnica::query()->activas()->get() as $tecnica) {
            if (! in_array($tecnica->getKey(), $conCategoria, true)) {
                $opciones[] = ['valor' => GestorDeCategorias::TECNICA.$tecnica->clave, 'etiqueta' => $tecnica->nombre];
            }
        }

        return $opciones;
    }

    /**
     * Las características que pide una selección del editor: las de la
     * categoría o, si es una técnica sin categoría, las que le tocarían por defecto.
     *
     * @return Collection<int, Caracteristica>
     */
    public function caracteristicasDe(string $seleccion): Collection
    {
        if (str_starts_with($seleccion, GestorDeCategorias::CATEGORIA)) {
            $categoria = $this->categoriaDe($seleccion);

            return $categoria === null ? collect() : $categoria->caracteristicas()->get();
        }

        $clave = str_starts_with($seleccion, GestorDeCategorias::TECNICA) ? substr($seleccion, strlen(GestorDeCategorias::TECNICA)) : null;
        $claves = CaracteristicasPorDefecto::para($clave);
        $porClave = Caracteristica::query()->whereIn('clave', $claves)->get()->keyBy('clave');

        return collect($claves)->map(static fn (string $c): ?Caracteristica => $porClave->get($c))->filter()->values();
    }

    /**
     * Todas las características, con las marcadas de la categoría primero
     * (en su orden) y el resto por nombre.
     *
     * @return list<array{clave: string, etiqueta: string, marcada: bool}>
     */
    public function opcionesDeCaracteristicas(Categoria $categoria): array
    {
        $marcadas = $categoria->caracteristicas()->pluck('clave')->all();

        return Caracteristica::query()->get()
            ->sortBy(static function (Caracteristica $c) use ($marcadas): string {
                $posicion = array_search($c->clave, $marcadas, true);

                return $posicion === false ? '1'.self::normalizar($c->etiqueta) : '0'.str_pad((string) $posicion, 3, '0', STR_PAD_LEFT);
            })
            ->map(static fn (Caracteristica $c): array => ['clave' => $c->clave, 'etiqueta' => $c->etiqueta, 'marcada' => in_array($c->clave, $marcadas, true)])
            ->values()
            ->all();
    }

    /**
     * La categoría de una selección «c:{uuid}», o nulo si no es del taller.
     */
    /**
     * La clave de la técnica de una selección del editor («c:{uuid}» o «t:{clave}»), o nulo si no tiene.
     */
    public function tecnicaDe(string $seleccion): ?string
    {
        if (str_starts_with($seleccion, GestorDeCategorias::TECNICA)) {
            return substr($seleccion, strlen(GestorDeCategorias::TECNICA));
        }

        return $this->categoriaDe($seleccion)?->tecnica?->clave;
    }

    public function categoriaDe(string $seleccion): ?Categoria
    {
        $uuid = str_starts_with($seleccion, GestorDeCategorias::CATEGORIA) ? substr($seleccion, strlen(GestorDeCategorias::CATEGORIA)) : '';

        return Str::isUuid($uuid) ? Categoria::query()->where('uuid', $uuid)->first() : null;
    }

    /**
     * Cuántos servicios tiene la categoría («1 servicio de esta categoría»).
     */
    public function totalDeServicios(Categoria $categoria): int
    {
        return $categoria->servicios()->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function fila(Servicio $servicio): array
    {
        $escalas = $servicio->escalas->count();
        $dias = $servicio->dias_produccion;

        return [
            'uuid' => $servicio->uuid,
            'nombre' => $servicio->nombre,
            'sustrato' => $servicio->sustrato,
            'rango' => $this->escalas->rango($servicio->escalas),
            'escalas' => ($escalas === 1 ? '1 escala' : "{$escalas} escalas")." · mín. {$servicio->cantidad_minima}",
            'tiempo' => $dias === 1 ? '1 día' : "{$dias} días",
            'activo' => $servicio->activo,
            'estado' => $servicio->activo
                ? ['texto' => 'Activo', 'bg' => '#EEF9F3', 'fg' => '#2E9E6B']
                : ['texto' => 'Pausado', 'bg' => '#F4F8F8', 'fg' => '#667A7E'],
        ];
    }

    /**
     * @param  Collection<int, Servicio>  $servicios
     */
    private static function resumenDeActivos(Collection $servicios): string
    {
        $activos = $servicios->where('activo', true)->count();

        if ($servicios->count() === 1) {
            return $activos === 1 ? 'activo' : 'pausado';
        }

        return match (true) {
            $activos === $servicios->count() => 'todos activos',
            $activos === 0 => 'todos pausados',
            default => "{$activos} activos",
        };
    }

    private static function normalizar(string $texto): string
    {
        return Str::lower(Str::ascii(trim($texto)));
    }
}
