<?php

namespace Tests\Feature\Catalogo;

use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Services\Catalogo\CaracteristicasPorDefecto;

/**
 * Datos que comparten las pruebas del Catálogo: las listas globales (técnicas
 * y características) y atajos para armar categorías y servicios de un taller.
 * Todo se crea con ámbito de plataforma, antes de limitar la prueba a un taller.
 */
trait PreparaCatalogo
{
    /**
     * Las técnicas y características que en el sistema real siembra CatalogosSeeder.
     */
    protected function crearListasGlobales(): void
    {
        $tecnicas = [
            'serigrafia' => 'Serigrafía', 'bordado' => 'Bordado', 'dtf' => 'Transfer DTF', 'sublimacion' => 'Sublimación',
            'vinil' => 'Vinil textil', 'laser' => 'Grabado láser', 'dtg' => 'Impresión directa a la prenda', 'otra' => 'Otra técnica',
        ];

        foreach (array_keys($tecnicas) as $orden => $clave) {
            Tecnica::query()->create(['clave' => $clave, 'nombre' => $tecnicas[$clave], 'orden' => $orden, 'activa' => true]);
        }

        $caracteristicas = [
            'tintas' => 'Colores de tinta', 'ubicacion' => 'Ubicación del arte', 'hilos' => 'Colores de hilo', 'posicion' => 'Posición del bordado',
            'puntadas' => 'Puntadas del diseño', 'tamano' => 'Tamaño del transfer', 'area' => 'Área de impresión', 'ancho' => 'Ancho máximo',
            'color_base' => 'Color del sustrato', 'vinil' => 'Color del vinil', 'nombres' => 'Nombres o textos a cortar', 'medida' => 'Medida de la pieza',
            'material' => 'Material', 'profundidad' => 'Profundidad del grabado', 'acabado' => 'Acabado',
        ];

        foreach (array_keys($caracteristicas) as $orden => $clave) {
            Caracteristica::query()->create(['clave' => $clave, 'etiqueta' => $caracteristicas[$clave], 'orden' => $orden]);
        }
    }

    /**
     * Una categoría con las características por defecto de su técnica.
     */
    protected function crearCategoria(Taller $taller, string $nombre, string $claveDeTecnica = 'serigrafia'): Categoria
    {
        $categoria = Categoria::query()->create([
            'taller_id' => $taller->id,
            'tecnica_id' => Tecnica::query()->where('clave', $claveDeTecnica)->value('id'),
            'nombre' => $nombre,
            'orden' => Categoria::query()->where('taller_id', $taller->id)->count(),
        ]);

        foreach (CaracteristicasPorDefecto::para($claveDeTecnica) as $posicion => $clave) {
            $categoria->caracteristicas()->attach(
                Caracteristica::query()->where('clave', $clave)->value('id'),
                ['orden' => $posicion + 1, 'taller_id' => $taller->id],
            );
        }

        return $categoria;
    }

    /**
     * Un servicio con sus escalas (desde, hasta, centavos).
     *
     * @param  array<string, mixed>  $atributos
     * @param  list<array{0: int, 1: int|null, 2: int}>  $escalas
     */
    protected function crearServicio(Categoria $categoria, string $nombre, array $atributos = [], array $escalas = [[1, 49, 4_500], [50, null, 3_800]]): Servicio
    {
        $servicio = Servicio::query()->create([
            'taller_id' => $categoria->taller_id,
            'categoria_id' => $categoria->id,
            'nombre' => $nombre,
            ...$atributos,
        ]);

        foreach ($escalas as $orden => [$desde, $hasta, $centavos]) {
            EscalaPrecio::query()->create([
                'taller_id' => $servicio->taller_id,
                'servicio_id' => $servicio->id,
                'desde' => $desde,
                'hasta' => $hasta,
                'precio_centavos' => $centavos,
                'orden' => $orden,
            ]);
        }

        return $servicio->refresh();
    }
}
