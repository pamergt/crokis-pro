<?php

namespace Database\Seeders\VisonDigital;

use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Services\Catalogo\CaracteristicasPorDefecto;
use Illuminate\Support\Facades\DB;

/**
 * El catálogo de la empresa: las mismas categorías, servicios, escalas y
 * precios en todas las sucursales. Una sucursal que no trabaja una técnica
 * simplemente no ofrece los servicios de esa técnica.
 *
 * Los precios son por pieza, en centavos de quetzal.
 */
final class CatalogoCorporativo
{
    /** Categoría → técnica. Cada categoría es de una sola técnica; de ahí salen las características que sus servicios heredan. */
    public const CATEGORIAS = [
        'Camisetas y polos' => 'serigrafia',
        'Camisetas full color' => 'dtf',
        'Uniformes empresariales' => 'bordado',
        'Gorras bordadas' => 'bordado',
        'Tazas y sublimados' => 'sublimacion',
        'Rotulación y vinil de corte' => 'vinil',
        'Bolsas y promocionales' => 'serigrafia',
    ];

    /**
     * Servicio → categoría, tipo de producto, sustrato, días de producción, mínimo,
     * escalas (desde, hasta, centavos), colores, tallas, valores de las características,
     * reglas (requiere mockup, cobrar tinta adicional, respetar el mínimo), cómo los
     * describen los pedidos, tamaños de pedido habituales y peso en las ventas.
     *
     * @var array<string, array<int, mixed>>
     */
    public const SERVICIOS = [
        'Camiseta serigrafía 1 tinta' => ['Camisetas y polos', 'playera', 'Camiseta algodón 100%, cuello redondo', 4, 24, [[1, 24, 5500], [25, 99, 4500], [100, 299, 3800], [300, null, 3200]], ['Blanco', 'Negro', 'Azul petróleo', 'Rojo'], ['S', 'M', 'L', 'XL', 'XXL'], ['tintas' => '1 tinta', 'ubicacion' => 'Pecho completo'], [false, true, false], ['Camisetas promocionales', 'Camisetas de personal', 'Camisetas para evento'], [24, 36, 48, 60, 100, 150, 200, 300, 500], 14],
        'Camiseta serigrafía 3 tintas' => ['Camisetas y polos', 'playera', 'Camiseta algodón 100%, cuello redondo', 5, 36, [[1, 49, 8500], [50, 149, 7200], [150, null, 6200]], ['Blanco', 'Negro'], ['S', 'M', 'L', 'XL', 'XXL'], ['tintas' => '3 tintas', 'ubicacion' => 'Frente y espalda'], [true, true, false], ['Camisetas de campaña', 'Camisetas para torneo', 'Camisetas de graduandos'], [36, 48, 72, 100, 150, 240, 400], 8],
        'Polo serigrafiado' => ['Camisetas y polos', 'polo', 'Polo piqué, 3 botones', 5, 12, [[1, 24, 9500], [25, 99, 8500], [100, null, 7500]], ['Blanco', 'Negro', 'Azul petróleo'], ['S', 'M', 'L', 'XL', 'XXL'], ['tintas' => '1 tinta', 'ubicacion' => 'Pecho izquierdo'], [true, false, false], ['Polos de personal', 'Polos para vendedores'], [12, 24, 36, 48, 60, 100, 150], 6],
        'Camiseta full color DTF' => ['Camisetas full color', 'playera', 'Camiseta mezcla 65/35', 3, 6, [[1, 24, 9500], [25, 99, 8200], [100, null, 7200]], ['Blanco', 'Negro', 'Gris jaspeado'], ['XS', 'S', 'M', 'L', 'XL'], ['tamano' => '28 × 35 cm', 'ubicacion' => 'Pecho completo'], [false, false, false], ['Camisetas full color', 'Camisetas para evento deportivo', 'Camisetas de aniversario'], [12, 24, 36, 48, 72, 100, 150, 250], 10],
        'Sudadero con transfer DTF' => ['Camisetas full color', 'sudadero', 'Sudadero algodón-poliéster con capucha', 5, 12, [[1, 19, 18000], [20, 49, 16000], [50, null, 14500]], ['Negro', 'Gris jaspeado'], ['S', 'M', 'L', 'XL', 'XXL'], ['tamano' => '25 × 30 cm', 'ubicacion' => 'Pecho'], [true, false, false], ['Sudaderos de graduandos', 'Sudaderos para equipo'], [12, 20, 30, 40, 60, 100], 5],
        'Polo bordado en pecho' => ['Uniformes empresariales', 'polo', 'Polo piqué, 3 botones', 6, 12, [[1, 29, 11500], [30, 99, 10200], [100, null, 9200]], ['Blanco', 'Negro', 'Azul petróleo'], ['S', 'M', 'L', 'XL', 'XXL'], ['hilos' => 'Hasta 4 hilos', 'posicion' => 'Pecho izquierdo', 'puntadas' => '4,200'], [true, false, false], ['Polos de uniforme', 'Polos corporativos'], [12, 18, 24, 36, 48, 60, 100, 150], 11],
        'Camisa de uniforme bordada' => ['Uniformes empresariales', 'otro', 'Camisa oxford manga larga', 7, 10, [[1, 19, 16500], [20, 59, 15000], [60, null, 13500]], ['Blanco', 'Azul petróleo'], ['S', 'M', 'L', 'XL'], ['hilos' => 'Hasta 4 hilos', 'posicion' => 'Pecho izquierdo', 'puntadas' => '5,000'], [true, false, false], ['Camisas de uniforme', 'Camisas ejecutivas de personal'], [10, 15, 20, 30, 40, 60, 80], 7],
        'Delantal bordado' => ['Uniformes empresariales', 'delantal', 'Delantal de lona, peto completo', 6, 10, [[1, 24, 11000], [25, 99, 9800], [100, null, 8800]], ['Negro', 'Azul petróleo'], [], ['hilos' => 'Hasta 6 hilos', 'posicion' => 'Peto', 'puntadas' => '5,200'], [true, false, false], ['Delantales de cocina', 'Delantales de barra'], [10, 12, 20, 30, 40, 60], 4],
        'Gorra bordada' => ['Gorras bordadas', 'gorra', 'Gorra 5 paneles, gabardina', 5, 12, [[1, 35, 7500], [36, 99, 6600], [100, null, 5800]], ['Negro', 'Azul petróleo', 'Blanco'], ['Ajustable'], ['hilos' => 'Hasta 6 hilos', 'posicion' => 'Frente de la gorra', 'puntadas' => '6,500'], [true, false, false], ['Gorras corporativas', 'Gorras para evento', 'Gorras de personal'], [12, 24, 36, 48, 60, 100, 150], 10],
        'Taza sublimada 11 oz' => ['Tazas y sublimados', 'taza', 'Taza cerámica blanca', 3, 12, [[1, 23, 4500], [24, 99, 3900], [100, null, 3400]], ['Blanco'], [], ['area' => '20 × 8 cm', 'color_base' => 'Blanco'], [false, false, false], ['Tazas personalizadas', 'Tazas de regalo corporativo', 'Tazas de aniversario'], [12, 24, 36, 48, 72, 100, 150, 250], 8],
        'Termo sublimado 20 oz' => ['Tazas y sublimados', 'otro', 'Termo de acero inoxidable sublimable', 4, 12, [[1, 23, 11500], [24, 99, 10200], [100, null, 9200]], ['Blanco'], [], ['area' => '22 × 9 cm', 'color_base' => 'Blanco'], [true, false, false], ['Termos corporativos', 'Termos de regalo para clientes'], [12, 24, 36, 48, 60, 100], 4],
        'Uniforme con vinil de corte' => ['Rotulación y vinil de corte', 'overol', 'Overol industrial de gabardina', 6, 8, [[1, 19, 16500], [20, null, 15000]], ['Azul petróleo', 'Gris jaspeado'], ['32', '34', '36', '38', '40'], ['vinil' => 'Blanco o reflectivo', 'nombres' => 'Logo y nombre por pieza'], [true, false, false], ['Overoles para técnicos', 'Uniformes de mantenimiento'], [8, 10, 12, 15, 20, 30, 40], 4],
        'Chaleco con vinil reflectivo' => ['Rotulación y vinil de corte', 'otro', 'Chaleco de seguridad, malla', 4, 20, [[1, 49, 7500], [50, null, 6500]], ['Gris jaspeado', 'Negro'], [], ['vinil' => 'Reflectivo plateado', 'nombres' => 'Logo al pecho y a la espalda'], [false, false, false], ['Chalecos de seguridad', 'Chalecos reflectivos para personal'], [20, 30, 40, 50, 80, 100, 150], 4],
        'Bolsa de manta serigrafiada' => ['Bolsas y promocionales', 'bolsa_manta', 'Bolsa manta cruda 35×40 cm', 4, 50, [[1, 99, 3800], [100, 299, 3200], [300, null, 2700]], ['Blanco', 'Negro'], [], ['tintas' => '1 tinta', 'ubicacion' => 'Una cara'], [false, true, false], ['Bolsas ecológicas promocionales', 'Bolsas para feria y evento'], [50, 100, 150, 200, 300, 500, 800], 5],
    ];

    /**
     * Siembra en la sucursal las categorías y servicios de las técnicas que trabaja
     * y deja los servicios en `$plaza->servicios`.
     */
    public function sembrar(Plaza $plaza): void
    {
        $tallerId = $plaza->taller->getKey();
        $caracteristicas = Caracteristica::query()->pluck('id', 'clave');
        $categorias = [];
        $orden = 0;

        foreach (self::CATEGORIAS as $nombre => $tecnica) {
            if (! $plaza->sucursal->ofrece($tecnica)) {
                continue;
            }

            $categoria = Categoria::query()->create([
                'taller_id' => $tallerId,
                'tecnica_id' => $plaza->tecnicas[$tecnica],
                'nombre' => $nombre,
                'orden' => $orden++,
            ]);
            $categorias[$nombre] = $categoria;

            DB::table('catalogo.categoria_caracteristica')->insert(array_map(
                static fn (string $clave, int $posicion): array => [
                    'taller_id' => $tallerId,
                    'categoria_id' => $categoria->getKey(),
                    'caracteristica_id' => $caracteristicas[$clave],
                    'orden' => $posicion + 1,
                ],
                CaracteristicasPorDefecto::para($tecnica),
                array_keys(CaracteristicasPorDefecto::para($tecnica)),
            ));
        }

        $ahora = now();

        foreach (self::SERVICIOS as $nombre => [$nombreDeCategoria, $tipo, $sustrato, $dias, $minimo, $escalas, $colores, $tallas, $valores, [$mockup, $tinta, $respetar], $descripciones, $cantidades, $peso]) {
            if (! isset($categorias[$nombreDeCategoria])) {
                continue;
            }

            $servicio = Servicio::query()->create([
                'taller_id' => $tallerId,
                'categoria_id' => $categorias[$nombreDeCategoria]->getKey(),
                'nombre' => $nombre,
                'tipo_producto' => $tipo,
                'sustrato' => $sustrato,
                'dias_produccion' => $dias,
                'cantidad_minima' => $minimo,
                'activo' => true,
                'colores' => $colores,
                'tallas' => $tallas,
                'valores_caracteristicas' => $valores,
                'requiere_mockup' => $mockup,
                'cobrar_tinta_adicional' => $tinta,
                'respetar_minimo' => $respetar,
            ]);

            DB::table('catalogo.escalas_precio')->insert(array_map(
                static fn (array $escala, int $posicion): array => [
                    'taller_id' => $tallerId,
                    'servicio_id' => $servicio->getKey(),
                    'desde' => $escala[0],
                    'hasta' => $escala[1],
                    'precio_centavos' => $escala[2],
                    'orden' => $posicion,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ],
                $escalas,
                array_keys($escalas),
            ));

            $plaza->servicios[$nombre] = new ServicioDelCatalogo(
                id: $servicio->getKey(),
                nombre: $nombre,
                tecnica: self::CATEGORIAS[$nombreDeCategoria],
                categoria: $nombreDeCategoria,
                tipo: $tipo,
                escalas: $escalas,
                requiereMockup: $mockup,
                diasDeProduccion: $dias,
                tallas: $tallas,
                descripciones: $descripciones,
                cantidades: $cantidades,
                peso: $peso,
                valores: $valores,
            );
        }
    }
}
