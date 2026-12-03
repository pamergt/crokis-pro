<?php

namespace Database\Seeders\VisionDigital;

use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Services\Catalogo\CaracteristicasPorDefecto;
use Illuminate\Support\Facades\DB;

/**
 * El catálogo de la empresa: las mismas categorías, servicios, escalas y precios
 * en todas las sucursales que producen el servicio. Los nombres de los servicios
 * son los que Visión Digital anuncia en su sitio; las escalas de precio y los
 * demás servicios son supuestos de la demostración, salvo tres precios públicos:
 * tarjetas de presentación (100 por Q 75), stickers (Q 25) y photobook de 25 hojas (Q 500).
 *
 * Una sucursal ofrece un servicio si trabaja su técnica y tiene la máquina en que
 * se produce: las tiendas ofrecen digital y pequeño formato (laminado, corte y
 * encuadernado); la planta litográfica ofrece todo, y además offset, gran formato
 * y los acabados pesados (troquel, foil, plegado).
 *
 * Los precios son por pieza, en centavos de quetzal. Los tipos de producto del catálogo son
 * textiles: todos los servicios van como «otro producto» y sin tallas.
 */
final class CatalogoCorporativo
{
    /** Categoría → técnica. Cada categoría es de una sola técnica; de ahí salen las características que sus servicios heredan. */
    public const CATEGORIAS = [
        'Litografía offset' => 'offset',
        'Impresión digital' => 'digital',
        'Gran formato' => 'gran_formato',
        'Corte, laminado y acabados' => 'acabados',
    ];

    /** Por dónde pasa después de imprimir lo de cada técnica si el servicio no dice otra cosa: el offset y el digital se cortan. */
    public const ACABADO_POR_DEFECTO = ['offset' => ['Guillotina'], 'digital' => ['Guillotina']];

    /** Tipo de producto de todos los servicios: material impreso, sin tallas. */
    public const TIPO_DE_PRODUCTO = 'impreso';

    /**
     * Servicio → categoría, tipo de máquina en que se produce, sustrato (papel o material), días de producción,
     * cantidad mínima, escalas (desde, hasta, centavos), colores de impresión, valores de las características
     * de su categoría (el resto se descarta), si pide prueba de arte (mockup), cómo se anota la técnica en los
     * pedidos, cómo los describen los pedidos (con `{año}` por el año de los calendarios y agendas), tamaños de
     * pedido habituales, peso en las ventas, gramos por pieza (para el peso de los envíos) y esfuerzo (cuántas
     * veces más horas de máquina pide que un impreso sencillo; 1 si no se anota) y despues (los tipos de máquina
     * de acabado por los que pasa tras imprimir: si no se anota, los de `ACABADO_POR_DEFECTO`).
     *
     * @var array<string, array<string, mixed>>
     */
    public const SERVICIOS = [
        // Impresión digital: las tiendas y la planta.
        'Tarjetas de presentación' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Cartulina 12 pt', 'dias' => 2, 'minimo' => 100,
            'escalas' => [[100, 199, 75], [200, 499, 62], [500, 999, 50], [1000, null, 40]], 'colores' => ['Full color 4×4', 'Full color 4×0', '1 tinta'],
            'valores' => ['medida' => '9 × 5 cm', 'papel' => 'Cartulina 12 pt', 'caras' => '2 caras', 'acabado' => 'Sin acabado'],
            'mockup' => true, 'detalle' => 'Digital · Full color 4×4',
            'descripciones' => ['Tarjetas de presentación', 'Tarjetas para el equipo de ventas', 'Tarjetas del gerente'], 'cantidades' => [100, 200, 300, 500, 1000], 'peso' => 16, 'gramos' => 3,
        ],
        'Volantes' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Papel couché 150 g', 'dias' => 2, 'minimo' => 100,
            'escalas' => [[100, 249, 95], [250, 499, 72], [500, 999, 55], [1000, null, 42]], 'colores' => ['Full color 4×0', 'Full color 4×4', '1 tinta'],
            'valores' => ['medida' => 'Carta (21.6 × 27.9 cm)', 'papel' => 'Couché 150 g', 'caras' => '1 cara', 'acabado' => 'Sin acabado'],
            'mockup' => true, 'detalle' => 'Digital · Full color 4×0',
            'descripciones' => ['Volantes promocionales', 'Volantes de apertura de local', 'Volantes para evento', 'Volantes de menú y promociones'], 'cantidades' => [100, 250, 500, 1000, 2000], 'peso' => 14, 'gramos' => 5,
        ],
        'Hojas membretadas' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora láser a color', 'sustrato' => 'Papel bond 90 g', 'dias' => 3, 'minimo' => 100,
            'escalas' => [[100, 249, 130], [250, 499, 98], [500, 999, 78], [1000, null, 64]], 'colores' => ['Full color 4×0', '1 tinta'],
            'valores' => ['medida' => 'Carta (21.6 × 27.9 cm)', 'papel' => 'Bond 90 g', 'caras' => '1 cara', 'acabado' => 'Sin acabado'],
            'mockup' => true, 'detalle' => 'Digital · Full color 4×0',
            'descripciones' => ['Hojas membretadas', 'Hojas membretadas con logo a color'], 'cantidades' => [100, 250, 500, 1000], 'peso' => 9, 'gramos' => 5, 'despues' => [],
        ],
        'Bifoliares' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Papel couché 150 g, doblado a la mitad', 'dias' => 3, 'minimo' => 50,
            'escalas' => [[50, 99, 320], [100, 249, 240], [250, 499, 175], [500, null, 130]], 'colores' => ['Full color 4×4'],
            'valores' => ['medida' => 'Carta cerrado a media carta', 'papel' => 'Couché 150 g', 'caras' => '2 caras', 'acabado' => 'Plegado a la mitad'],
            'mockup' => true, 'detalle' => 'Digital · Full color 4×4',
            'descripciones' => ['Bifoliares informativos', 'Bifoliares de servicios', 'Bifoliares de admisión'], 'cantidades' => [50, 100, 250, 500, 1000], 'peso' => 9, 'gramos' => 10, 'despues' => ['Plegadora', 'Guillotina'], 'esfuerzo' => 1.5,
        ],
        'Trifoliares' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Papel couché 150 g, plegado en tres', 'dias' => 3, 'minimo' => 50,
            'escalas' => [[50, 99, 380], [100, 249, 285], [250, 499, 210], [500, null, 155]], 'colores' => ['Full color 4×4'],
            'valores' => ['medida' => 'Carta cerrado a tercio', 'papel' => 'Couché 150 g', 'caras' => '2 caras', 'acabado' => 'Plegado en tres'],
            'mockup' => true, 'detalle' => 'Digital · Full color 4×4',
            'descripciones' => ['Trifoliares de servicios', 'Trifoliares de productos', 'Trifoliares de bienvenida'], 'cantidades' => [50, 100, 250, 500, 1000], 'peso' => 11, 'gramos' => 10, 'despues' => ['Plegadora', 'Guillotina'], 'esfuerzo' => 1.5,
        ],
        'Afiches' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Papel couché 200 g', 'dias' => 2, 'minimo' => 1,
            'escalas' => [[1, 9, 1800], [10, 49, 1400], [50, 199, 1050], [200, null, 800]], 'colores' => ['Full color 4×0'],
            'valores' => ['medida' => 'Tabloide (28 × 43 cm)', 'papel' => 'Couché 200 g', 'caras' => '1 cara', 'acabado' => 'Sin acabado'],
            'mockup' => true, 'detalle' => 'Digital · Full color 4×0',
            'descripciones' => ['Afiches de promoción', 'Afiches para evento', 'Afiches de campaña'], 'cantidades' => [5, 10, 20, 50, 100], 'peso' => 9, 'gramos' => 15,
        ],
        'Menús' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Cartulina 12 pt, laminado mate', 'dias' => 3, 'minimo' => 10,
            'escalas' => [[10, 24, 1450], [25, 99, 1100], [100, null, 820]], 'colores' => ['Full color 4×4'],
            'valores' => ['medida' => 'Carta (21.6 × 27.9 cm)', 'papel' => 'Cartulina 12 pt', 'caras' => '2 caras', 'acabado' => 'Laminado mate'],
            'mockup' => true, 'detalle' => 'Digital · Full color 4×4',
            'descripciones' => ['Menús laminados', 'Menús a dos caras', 'Menús para restaurante'], 'cantidades' => [10, 15, 20, 30, 50, 100], 'peso' => 11, 'gramos' => 40, 'despues' => ['Laminadora', 'Guillotina'], 'esfuerzo' => 1.5,
        ],
        'Currículums' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora láser a color', 'sustrato' => 'Papel bond 90 g', 'dias' => 1, 'minimo' => 1,
            'escalas' => [[1, 9, 350], [10, 24, 300], [25, null, 250]], 'colores' => ['Full color', 'Blanco y negro'],
            'valores' => ['medida' => 'Carta (21.6 × 27.9 cm)', 'papel' => 'Bond 90 g', 'caras' => '1 cara', 'acabado' => 'Sin acabado'],
            'mockup' => false, 'detalle' => 'Digital · Full color',
            'descripciones' => ['Currículums impresos', 'Currículums a color'], 'cantidades' => [20, 25, 30, 50, 100], 'peso' => 8, 'gramos' => 5, 'despues' => [],
        ],
        'Fotocopias' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Fotocopiadora de producción', 'sustrato' => 'Papel bond 75 g', 'dias' => 1, 'minimo' => 1,
            'escalas' => [[1, 99, 55], [100, 499, 42], [500, 999, 34], [1000, null, 28]], 'colores' => ['Blanco y negro'],
            'valores' => ['medida' => 'Carta u oficio', 'papel' => 'Bond 75 g', 'caras' => '1 o 2 caras', 'acabado' => 'Sin acabado'],
            'mockup' => false, 'detalle' => 'Fotocopia · Blanco y negro',
            'descripciones' => ['Fotocopias de documentos', 'Fotocopias de material escolar', 'Fotocopias de expedientes'], 'cantidades' => [100, 200, 300, 500, 1000, 2000], 'peso' => 12, 'gramos' => 5, 'despues' => [],
        ],
        'Papel fotográfico' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Papel fotográfico satinado', 'dias' => 1, 'minimo' => 1,
            'escalas' => [[1, 9, 950], [10, 49, 780], [50, null, 620]], 'colores' => ['Full color fotográfico'],
            'valores' => ['medida' => 'Carta (21.6 × 27.9 cm)', 'papel' => 'Fotográfico satinado 240 g', 'caras' => '1 cara', 'acabado' => 'Satinado'],
            'mockup' => false, 'detalle' => 'Digital · Full color fotográfico',
            'descripciones' => ['Impresiones en papel fotográfico', 'Fotografías para exhibición', 'Fotos de graduación'], 'cantidades' => [10, 20, 30, 50, 100], 'peso' => 5, 'gramos' => 8,
        ],
        'Photobooks' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Papel fotográfico satinado, tapa dura de 25 hojas', 'dias' => 5, 'minimo' => 1,
            'escalas' => [[1, 4, 50000], [5, 19, 46000], [20, null, 42000]], 'colores' => ['Full color fotográfico'],
            'valores' => ['medida' => '21 × 21 cm, 25 hojas', 'papel' => 'Fotográfico satinado 200 g', 'caras' => '2 caras', 'acabado' => 'Tapa dura laminada'],
            'mockup' => true, 'detalle' => 'Digital · Photobook de 25 hojas',
            'descripciones' => ['Photobook de 25 hojas', 'Photobook de boda', 'Photobook de graduación', 'Photobook de aniversario'], 'cantidades' => [1, 2, 3, 5, 10], 'peso' => 4, 'gramos' => 700, 'despues' => ['Encuadernadora'], 'esfuerzo' => 12,
        ],
        'Stickers cuadrados y redondos' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Vinil adhesivo blanco', 'dias' => 2, 'minimo' => 1,
            'escalas' => [[1, 9, 2500], [10, 49, 2100], [50, 199, 1700], [200, null, 1400]], 'colores' => ['Full color'],
            'valores' => ['medida' => 'Hoja carta con stickers troquelados', 'papel' => 'Vinil adhesivo', 'caras' => '1 cara', 'acabado' => 'Troquelado cuadrado o redondo'],
            'mockup' => true, 'detalle' => 'Digital · Full color en vinil',
            'descripciones' => ['Hojas de stickers redondos', 'Hojas de stickers cuadrados', 'Stickers para empaque'], 'cantidades' => [2, 3, 5, 10, 20, 50], 'peso' => 14, 'gramos' => 12,
        ],
        'Etiquetas' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Papel adhesivo couché', 'dias' => 3, 'minimo' => 100,
            'escalas' => [[100, 499, 120], [500, 999, 85], [1000, 4999, 55], [5000, null, 38]], 'colores' => ['Full color'],
            'valores' => ['medida' => '5 × 5 cm', 'papel' => 'Adhesivo couché', 'caras' => '1 cara', 'acabado' => 'Corte individual'],
            'mockup' => true, 'detalle' => 'Digital · Full color',
            'descripciones' => ['Etiquetas para producto', 'Etiquetas para frascos', 'Etiquetas de envío'], 'cantidades' => [100, 250, 500, 1000, 2000, 5000], 'peso' => 10, 'gramos' => 2,
        ],
        'Tarjetas PVC' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'PVC blanco 0.76 mm', 'dias' => 3, 'minimo' => 1,
            'escalas' => [[1, 9, 2500], [10, 49, 1800], [50, 199, 1300], [200, null, 1000]], 'colores' => ['Full color 4×4'],
            'valores' => ['medida' => '8.6 × 5.4 cm', 'papel' => 'PVC 0.76 mm', 'caras' => '2 caras', 'acabado' => 'Esquinas redondeadas'],
            'mockup' => true, 'detalle' => 'Digital · Full color en PVC',
            'descripciones' => ['Carnets de PVC', 'Tarjetas de membresía en PVC', 'Gafetes de PVC'], 'cantidades' => [10, 20, 50, 100, 200], 'peso' => 7, 'gramos' => 6, 'despues' => [],
        ],
        'Calendarios de escritorio' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Cartulina 12 pt, base triangular', 'dias' => 4, 'minimo' => 10,
            'escalas' => [[10, 24, 3800], [25, 99, 3000], [100, null, 2400]], 'colores' => ['Full color 4×4'],
            'valores' => ['medida' => '15 × 20 cm', 'papel' => 'Cartulina 12 pt', 'caras' => '2 caras', 'acabado' => 'Base triangular'],
            'mockup' => true, 'detalle' => 'Digital · Full color 4×4',
            'descripciones' => ['Calendarios de escritorio {año}', 'Calendarios de escritorio para clientes {año}'], 'cantidades' => [12, 25, 50, 100], 'peso' => 5, 'gramos' => 120, 'esfuerzo' => 3,
        ],
        'Block de notas' => [
            'categoria' => 'Impresión digital', 'maquina' => 'Impresora digital de producción', 'sustrato' => 'Papel bond 75 g, 50 hojas, pegado en cabeza', 'dias' => 4, 'minimo' => 25,
            'escalas' => [[25, 49, 2200], [50, 99, 1750], [100, 249, 1400], [250, null, 1100]], 'colores' => ['Full color 4×0'],
            'valores' => ['medida' => 'Media carta (14 × 21.6 cm)', 'papel' => 'Bond 75 g', 'caras' => '1 cara', 'acabado' => 'Pegado en cabeza'],
            'mockup' => true, 'detalle' => 'Digital · Full color 4×0',
            'descripciones' => ['Blocks de notas con logo', 'Blocks de notas para escritorio'], 'cantidades' => [25, 50, 100, 200, 300], 'peso' => 7, 'gramos' => 150, 'despues' => ['Guillotina'], 'esfuerzo' => 3,
        ],

        // Corte, laminado y acabados: laminado, corte y encuadernado en las tiendas; el resto, en la planta.
        'Laminados' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Laminadora', 'sustrato' => 'Película mate o brillante de 125 micras', 'dias' => 1, 'minimo' => 1,
            'escalas' => [[1, 24, 600], [25, 99, 450], [100, 499, 300], [500, null, 200]], 'colores' => [],
            'valores' => ['medida' => 'Hasta A3', 'acabado' => 'Laminado mate o brillante'],
            'mockup' => false, 'detalle' => 'Acabado · Laminado',
            'descripciones' => ['Laminado mate', 'Laminado brillante', 'Laminado de afiches'], 'cantidades' => [10, 25, 50, 100, 300, 500], 'peso' => 6, 'gramos' => 3,
        ],
        'Corte y refilado' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Guillotina', 'sustrato' => 'Corte con guillotina programable', 'dias' => 1, 'minimo' => 1,
            'escalas' => [[1, 99, 120], [100, 499, 70], [500, 999, 45], [1000, null, 30]], 'colores' => [],
            'valores' => ['medida' => 'Según el pedido', 'acabado' => 'Refilado a sangre'],
            'mockup' => false, 'detalle' => 'Acabado · Corte',
            'descripciones' => ['Corte y refilado', 'Corte a medida'], 'cantidades' => [100, 250, 500, 1000, 2000], 'peso' => 4, 'gramos' => 0,
        ],
        'Encuadernado y anillado' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Encuadernadora', 'sustrato' => 'Anillado o lomo encolado', 'dias' => 2, 'minimo' => 1,
            'escalas' => [[1, 9, 2500], [10, 49, 1800], [50, null, 1300]], 'colores' => [],
            'valores' => ['medida' => 'Hasta A4', 'acabado' => 'Anillado o lomo encolado'],
            'mockup' => false, 'detalle' => 'Acabado · Encuadernado',
            'descripciones' => ['Tesis y proyectos anillados', 'Informes encuadernados', 'Manuales encuadernados'], 'cantidades' => [1, 5, 10, 20, 50], 'peso' => 5, 'gramos' => 100,
        ],
        'Plegado' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Plegadora', 'sustrato' => 'Plegado en máquina', 'dias' => 2, 'minimo' => 100,
            'escalas' => [[100, 499, 30], [500, 1999, 18], [2000, null, 12]], 'colores' => [],
            'valores' => ['medida' => 'Hasta carta', 'acabado' => 'Plegado en tres, en dos o en acordeón'],
            'mockup' => false, 'detalle' => 'Acabado · Plegado',
            'descripciones' => ['Plegado de trifoliares', 'Plegado de bifoliares', 'Plegado de volantes'], 'cantidades' => [250, 500, 1000, 2000, 5000], 'peso' => 3, 'gramos' => 0,
        ],
        'Impresión con foil' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Máquina de foil', 'sustrato' => 'Foil dorado, plata o de color', 'dias' => 4, 'minimo' => 100,
            'escalas' => [[100, 249, 380], [250, 999, 260], [1000, null, 170]], 'colores' => [],
            'valores' => ['medida' => 'Hasta 40 × 55 cm', 'acabado' => 'Foil dorado o plata'],
            'mockup' => true, 'detalle' => 'Acabado · Foil',
            'descripciones' => ['Tarjetas con foil dorado', 'Impresión con foil en cajas', 'Invitaciones con foil'], 'cantidades' => [100, 200, 500, 1000, 2000], 'peso' => 7, 'gramos' => 1,
        ],
        'Acabado holográfico' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Máquina de foil', 'sustrato' => 'Foil o laminado holográfico', 'dias' => 4, 'minimo' => 100,
            'escalas' => [[100, 499, 450], [500, 1999, 310], [2000, null, 210]], 'colores' => [],
            'valores' => ['medida' => 'Hasta 40 × 55 cm', 'acabado' => 'Holográfico'],
            'mockup' => true, 'detalle' => 'Acabado · Holográfico',
            'descripciones' => ['Acabado holográfico en etiquetas', 'Acabado holográfico en empaques'], 'cantidades' => [100, 250, 500, 1000, 2000], 'peso' => 3, 'gramos' => 1,
        ],
        'Tarjetas troqueladas' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Troqueladora', 'sustrato' => 'Cartulina 12 pt troquelada', 'dias' => 5, 'minimo' => 100,
            'escalas' => [[100, 249, 190], [250, 999, 130], [1000, null, 95]], 'colores' => [],
            'valores' => ['medida' => 'Según el troquel', 'acabado' => 'Troquel con forma'],
            'mockup' => true, 'detalle' => 'Acabado · Troquelado',
            'descripciones' => ['Tarjetas troqueladas con forma', 'Tarjetas troqueladas de invitación'], 'cantidades' => [100, 200, 500, 1000, 2000], 'peso' => 5, 'gramos' => 4,
        ],
        'Cajas para alimentos' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Troqueladora', 'sustrato' => 'Cartulina dúplex 350 g, apta para alimentos', 'dias' => 7, 'minimo' => 100,
            'escalas' => [[100, 249, 950], [250, 999, 690], [1000, 2999, 520], [3000, null, 410]], 'colores' => [],
            'valores' => ['medida' => 'Según el troquel', 'acabado' => 'Troquelado y pegado'],
            'mockup' => true, 'detalle' => 'Acabado · Troquelado y pegado',
            'descripciones' => ['Cajas para alimentos', 'Cajas para pizza y comida rápida', 'Cajas para pastelería'], 'cantidades' => [100, 250, 500, 1000, 2000, 3000], 'peso' => 9, 'gramos' => 60, 'esfuerzo' => 2,
        ],
        'Cajas con foil' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Troqueladora', 'sustrato' => 'Cartulina dúplex 350 g con foil', 'dias' => 8, 'minimo' => 100,
            'escalas' => [[100, 249, 1500], [250, 999, 1100], [1000, null, 850]], 'colores' => [],
            'valores' => ['medida' => 'Según el troquel', 'acabado' => 'Troquelado, pegado y foil'],
            'mockup' => true, 'detalle' => 'Acabado · Troquelado y foil',
            'descripciones' => ['Cajas con foil dorado', 'Cajas de regalo con foil'], 'cantidades' => [100, 250, 500, 1000], 'peso' => 4, 'gramos' => 80, 'esfuerzo' => 2,
        ],
        'Empaques para productos' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Troqueladora', 'sustrato' => 'Cartulina dúplex 350 g', 'dias' => 8, 'minimo' => 250,
            'escalas' => [[250, 999, 640], [1000, 4999, 450], [5000, null, 340]], 'colores' => [],
            'valores' => ['medida' => 'Según el troquel', 'acabado' => 'Troquelado y pegado'],
            'mockup' => true, 'detalle' => 'Acabado · Troquelado y pegado',
            'descripciones' => ['Empaques para productos', 'Empaques para cosméticos', 'Empaques para alimentos secos'], 'cantidades' => [250, 500, 1000, 3000, 5000], 'peso' => 6, 'gramos' => 50, 'esfuerzo' => 2,
        ],
        'Portavasos' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Troqueladora', 'sustrato' => 'Cartón para portavasos de 1 mm', 'dias' => 5, 'minimo' => 250,
            'escalas' => [[250, 999, 98], [1000, 4999, 66], [5000, null, 48]], 'colores' => [],
            'valores' => ['medida' => '9 cm de diámetro', 'acabado' => 'Troquelado redondo'],
            'mockup' => true, 'detalle' => 'Acabado · Troquelado',
            'descripciones' => ['Portavasos con logo', 'Portavasos para cafetería'], 'cantidades' => [250, 500, 1000, 2000, 5000], 'peso' => 6, 'gramos' => 4,
        ],
        'Organizadores' => [
            'categoria' => 'Corte, laminado y acabados', 'maquina' => 'Troqueladora', 'sustrato' => 'Cartón corrugado troquelado', 'dias' => 6, 'minimo' => 25,
            'escalas' => [[25, 99, 2900], [100, 299, 2300], [300, null, 1900]], 'colores' => [],
            'valores' => ['medida' => '20 × 15 × 10 cm', 'acabado' => 'Troquelado y armado'],
            'mockup' => true, 'detalle' => 'Acabado · Troquelado',
            'descripciones' => ['Organizadores de escritorio', 'Organizadores promocionales'], 'cantidades' => [25, 50, 100, 200, 300], 'peso' => 3, 'gramos' => 120, 'esfuerzo' => 2,
        ],

        // Litografía offset: solo la planta.
        'Volantes en offset' => [
            'categoria' => 'Litografía offset', 'maquina' => 'Prensa offset de 4 colores', 'sustrato' => 'Papel couché 115 g', 'dias' => 5, 'minimo' => 1000,
            'escalas' => [[1000, 2499, 38], [2500, 4999, 26], [5000, 9999, 18], [10000, null, 13]], 'colores' => ['Full color 4×0', 'Full color 4×4', '2 tintas'],
            'valores' => ['medida' => 'Carta (21.6 × 27.9 cm)', 'papel' => 'Couché 115 g', 'tintas' => '4×0', 'acabado' => 'Sin acabado'],
            'mockup' => true, 'detalle' => 'Offset · 4×0',
            'descripciones' => ['Volantes promocionales', 'Volantes de campaña', 'Volantes de lanzamiento'], 'cantidades' => [1000, 2000, 3000, 5000, 10000, 20000], 'peso' => 14, 'gramos' => 4,
        ],
        'Trifoliares en offset' => [
            'categoria' => 'Litografía offset', 'maquina' => 'Prensa offset de 4 colores', 'sustrato' => 'Papel couché 150 g, plegado en tres', 'dias' => 6, 'minimo' => 1000,
            'escalas' => [[1000, 2499, 118], [2500, 4999, 84], [5000, null, 64]], 'colores' => ['Full color 4×4'],
            'valores' => ['medida' => 'Carta cerrado a tercio', 'papel' => 'Couché 150 g', 'tintas' => '4×4', 'acabado' => 'Plegado en tres'],
            'mockup' => true, 'detalle' => 'Offset · 4×4',
            'descripciones' => ['Trifoliares institucionales', 'Trifoliares de productos', 'Trifoliares de campaña'], 'cantidades' => [1000, 2000, 3000, 5000, 10000], 'peso' => 8, 'gramos' => 9, 'despues' => ['Plegadora', 'Guillotina'], 'esfuerzo' => 1.5,
        ],
        'Bifoliares en offset' => [
            'categoria' => 'Litografía offset', 'maquina' => 'Prensa offset de 4 colores', 'sustrato' => 'Papel couché 150 g, doblado a la mitad', 'dias' => 6, 'minimo' => 1000,
            'escalas' => [[1000, 2499, 88], [2500, 4999, 64], [5000, null, 49]], 'colores' => ['Full color 4×4'],
            'valores' => ['medida' => 'Carta cerrado a media carta', 'papel' => 'Couché 150 g', 'tintas' => '4×4', 'acabado' => 'Plegado a la mitad'],
            'mockup' => true, 'detalle' => 'Offset · 4×4',
            'descripciones' => ['Bifoliares institucionales', 'Bifoliares de servicios'], 'cantidades' => [1000, 2000, 3000, 5000, 10000], 'peso' => 6, 'gramos' => 8, 'despues' => ['Plegadora', 'Guillotina'], 'esfuerzo' => 1.5,
        ],
        'Afiches en offset' => [
            'categoria' => 'Litografía offset', 'maquina' => 'Prensa offset de 4 colores', 'sustrato' => 'Papel couché 150 g, 43 × 56 cm', 'dias' => 6, 'minimo' => 500,
            'escalas' => [[500, 999, 260], [1000, 2499, 185], [2500, null, 135]], 'colores' => ['Full color 4×0'],
            'valores' => ['medida' => '43 × 56 cm', 'papel' => 'Couché 150 g', 'tintas' => '4×0', 'acabado' => 'Sin acabado'],
            'mockup' => true, 'detalle' => 'Offset · 4×0',
            'descripciones' => ['Afiches de campaña', 'Afiches de temporada', 'Afiches promocionales'], 'cantidades' => [500, 1000, 2000, 3000], 'peso' => 5, 'gramos' => 25,
        ],
        'Calendarios de pared' => [
            'categoria' => 'Litografía offset', 'maquina' => 'Prensa offset de 4 colores', 'sustrato' => 'Papel couché 150 g, 13 hojas, con argolla', 'dias' => 10, 'minimo' => 100,
            'escalas' => [[100, 249, 1850], [250, 499, 1450], [500, 999, 1150], [1000, null, 920]], 'colores' => ['Full color 4×4'],
            'valores' => ['medida' => '28 × 43 cm abierto', 'papel' => 'Couché 150 g, 13 hojas', 'tintas' => '4×4', 'acabado' => 'Argolla y colgador'],
            'mockup' => true, 'detalle' => 'Offset · 4×4',
            'descripciones' => ['Calendarios de pared {año}', 'Calendarios corporativos {año}', 'Calendarios de pared para clientes {año}'], 'cantidades' => [100, 200, 300, 500, 1000], 'peso' => 9, 'gramos' => 250, 'despues' => ['Guillotina', 'Encuadernadora'], 'esfuerzo' => 6,
        ],
        'Agendas' => [
            'categoria' => 'Litografía offset', 'maquina' => 'Prensa offset de 4 colores', 'sustrato' => 'Papel bond 75 g interior, tapa dura', 'dias' => 12, 'minimo' => 25,
            'escalas' => [[25, 49, 8200], [50, 99, 7000], [100, 299, 5900], [300, null, 5000]], 'colores' => ['Full color 4×4'],
            'valores' => ['medida' => 'Media carta (14 × 21.6 cm)', 'papel' => 'Bond 75 g interior', 'tintas' => '4×4', 'acabado' => 'Tapa dura y cinta marcadora'],
            'mockup' => true, 'detalle' => 'Offset · 4×4',
            'descripciones' => ['Agendas {año} con logo', 'Agendas corporativas {año}', 'Agendas {año} para el personal'], 'cantidades' => [25, 50, 100, 200, 300], 'peso' => 5, 'gramos' => 450, 'despues' => ['Guillotina', 'Encuadernadora'], 'esfuerzo' => 12,
        ],
        'Entradas' => [
            'categoria' => 'Litografía offset', 'maquina' => 'Prensa offset de 2 colores', 'sustrato' => 'Papel bond 75 g, numeradas', 'dias' => 5, 'minimo' => 500,
            'escalas' => [[500, 999, 58], [1000, 4999, 32], [5000, null, 21]], 'colores' => ['2 tintas'],
            'valores' => ['medida' => '6 × 18 cm con talón', 'papel' => 'Bond 75 g numerado', 'tintas' => '2×0', 'acabado' => 'Numeración y perforado'],
            'mockup' => true, 'detalle' => 'Offset · 2×0',
            'descripciones' => ['Entradas numeradas para evento', 'Boletos de rifa', 'Entradas para concierto'], 'cantidades' => [500, 1000, 2000, 3000, 5000], 'peso' => 6, 'gramos' => 3, 'esfuerzo' => 1.5,
        ],
        'Hojas membretadas en offset' => [
            'categoria' => 'Litografía offset', 'maquina' => 'Prensa offset de 4 colores', 'sustrato' => 'Papel bond 90 g', 'dias' => 5, 'minimo' => 1000,
            'escalas' => [[1000, 2499, 48], [2500, 4999, 34], [5000, null, 26]], 'colores' => ['Full color 4×0'],
            'valores' => ['medida' => 'Carta (21.6 × 27.9 cm)', 'papel' => 'Bond 90 g', 'tintas' => '4×0', 'acabado' => 'Sin acabado'],
            'mockup' => true, 'detalle' => 'Offset · 4×0',
            'descripciones' => ['Hojas membretadas', 'Papelería corporativa'], 'cantidades' => [1000, 2000, 3000, 5000], 'peso' => 6, 'gramos' => 5,
        ],

        // Gran formato: solo la planta.
        'Planos' => [
            'categoria' => 'Gran formato', 'maquina' => 'Plotter de impresión', 'sustrato' => 'Papel bond 75 g, rollo de 61 cm', 'dias' => 1, 'minimo' => 1,
            'escalas' => [[1, 4, 1200], [5, 19, 900], [20, 49, 750], [50, null, 600]], 'colores' => ['Blanco y negro', 'Full color'],
            'valores' => ['medida' => 'Hasta 61 × 91 cm', 'material' => 'Papel bond 75 g', 'acabado' => 'Sin acabado'],
            'mockup' => false, 'detalle' => 'Plotter · Papel bond',
            'descripciones' => ['Impresión de planos', 'Planos de arquitectura', 'Planos de instalaciones'], 'cantidades' => [1, 2, 5, 10, 20, 40], 'peso' => 12, 'gramos' => 40, 'despues' => [],
        ],
        'Afiches en gran formato' => [
            'categoria' => 'Gran formato', 'maquina' => 'Plotter de impresión', 'sustrato' => 'Papel fotográfico de 61 × 91 cm', 'dias' => 2, 'minimo' => 1,
            'escalas' => [[1, 4, 6500], [5, 19, 5200], [20, null, 4200]], 'colores' => ['Full color'],
            'valores' => ['medida' => '61 × 91 cm', 'material' => 'Papel fotográfico', 'acabado' => 'Sin acabado'],
            'mockup' => true, 'detalle' => 'Plotter · Papel fotográfico',
            'descripciones' => ['Afiches de 61 × 91 para vitrina', 'Afiches grandes para evento'], 'cantidades' => [1, 2, 5, 10, 20], 'peso' => 7, 'gramos' => 120, 'despues' => [],
        ],
        'Lonas publicitarias' => [
            'categoria' => 'Gran formato', 'maquina' => 'Plotter de impresión', 'sustrato' => 'Lona front 13 oz con ojetes', 'dias' => 3, 'minimo' => 1,
            'escalas' => [[1, 2, 28000], [3, 9, 24000], [10, null, 20000]], 'colores' => ['Full color'],
            'valores' => ['medida' => '1 × 2 m', 'material' => 'Lona front 13 oz', 'acabado' => 'Dobladillo y ojetes'],
            'mockup' => true, 'detalle' => 'Plotter · Lona 13 oz',
            'descripciones' => ['Lonas publicitarias', 'Lonas para fachada', 'Lonas para evento'], 'cantidades' => [1, 2, 3, 5, 10], 'peso' => 9, 'gramos' => 2200, 'despues' => [],
        ],
        'Impresión UV en material rígido' => [
            'categoria' => 'Gran formato', 'maquina' => 'Impresora UV de cama plana', 'sustrato' => 'PVC espumado de 3 mm', 'dias' => 4, 'minimo' => 1,
            'escalas' => [[1, 4, 22000], [5, 19, 18500], [20, null, 15500]], 'colores' => ['Full color + blanco'],
            'valores' => ['medida' => '60 × 90 cm', 'material' => 'PVC espumado 3 mm', 'acabado' => 'Corte recto'],
            'mockup' => true, 'detalle' => 'UV · PVC espumado',
            'descripciones' => ['Letreros en PVC espumado', 'Rótulos en PVC para local', 'Señalética en material rígido'], 'cantidades' => [1, 2, 4, 6, 10, 20], 'peso' => 5, 'gramos' => 1500, 'despues' => [],
        ],
        'Stickers y etiquetas de corte' => [
            'categoria' => 'Gran formato', 'maquina' => 'Plotter de corte', 'sustrato' => 'Vinil adhesivo con corte de contorno', 'dias' => 2, 'minimo' => 10,
            'escalas' => [[10, 49, 900], [50, 199, 700], [200, 999, 520], [1000, null, 380]], 'colores' => ['Vinil de color'],
            'valores' => ['medida' => 'Hasta 10 × 10 cm', 'material' => 'Vinil adhesivo', 'acabado' => 'Corte de contorno'],
            'mockup' => true, 'detalle' => 'Plotter de corte · Vinil',
            'descripciones' => ['Stickers de corte', 'Etiquetas con corte de contorno', 'Rótulos pequeños en vinil'], 'cantidades' => [10, 25, 50, 100, 300, 500], 'peso' => 7, 'gramos' => 8, 'despues' => [],
        ],
    ];

    /**
     * Siembra en la sucursal las categorías y servicios de las técnicas que trabaja, solo los que
     * puede producir con sus máquinas, y deja los servicios en `$plaza->servicios`. Va después de
     * sembrar las máquinas.
     */
    public function sembrar(Plaza $plaza): void
    {
        $tallerId = $plaza->taller->getKey();
        $caracteristicas = Caracteristica::query()->pluck('id', 'clave');
        $tiposDeMaquina = array_unique(array_map(static fn (MaquinaSembrada $maquina): string => $maquina->tipo, $plaza->maquinas));
        $año = $plaza->ahora->addMonths(3)->year;
        $ahora = now();
        $orden = 0;

        foreach (self::CATEGORIAS as $nombreDeCategoria => $tecnica) {
            $servicios = array_filter(
                self::SERVICIOS,
                static fn (array $datos): bool => $datos['categoria'] === $nombreDeCategoria && in_array($datos['maquina'], $tiposDeMaquina, true),
            );

            if (! $plaza->sucursal->ofrece($tecnica) || $servicios === []) {
                continue;
            }

            $categoria = Categoria::query()->create([
                'taller_id' => $tallerId,
                'tecnica_id' => $plaza->tecnicas[$tecnica],
                'nombre' => $nombreDeCategoria,
                'orden' => $orden++,
            ]);

            $claves = CaracteristicasPorDefecto::para($tecnica);

            DB::table('catalogo.categoria_caracteristica')->insert(array_map(
                static fn (string $clave, int $posicion): array => [
                    'taller_id' => $tallerId,
                    'categoria_id' => $categoria->getKey(),
                    'caracteristica_id' => $caracteristicas[$clave],
                    'orden' => $posicion + 1,
                ],
                $claves,
                array_keys($claves),
            ));

            foreach ($servicios as $nombre => $datos) {
                $valores = array_intersect_key($datos['valores'], array_flip($claves));

                $servicio = Servicio::query()->create([
                    'taller_id' => $tallerId,
                    'categoria_id' => $categoria->getKey(),
                    'nombre' => $nombre,
                    'tipo_producto' => self::TIPO_DE_PRODUCTO,
                    'sustrato' => $datos['sustrato'],
                    'dias_produccion' => $datos['dias'],
                    'cantidad_minima' => $datos['minimo'],
                    'activo' => true,
                    'colores' => $datos['colores'],
                    'tallas' => [],
                    'valores_caracteristicas' => $valores,
                    'requiere_mockup' => $datos['mockup'],
                    'cobrar_tinta_adicional' => false,
                    'respetar_minimo' => $datos['minimo'] > 1,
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
                    $datos['escalas'],
                    array_keys($datos['escalas']),
                ));

                $plaza->servicios[$nombre] = new ServicioDelCatalogo(
                    id: $servicio->getKey(),
                    nombre: $nombre,
                    tecnica: $tecnica,
                    maquina: $datos['maquina'],
                    escalas: $datos['escalas'],
                    minimo: $datos['minimo'],
                    requiereMockup: $datos['mockup'],
                    detalle: $datos['detalle'],
                    descripciones: array_map(static fn (string $texto): string => str_replace('{año}', (string) $año, $texto), $datos['descripciones']),
                    cantidades: $datos['cantidades'],
                    peso: $datos['peso'],
                    gramos: $datos['gramos'],
                    valores: $valores,
                    esfuerzo: (float) ($datos['esfuerzo'] ?? 1.0),
                    despues: $datos['despues'] ?? self::ACABADO_POR_DEFECTO[$tecnica] ?? [],
                );
            }
        }
    }
}
