<?php

namespace Database\Seeders;

use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Máquinas y capacidad de «Mono Branding» con los datos del prototipo de
 * Máquinas y capacidad. Completa lo que dejó DemoOperacionSeeder (seis
 * máquinas, sin fichas técnicas): les agrega sus especificaciones y suma las
 * tres que faltan (bordadora de 6 cabezas y láser, en mantenimiento, y la
 * impresora de sublimación).
 *
 * Es idempotente: las máquinas se buscan por nombre y la capacidad por
 * técnica. La consola corre con ámbito de plataforma, por eso cada fila
 * lleva su `taller_id`.
 */
class DemoMaquinasSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    /**
     * Cada máquina: nombre, nombre corto, técnica, tipo, unidades, piezas por
     * hora, horas por semana, especificaciones y, si está en mantenimiento,
     * [días desde que paró (nulo = sin fecha), nota].
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5: int, 6: int, 7: list<array{0: string, 1: string}>, 8?: array{0: int|null, 1: string}}>
     */
    private const MAQUINAS = [
        ['Pulpo automático 8 colores', 'Pulpo 8', 'serigrafia', 'Pulpo automático', 1, 180, 40, [['Estaciones', '8'], ['Colores por pasada', '8'], ['Área de impresión', '35 × 45 cm'], ['Marcos disponibles', '24']]],
        ['Pulpo manual 6 colores', 'Pulpo 6', 'serigrafia', 'Pulpo manual', 1, 90, 30, [['Estaciones', '6'], ['Colores por pasada', '4'], ['Área de impresión', '30 × 40 cm'], ['Operarios', '2']]],
        ['Bordadora 12 cabezas', 'Bordadora 1', 'bordado', 'Bordadora industrial', 1, 45, 40, [['Cabezales', '12'], ['Hilos por cabezal', '15'], ['Área de bordado', '25 × 35 cm'], ['Velocidad', '1,000 ppm']]],
        ['Bordadora 6 cabezas', 'Bordadora 2', 'bordado', 'Bordadora industrial', 1, 22, 28, [['Cabezales', '6'], ['Hilos por cabezal', '12'], ['Área de bordado', '20 × 30 cm'], ['Velocidad', '850 ppm']], [3, '']],
        ['Plotter DTF 60 cm', 'Plotter DTF', 'dtf', 'Plotter DTF', 1, 120, 24, [['Ancho de impresión', '60 cm'], ['Colores', 'Full color + blanco'], ['Resolución', '1,200 dpi'], ['Horno', 'Integrado']]],
        ['Prensa de calor 40 × 60', 'Prensa', 'dtf', 'Prensa de calor plana', 2, 60, 36, [['Área de prensa', '40 × 60 cm'], ['Temperatura máx.', '230 °C'], ['Presión', 'Neumática'], ['Unidades', '2']]],
        ['Impresora de sublimación 61 cm', 'Sublimación', 'sublimacion', 'Impresora de sublimación', 1, 70, 18, [['Ancho de impresión', '61 cm'], ['Colores', 'Full color'], ['Tintas', '4 canales'], ['Sustratos', 'Poliéster y cerámica']]],
        ['Plotter de corte 72 cm', 'Corte de vinil', 'vinil', 'Plotter de corte', 1, 40, 16, [['Ancho de corte', '72 cm'], ['Fuerza de corte', '500 g'], ['Colores por diseño', '3'], ['Sensor de registro', 'Sí']]],
        ['Láser CO2 60 × 40', 'Láser CO2', 'laser', 'Láser CO2', 1, 30, 20, [['Área de trabajo', '60 × 40 cm'], ['Potencia', '80 W'], ['Materiales', 'Acrílico, madera, cuero'], ['Extractor', 'Sí']], [null, 'esperando lente']],
    ];

    /**
     * Cada técnica: declarada, real medida en las últimas cuatro semanas y
     * sus límites de trabajo.
     *
     * @var array<string, array{0: int, 1: int, 2: list<array{0: string, 1: string}>}>
     */
    private const CAPACIDADES = [
        'serigrafia' => [2400, 2050, [['Máx. colores', '8'], ['Área máx.', '35 × 45 cm'], ['Mín. por pedido', '12 pzas']]],
        'bordado' => [900, 960, [['Máx. hilos', '15'], ['Área máx.', '25 × 35 cm'], ['Mín. por pedido', '10 pzas']]],
        'dtf' => [1800, 1540, [['Colores', 'Full color'], ['Ancho máx.', '60 cm'], ['Mín. por pedido', '6 pzas']]],
        'sublimacion' => [700, 610, [['Colores', 'Full color'], ['Ancho máx.', '61 cm'], ['Sustrato', 'Solo poliéster']]],
        'vinil' => [500, 520, [['Máx. colores', '3'], ['Ancho máx.', '72 cm'], ['Mín. por pedido', '5 pzas']]],
        'laser' => [400, 300, [['Tonos', '1'], ['Área máx.', '60 × 40 cm'], ['Materiales', '3 tipos']]],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoMaquinasSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();

        if ($taller === null) {
            return;
        }

        DB::transaction(function () use ($taller): void {
            $tecnicas = Tecnica::query()->pluck('id', 'clave');

            $this->maquinas($taller, $tecnicas->all());
            $this->capacidades($taller, $tecnicas->all());
        });
    }

    /**
     * @param  array<string, int>  $tecnicas
     */
    private function maquinas(Taller $taller, array $tecnicas): void
    {
        $hoy = CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'));

        foreach (self::MAQUINAS as $fila) {
            [$nombre, $corto, $tecnica, $tipo, $cantidad, $piezas, $horas, $especificaciones] = $fila;
            $parada = $fila[8] ?? null;

            $maquina = Maquina::query()->where('taller_id', $taller->getKey())->where('nombre', $nombre)->first()
                ?? new Maquina(['taller_id' => $taller->getKey(), 'nombre' => $nombre]);

            $maquina->fill([
                'tecnica_id' => $tecnicas[$tecnica],
                'nombre_corto' => $corto,
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'piezas_por_hora' => $piezas,
                'horas_por_semana' => $horas,
                'especificaciones' => $especificaciones,
                'activa' => $parada === null,
                'mantenimiento_desde' => $parada !== null && $parada[0] !== null ? $hoy->subDays($parada[0])->toDateString() : null,
                'nota_mantenimiento' => $parada !== null && $parada[1] !== '' ? $parada[1] : null,
            ])->save();
        }
    }

    /**
     * @param  array<string, int>  $tecnicas
     */
    private function capacidades(Taller $taller, array $tecnicas): void
    {
        foreach (self::CAPACIDADES as $tecnica => [$declarada, $real, $limites]) {
            CapacidadTecnica::query()->updateOrCreate(
                ['taller_id' => $taller->getKey(), 'tecnica_id' => $tecnicas[$tecnica]],
                ['declarada_piezas_semana' => $declarada, 'real_piezas_semana' => $real, 'limites' => $limites],
            );
        }
    }
}
