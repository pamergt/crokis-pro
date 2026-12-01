<?php

namespace Database\Seeders;

use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Services\Catalogo\CaracteristicasPorDefecto;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Catálogo de ejemplo del taller «Mono Branding», con los servicios, escalas,
 * colores, tallas y características de los prototipos.
 *
 * Completa lo que sembró DemoOperacionSeeder (sus categorías y servicios
 * mínimos): agrega las categorías y servicios que faltan por nombre, deja a
 * cada categoría con las características de su técnica y llena los servicios
 * que todavía no tienen escalas. Es idempotente: un servicio que ya tiene
 * escalas no se toca. La consola corre con ámbito de plataforma, por eso cada
 * fila lleva su `taller_id`.
 */
class DemoCatalogoSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    /** Categorías en el orden del diseño: nombre → clave de la técnica. */
    private const CATEGORIAS = [
        'Serigrafía' => 'serigrafia',
        'Bordado' => 'bordado',
        'Transfer DTF' => 'dtf',
        'Sublimación' => 'sublimacion',
        'Vinil textil' => 'vinil',
        'Grabado láser' => 'laser',
    ];

    /**
     * Servicio → categoría, tipo, sustrato, días, mínimo, activo, escalas
     * (desde, hasta, centavos), colores, tallas, características y reglas
     * (aprobación de mockup, tinta adicional, respetar el mínimo).
     */
    private const SERVICIOS = [
        'Playera serigrafía 1 color' => ['Serigrafía', 'playera', 'Playera algodón 100%, cuello redondo', 3, 12, true, [[1, 49, 4500], [50, 99, 3800], [100, 249, 3200], [250, null, 2800]], ['Blanco', 'Negro', 'Azul petróleo'], ['S', 'M', 'L', 'XL'], ['tintas' => '1 tinta', 'ubicacion' => 'Pecho completo'], [true, true, false]],
        'Playera serigrafía 2 colores' => ['Serigrafía', 'playera', 'Playera algodón 100%, cuello redondo', 3, 12, true, [[1, 49, 5800], [50, 99, 5000], [100, null, 4400]], ['Blanco', 'Negro'], ['S', 'M', 'L', 'XL'], ['tintas' => '2 tintas', 'ubicacion' => 'Pecho completo'], [true, true, false]],
        'Playera serigrafía 4 colores' => ['Serigrafía', 'playera', 'Playera algodón 100%, cuello redondo', 4, 24, true, [[1, 49, 7800], [50, 149, 6800], [150, null, 5900]], ['Blanco', 'Negro'], ['S', 'M', 'L', 'XL'], ['tintas' => '4 tintas', 'ubicacion' => 'Frente y espalda'], [true, true, false]],
        'Sudadero serigrafiado' => ['Serigrafía', 'sudadero', 'Sudadero algodón-poliéster con capucha', 4, 12, true, [[1, 29, 12000], [30, null, 10500]], ['Negro', 'Gris jaspeado'], ['S', 'M', 'L', 'XL', 'XXL'], ['tintas' => '2 tintas', 'ubicacion' => 'Pecho completo'], [true, true, false]],
        'Bolsa de manta serigrafiada' => ['Serigrafía', 'bolsa_manta', 'Bolsa manta cruda 35×40 cm', 3, 25, true, [[1, 99, 3500], [100, 299, 2900], [300, null, 2400]], ['Blanco', 'Negro'], [], ['tintas' => '2 tintas', 'ubicacion' => 'Una cara'], [true, true, false]],
        'Gorra bordada' => ['Bordado', 'gorra', 'Gorra 5 paneles, gabardina', 5, 12, true, [[1, 35, 6500], [36, 99, 5800], [100, null, 5200]], ['Negro', 'Azul petróleo', 'Blanco'], ['S/M', 'L/XL'], ['hilos' => 'Hasta 6 hilos', 'posicion' => 'Frente de la gorra', 'puntadas' => '6,500'], [true, false, false]],
        'Polo bordado en pecho' => ['Bordado', 'polo', 'Polo piqué, 3 botones', 5, 10, true, [[1, 29, 9500], [30, 99, 8800], [100, null, 8200]], ['Blanco', 'Negro', 'Azul petróleo'], ['S', 'M', 'L', 'XL', 'XXL'], ['hilos' => 'Hasta 4 hilos', 'posicion' => 'Pecho izquierdo', 'puntadas' => '4,200'], [true, false, false]],
        'Delantal bordado' => ['Bordado', 'delantal', 'Delantal de lona, peto completo', 5, 10, false, [[1, 39, 8800], [40, null, 8000]], ['Negro', 'Azul petróleo'], [], ['hilos' => 'Hasta 6 hilos', 'posicion' => 'Peto', 'puntadas' => '5,000'], [true, false, false]],
        'Toalla bordada' => ['Bordado', 'toalla', 'Toalla de algodón 70×140 cm', 6, 10, true, [[1, 24, 9000], [25, null, 8200]], ['Blanco', 'Gris jaspeado'], [], ['hilos' => 'Hasta 6 hilos', 'posicion' => 'Esquina inferior', 'puntadas' => '3,800'], [true, false, false]],
        'Mantel bordado' => ['Bordado', 'otro', 'Mantel de lino 150×250 cm', 7, 6, true, [[1, 9, 18000], [10, null, 16500]], ['Blanco'], [], ['hilos' => 'Hasta 8 hilos', 'posicion' => 'Esquina', 'puntadas' => '8,000'], [true, false, false]],
        'Playera full color DTF' => ['Transfer DTF', 'playera', 'Playera mezcla 65/35', 2, 6, true, [[1, 24, 7200], [25, 99, 6400], [100, null, 5800]], ['Blanco', 'Negro', 'Gris jaspeado'], ['XS', 'S', 'M', 'L', 'XL'], ['tamano' => '28 × 35 cm', 'ubicacion' => 'Pecho completo'], [true, false, false]],
        'Taza sublimada 11 oz' => ['Sublimación', 'taza', 'Taza cerámica blanca', 2, 6, false, [[1, 23, 4200], [24, 99, 3800], [100, null, 3400]], ['Blanco'], [], ['area' => '20 × 8 cm', 'color_base' => 'Blanco'], [true, false, false]],
        'Overol con vinil textil' => ['Vinil textil', 'overol', 'Overol industrial de gabardina', 4, 5, true, [[1, 19, 12000], [20, null, 11200]], ['Azul petróleo', 'Gris jaspeado'], ['32', '34', '36', '38'], ['vinil' => 'Blanco o reflectivo', 'nombres' => 'Uno por pieza'], [true, false, false]],
        'Chaleco con vinil reflectivo' => ['Vinil textil', 'otro', 'Chaleco de seguridad, malla', 3, 20, true, [[1, 49, 6500], [50, null, 5500]], ['Gris jaspeado', 'Negro'], [], ['vinil' => 'Reflectivo plateado', 'nombres' => '20 nombres'], [false, false, false]],
        'Llavero grabado láser' => ['Grabado láser', 'llavero', 'Acrílico 3 mm', 2, 20, true, [[1, 49, 2200], [50, 199, 1800], [200, null, 1500]], ['Blanco', 'Negro'], [], ['material' => 'Acrílico 3 mm', 'profundidad' => '0.5 mm'], [true, false, true]],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoCatalogoSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();

        if ($taller === null) {
            return;
        }

        DB::transaction(function () use ($taller): void {
            $categorias = $this->categorias($taller);

            foreach (self::SERVICIOS as $nombre => $datos) {
                $this->servicio($taller, $categorias[$datos[0]], $nombre, $datos);
            }
        });
    }

    /**
     * Las seis categorías del diseño, en su orden y con las características de su técnica.
     *
     * @return array<string, Categoria> nombre → categoría
     */
    private function categorias(Taller $taller): array
    {
        $tecnicas = Tecnica::query()->pluck('id', 'clave');
        $caracteristicas = Caracteristica::query()->pluck('id', 'clave');
        $categorias = [];
        $orden = 0;

        foreach (self::CATEGORIAS as $nombre => $claveDeTecnica) {
            $categoria = Categoria::query()->firstOrNew(['taller_id' => $taller->getKey(), 'nombre' => $nombre]);
            $categoria->fill(['tecnica_id' => $tecnicas[$claveDeTecnica], 'orden' => $orden++])->save();

            if (! $categoria->caracteristicas()->exists()) {
                foreach (CaracteristicasPorDefecto::para($claveDeTecnica) as $posicion => $clave) {
                    $categoria->caracteristicas()->attach($caracteristicas[$clave], ['orden' => $posicion + 1, 'taller_id' => $taller->getKey()]);
                }
            }

            $categorias[$nombre] = $categoria;
        }

        return $categorias;
    }

    /**
     * @param  array<int, mixed>  $datos
     */
    private function servicio(Taller $taller, Categoria $categoria, string $nombre, array $datos): void
    {
        [, $tipo, $sustrato, $dias, $minimo, $activo, $escalas, $colores, $tallas, $valores, [$mockup, $tinta, $respetar]] = $datos;

        $servicio = Servicio::query()->firstOrNew(['taller_id' => $taller->getKey(), 'nombre' => $nombre]);

        // Un servicio que ya tiene escalas es de alguien: no se vuelve a escribir.
        if ($servicio->exists && EscalaPrecio::query()->where('servicio_id', $servicio->getKey())->exists()) {
            return;
        }

        $servicio->fill([
            'categoria_id' => $categoria->getKey(),
            'tipo_producto' => $tipo,
            'sustrato' => $sustrato,
            'dias_produccion' => $dias,
            'cantidad_minima' => $minimo,
            'activo' => $activo,
            'colores' => $colores,
            'tallas' => $tallas,
            'valores_caracteristicas' => $valores,
            'requiere_mockup' => $mockup,
            'cobrar_tinta_adicional' => $tinta,
            'respetar_minimo' => $respetar,
        ])->save();

        foreach ($escalas as $orden => [$desde, $hasta, $centavos]) {
            EscalaPrecio::query()->create([
                'taller_id' => $taller->getKey(),
                'servicio_id' => $servicio->getKey(),
                'desde' => $desde,
                'hasta' => $hasta,
                'precio_centavos' => $centavos,
                'orden' => $orden,
            ]);
        }
    }
}
