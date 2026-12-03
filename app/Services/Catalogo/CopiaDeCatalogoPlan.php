<?php

namespace App\Services\Catalogo;

use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Qué hay que crear en el taller de destino para tener lo que trae el origen.
 *
 * El criterio es el nombre, sin distinguir mayúsculas ni tildes (el mismo que
 * usa `GestorDeCategorias`): una categoría que ya existe aquí no se crea ni se
 * cambia, y un servicio que ya existe dentro de su categoría no se duplica ni
 * se pisa. Dos del origen que se llamen igual cuentan como uno solo. La vista
 * previa y la copia usan este mismo plan, así que no pueden contradecirse, y
 * correrlo otra vez, con lo ya copiado, no deja nada por crear.
 */
final readonly class CopiaDeCatalogoPlan
{
    /**
     * @param  list<array{categoria: CopiaDeCatalogoCategoria, destino: Categoria|null, servicios: list<CopiaDeCatalogoServicio>}>  $pasos  solo las categorías con algo que crear: `destino` es la que ya existe aquí, o nulo si hay que crearla
     */
    private function __construct(
        public array $pasos,
        private int $categorias,
        private int $servicios,
        private int $categoriasNuevas,
        private int $serviciosNuevos,
    ) {}

    /**
     * @param  list<CopiaDeCatalogoCategoria>  $origen
     * @param  Collection<int, Categoria>  $categoriasDelDestino  con sus características cargadas
     * @param  Collection<int, Servicio>  $serviciosDelDestino  basta con `categoria_id` y `nombre`
     */
    public static function armar(array $origen, Collection $categoriasDelDestino, Collection $serviciosDelDestino): self
    {
        $existentes = $categoriasDelDestino->keyBy(static fn (Categoria $categoria): string => self::clave($categoria->nombre));
        $nombresPorCategoria = $serviciosDelDestino->groupBy('categoria_id')->map(
            static fn (Collection $servicios): array => $servicios->mapWithKeys(static fn (Servicio $servicio): array => [self::clave($servicio->nombre) => true])->all(),
        );

        $pasos = [];
        $categoriasNuevas = 0;
        $servicios = 0;
        $serviciosNuevos = 0;

        foreach ($origen as $categoria) {
            $clave = self::clave($categoria->nombre);

            if (! isset($pasos[$clave])) {
                $destino = $existentes->get($clave);
                $categoriasNuevas += $destino === null ? 1 : 0;
                $pasos[$clave] = [
                    'categoria' => $categoria,
                    'destino' => $destino,
                    'servicios' => [],
                    'vistos' => $destino === null ? [] : ($nombresPorCategoria->get($destino->getKey()) ?? []),
                ];
            }

            foreach ($categoria->servicios as $servicio) {
                $servicios++;
                $nombre = self::clave($servicio->nombre);

                if (isset($pasos[$clave]['vistos'][$nombre])) {
                    continue;
                }

                $pasos[$clave]['vistos'][$nombre] = true;
                $pasos[$clave]['servicios'][] = $servicio;
                $serviciosNuevos++;
            }
        }

        $conCambios = [];

        foreach ($pasos as $paso) {
            if ($paso['destino'] === null || $paso['servicios'] !== []) {
                $conCambios[] = ['categoria' => $paso['categoria'], 'destino' => $paso['destino'], 'servicios' => $paso['servicios']];
            }
        }

        return new self($conCambios, count($origen), $servicios, $categoriasNuevas, $serviciosNuevos);
    }

    public function resumen(string $origen): CopiaDeCatalogoResumen
    {
        return new CopiaDeCatalogoResumen(
            origen: $origen,
            categorias: $this->categorias,
            servicios: $this->servicios,
            categoriasNuevas: $this->categoriasNuevas,
            serviciosNuevos: $this->serviciosNuevos,
            serviciosSaltados: $this->servicios - $this->serviciosNuevos,
        );
    }

    /**
     * El nombre como se compara: sin espacios de más, mayúsculas ni tildes.
     */
    private static function clave(string $nombre): string
    {
        return Str::lower(Str::ascii(Str::squish($nombre)));
    }
}
