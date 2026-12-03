<?php

namespace Database\Seeders\VisionDigital;

use App\Models\Plataforma\TallerHorario;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Services\Produccion\TiposDeMaquina;

/**
 * Las máquinas de cada sucursal según lo que produce, la capacidad semanal
 * que declara por técnica y su horario de producción. Las horas de cada día
 * salen de lo que dan sus máquinas activas. La Planta Litográfica es el centro
 * de producción pesado (offset, gran formato y acabados, y también digital);
 * las tiendas producen digital y pequeño formato en el mostrador.
 *
 * Los nombres comerciales son genéricos: ninguna marca de equipos es real.
 */
final class Planta
{
    /**
     * Sucursal → máquinas: nombre, nombre corto, técnica, tipo, unidades, piezas por hora,
     * horas por semana, valores de su ficha técnica y, si está parada, [días desde que paró, nota].
     *
     * @var array<string, list<array<int, mixed>>>
     */
    private const MAQUINAS = [
        'planta' => [
            ['Prensa offset 4 colores 52 × 74 cm', 'Offset 4C', 'offset', 'Prensa offset de 4 colores', 2, 7_000, 44, ['52 × 74 cm', '4 (CMYK)', '10,000 pliegos/h', '350 g']],
            ['Prensa offset 2 colores 36 × 52 cm', 'Offset 2C', 'offset', 'Prensa offset de 2 colores', 1, 5_500, 32, ['36 × 52 cm', '2 (1 + 1 o pantone)', '8,000 pliegos/h', '300 g']],
            ['Procesadora de planchas CTP', 'CTP', 'offset', 'Procesadora de planchas (CTP)', 1, 12, 16, ['56 × 80 cm', '4 planchas por ciclo', '12 planchas/h', 'Aluminio de 0.15 mm']],
            ['Impresora digital de producción 33 × 48 cm', 'Digital prod.', 'digital', 'Impresora digital de producción', 1, 3_000, 32, ['33 × 48.7 cm', '1,200 dpi', '70 pág/min', '350 g']],
            ['Plotter de impresión 160 cm', 'Plotter 160', 'gran_formato', 'Plotter de impresión', 1, 40, 32, ['160 cm', 'CMYK + 2 claros', '1,440 dpi', 'Lona, vinil, papel y tela']],
            ['Impresora UV de cama plana 2.5 × 1.3 m', 'UV plana', 'gran_formato', 'Impresora UV de cama plana', 1, 14, 24, ['2.5 × 1.3 m', 'CMYK + blanco + barniz', '1,200 dpi', 'PVC, acrílico, madera y cartón']],
            ['Plotter de corte 120 cm', 'Corte 120', 'gran_formato', 'Plotter de corte', 1, 80, 16, ['120 cm', 'No aplica (corte)', 'Corte con registro óptico', 'Vinil, reflectivo y papel']],
            ['Guillotina programable 92 cm', 'Guillotina', 'acabados', 'Guillotina', 1, 3_000, 36, ['92 cm', 'Pila de hasta 8 cm', '45 cortes/min', '1']],
            ['Laminadora 66 cm', 'Laminadora', 'acabados', 'Laminadora', 1, 900, 30, ['66 cm', 'Película mate, brillante y holográfica', '8 m/min', '1']],
            ['Troqueladora plana 50 × 70 cm', 'Troqueladora', 'acabados', 'Troqueladora', 1, 1_800, 32, ['50 × 70 cm', 'Hasta 25 toneladas', '2,500 golpes/h', '2']],
            ['Máquina de foil 40 × 55 cm', 'Foil', 'acabados', 'Máquina de foil', 1, 1_200, 24, ['40 × 55 cm', 'Foil dorado, plata y holográfico', '1,200 golpes/h', '1']],
            ['Plegadora de hojas 52 × 74 cm', 'Plegadora', 'acabados', 'Plegadora', 1, 6_000, 20, ['52 × 74 cm', 'Hasta 4 dobleces', '8,000 hojas/h', '1']],
            ['Encuadernadora de lomo 33 cm', 'Encuadernadora', 'acabados', 'Encuadernadora', 1, 150, 16, ['33 cm', 'Lomo de hasta 40 mm', '150 libros/h', '2']],
        ],
        'majadas' => [
            ['Impresora digital de producción 33 × 48 cm', 'Digital prod.', 'digital', 'Impresora digital de producción', 2, 3_000, 36, ['33 × 48.7 cm', '1,200 dpi', '70 pág/min', '350 g']],
            ['Impresora láser a color A3', 'Láser color', 'digital', 'Impresora láser a color', 1, 1_500, 24, ['A3', '1,200 dpi', '35 pág/min', '300 g']],
            ['Fotocopiadora de producción A3', 'Fotocopiadora', 'digital', 'Fotocopiadora de producción', 1, 4_500, 24, ['A3', '600 dpi', '90 pág/min', '250 g']],
            ['Guillotina de 52 cm', 'Guillotina', 'acabados', 'Guillotina', 1, 2_500, 24, ['52 cm', 'Pila de hasta 5 cm', '30 cortes/min', '1']],
            ['Laminadora 33 cm', 'Laminadora', 'acabados', 'Laminadora', 1, 600, 24, ['33 cm', 'Película mate y brillante', '5 m/min', '1']],
            ['Encuadernadora de escritorio', 'Encuadernadora', 'acabados', 'Encuadernadora', 1, 60, 12, ['A4', 'Lomo de hasta 25 mm', '60 libros/h', '1']],
        ],
        'cayala' => [
            ['Impresora digital de producción 33 × 48 cm', 'Digital prod.', 'digital', 'Impresora digital de producción', 1, 3_000, 40, ['33 × 48.7 cm', '1,200 dpi', '70 pág/min', '350 g']],
            ['Impresora láser a color A3', 'Láser color', 'digital', 'Impresora láser a color', 1, 1_500, 24, ['A3', '1,200 dpi', '35 pág/min', '300 g']],
            ['Fotocopiadora de producción A3', 'Fotocopiadora', 'digital', 'Fotocopiadora de producción', 1, 4_500, 24, ['A3', '600 dpi', '90 pág/min', '250 g']],
            ['Guillotina de 52 cm', 'Guillotina', 'acabados', 'Guillotina', 1, 2_500, 20, ['52 cm', 'Pila de hasta 5 cm', '30 cortes/min', '1']],
            ['Laminadora 33 cm', 'Laminadora', 'acabados', 'Laminadora', 1, 600, 20, ['33 cm', 'Película mate y brillante', '5 m/min', '1']],
            ['Encuadernadora de escritorio', 'Encuadernadora', 'acabados', 'Encuadernadora', 1, 60, 12, ['A4', 'Lomo de hasta 25 mm', '60 libros/h', '1']],
        ],
        'vistahermosa' => [
            ['Impresora digital de producción 33 × 48 cm', 'Digital prod.', 'digital', 'Impresora digital de producción', 1, 3_000, 36, ['33 × 48.7 cm', '1,200 dpi', '70 pág/min', '350 g']],
            ['Impresora láser a color A3', 'Láser color', 'digital', 'Impresora láser a color', 1, 1_500, 24, ['A3', '1,200 dpi', '35 pág/min', '300 g'], [5, 'Esperando el fusor nuevo']],
            ['Fotocopiadora de producción A3', 'Fotocopiadora', 'digital', 'Fotocopiadora de producción', 1, 4_500, 20, ['A3', '600 dpi', '90 pág/min', '250 g']],
            ['Guillotina de 52 cm', 'Guillotina', 'acabados', 'Guillotina', 1, 2_500, 16, ['52 cm', 'Pila de hasta 5 cm', '30 cortes/min', '1']],
            ['Laminadora 33 cm', 'Laminadora', 'acabados', 'Laminadora', 1, 600, 16, ['33 cm', 'Película mate y brillante', '5 m/min', '1']],
        ],
    ];

    /** Límites de trabajo que se anotan en la capacidad de cada técnica. */
    private const LIMITES = [
        'offset' => [['Formato máx.', '52 × 74 cm'], ['Colores', '4 + pantone'], ['Mín. por pedido', '1,000 pzas']],
        'digital' => [['Formato máx.', '33 × 48 cm'], ['Gramaje máx.', '350 g'], ['Compra mínima', 'Q 50']],
        'gran_formato' => [['Ancho máx.', '160 cm'], ['Materiales', 'Lona, vinil, PVC y papel'], ['Mín. por pedido', '1 pza']],
        'acabados' => [['Formato máx.', '52 × 74 cm'], ['Corte máx.', '92 cm'], ['Mín. por pedido', '100 pzas']],
    ];

    /** Sin pedidos con qué medirla, la capacidad declarada es esta parte de lo que rinden las máquinas. */
    private const FRACCION_DECLARADA = 0.10;

    /**
     * Siembra máquinas y horario y deja las máquinas en `$plaza->maquinas`.
     */
    public function sembrar(Plaza $plaza): void
    {
        $tallerId = $plaza->taller->getKey();
        $hoy = $plaza->hoy();
        $semanal = 0;

        foreach (self::MAQUINAS[$plaza->sucursal->clave] as $fila) {
            [$nombre, $corto, $tecnica, $tipo, $cantidad, $piezas, $horas, $valores] = $fila;
            $parada = $fila[8] ?? null;

            $maquina = Maquina::query()->create([
                'taller_id' => $tallerId,
                'tecnica_id' => $plaza->tecnicas[$tecnica],
                'nombre' => $nombre,
                'nombre_corto' => $corto,
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'activa' => $parada === null,
                'piezas_por_hora' => $piezas,
                'horas_por_semana' => $horas,
                'especificaciones' => array_map(
                    static fn (string $etiqueta, string $valor): array => [$etiqueta, $valor],
                    TiposDeMaquina::etiquetasDeEspecificacion($tecnica, $tipo),
                    $valores,
                ),
                'mantenimiento_desde' => $parada !== null ? $hoy->subDays($parada[0])->toDateString() : null,
                'nota_mantenimiento' => $parada[1] ?? null,
            ]);

            $sembrada = new MaquinaSembrada($maquina->getKey(), $nombre, $tecnica, $tipo, $cantidad, $piezas, $horas, $parada === null);
            $plaza->maquinas[] = $sembrada;

            if ($sembrada->activa) {
                $semanal += $sembrada->capacidadSemanal();
            }
        }

        $this->horario($plaza, $semanal);
    }

    /**
     * La capacidad semanal de cada técnica: lo que de verdad salió de la sucursal en las últimas
     * cuatro semanas (las piezas de los pedidos entregados) y lo que declara, que es esa
     * medición entre el uso que le da la sucursal: la planta produce más de lo que declaró y
     * Vista Hermosa usa menos de la mitad. Va después de sembrar los pedidos.
     */
    public function capacidades(Plaza $plaza): void
    {
        $uso = (float) $plaza->sucursal->volumen['uso_de_capacidad'];

        foreach (array_unique(array_map(static fn (MaquinaSembrada $maquina): string => $maquina->tecnica, $plaza->maquinas)) as $tecnica) {
            $real = (int) (round(($plaza->piezasPorTecnica[$tecnica] ?? 0) / 4 / 10) * 10);
            $nominal = array_sum(array_map(
                static fn (MaquinaSembrada $maquina): int => $maquina->activa && $maquina->tecnica === $tecnica ? $maquina->piezasPorHora * $maquina->capacidadSemanal() : 0,
                $plaza->maquinas,
            ));

            CapacidadTecnica::query()->create([
                'taller_id' => $plaza->taller->getKey(),
                'tecnica_id' => $plaza->tecnicas[$tecnica],
                'declarada_piezas_semana' => $real > 0
                    ? max(50, (int) (round($real / $uso / 10) * 10))
                    : max(50, (int) (round($nominal * self::FRACCION_DECLARADA / 50) * 50)),
                'real_piezas_semana' => $real > 0 ? $real : null,
                'limites' => self::LIMITES[$tecnica],
            ]);
        }
    }

    /**
     * De lunes a viernes la sucursal trabaja las horas que dan sus máquinas
     * activas entre 5.5 días; el sábado, la mitad; el domingo cierra. El horario
     * de apertura es el de `jornada` en `SUCURSALES`.
     */
    private function horario(Plaza $plaza, int $horasSemanales): void
    {
        ['semana' => $entreSemana, 'sabado' => $sabado] = $plaza->sucursal->jornada;
        $horasDelDia = (int) round($horasSemanales / 5.5);

        foreach (TallerHorario::DIAS as $dia => $nombre) {
            $abierto = $dia <= 5 || ($dia === 6 && $sabado !== null);
            [$desde, $hasta] = $dia === 6 ? ($sabado ?? [null, null]) : $entreSemana;

            TallerHorario::query()->create([
                'taller_id' => $plaza->taller->getKey(),
                'dia_semana' => $dia,
                'abierto' => $abierto,
                'desde' => $abierto ? $desde : null,
                'hasta' => $abierto ? $hasta : null,
                'horas_produccion' => match (true) {
                    $dia <= 5 => $horasDelDia,
                    $dia === 6 => (int) round($horasDelDia / 2),
                    default => 0,
                },
            ]);
        }
    }
}
