<?php

namespace App\Services\Catalogo;

use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Catalogo\Tecnica;
use Illuminate\Support\Collection;

/**
 * Crea en el taller del ámbito actual lo que dice un plan de copia.
 *
 * Todo se crea con los modelos del catálogo, que toman el taller del ámbito
 * (nunca uno que venga de afuera) y su propio uuid; del origen solo llegan
 * nombres y valores. La técnica y las características son listas globales y se
 * buscan por clave. Quien llama lo corre dentro de una transacción.
 */
final class CopiaDeCatalogoEscritura
{
    public function escribir(CopiaDeCatalogoPlan $plan): void
    {
        $tecnicas = Tecnica::query()->pluck('id', 'clave');
        $caracteristicas = Caracteristica::query()->pluck('id', 'clave');
        $orden = (int) Categoria::query()->max('orden');

        foreach ($plan->pasos as $paso) {
            $destino = $paso['destino'];

            if ($destino === null) {
                $destino = $this->crearCategoria($paso['categoria'], ++$orden, $tecnicas, $caracteristicas)->load('caracteristicas');
            }

            // Un servicio solo guarda el valor de las características que su categoría define.
            $claves = $destino->caracteristicas->pluck('clave')->all();

            foreach ($paso['servicios'] as $servicio) {
                $this->crearServicio($destino, $servicio, $claves);
            }
        }
    }

    /**
     * @param  Collection<string, int>  $tecnicas  id por clave
     * @param  Collection<string, int>  $caracteristicas  id por clave
     */
    private function crearCategoria(CopiaDeCatalogoCategoria $origen, int $orden, Collection $tecnicas, Collection $caracteristicas): Categoria
    {
        $categoria = Categoria::query()->create([
            'tecnica_id' => $origen->tecnica === null ? null : $tecnicas->get($origen->tecnica),
            'nombre' => $origen->nombre,
            'orden' => $orden,
        ]);

        $posicion = 0;

        foreach ($origen->caracteristicas as $clave) {
            if ($caracteristicas->has($clave)) {
                $categoria->caracteristicas()->attach($caracteristicas->get($clave), ['orden' => ++$posicion, 'taller_id' => $categoria->taller_id]);
            }
        }

        return $categoria;
    }

    /**
     * @param  list<string>  $clavesDeLaCategoria
     */
    private function crearServicio(Categoria $categoria, CopiaDeCatalogoServicio $origen, array $clavesDeLaCategoria): void
    {
        $servicio = Servicio::query()->create([
            'categoria_id' => $categoria->getKey(),
            'nombre' => $origen->nombre,
            'tipo_producto' => $origen->tipoProducto,
            'sustrato' => $origen->sustrato,
            'dias_produccion' => $origen->diasProduccion,
            'cantidad_minima' => $origen->cantidadMinima,
            'activo' => $origen->activo,
            'colores' => $origen->colores,
            'tallas' => $origen->tallas,
            'valores_caracteristicas' => array_intersect_key($origen->valores, array_flip($clavesDeLaCategoria)),
            'requiere_mockup' => $origen->requiereMockup,
            'cobrar_tinta_adicional' => $origen->cobrarTintaAdicional,
            'respetar_minimo' => $origen->respetarMinimo,
        ]);

        foreach ($origen->escalas as $posicion => $escala) {
            $servicio->escalas()->create([
                'desde' => $escala['desde'],
                'hasta' => $escala['hasta'],
                'precio_centavos' => $escala['precio'],
                'orden' => $posicion,
            ]);
        }
    }
}
