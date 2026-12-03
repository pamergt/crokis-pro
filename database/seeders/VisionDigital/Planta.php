<?php

namespace Database\Seeders\VisonDigital;

use App\Models\Plataforma\TallerHorario;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Services\Produccion\TiposDeMaquina;

/**
 * Las máquinas de cada sucursal según lo que trabaja, la capacidad semanal
 * que declara por técnica y su horario de producción. Las horas de cada día
 * salen de lo que dan sus máquinas activas.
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
        'zona10' => [
            ['Pulpo automático 8 colores', 'Pulpo 8', 'serigrafia', 'Pulpo automático', 1, 180, 40, ['8', '8', '35 × 45 cm', '30']],
            ['Pulpo manual 6 colores', 'Pulpo 6', 'serigrafia', 'Pulpo manual', 1, 90, 36, ['6', '4', '30 × 40 cm', '2']],
            ['Bordadora 12 cabezas', 'Bordadora 12', 'bordado', 'Bordadora industrial', 1, 45, 40, ['12', '15', '25 × 35 cm', '1,000 ppm']],
            ['Bordadora 6 cabezas', 'Bordadora 6', 'bordado', 'Bordadora industrial', 1, 22, 36, ['6', '12', '20 × 30 cm', '850 ppm']],
            ['Plotter DTF 60 cm', 'Plotter DTF', 'dtf', 'Plotter DTF', 1, 120, 36, ['60 cm', 'Full color + blanco', '1,200 dpi', 'Integrado']],
            ['Prensa de calor 40 × 60', 'Prensa', 'dtf', 'Prensa de calor plana', 2, 60, 36, ['40 × 60 cm', '230 °C', 'Neumática', '18 s']],
            ['Impresora de sublimación 61 cm', 'Sublimación', 'sublimacion', 'Impresora de sublimación', 1, 70, 30, ['61 cm', 'Full color', '4 canales', 'Poliéster y cerámica']],
            ['Plotter de corte 72 cm', 'Corte de vinil', 'vinil', 'Plotter de corte', 1, 40, 24, ['72 cm', '500 g', '3', 'Sí']],
        ],
        'mixco' => [
            ['Impresora de sublimación 61 cm', 'Sublimación', 'sublimacion', 'Impresora de sublimación', 1, 70, 36, ['61 cm', 'Full color', '4 canales', 'Poliéster y cerámica']],
            ['Prensa de tazas', 'Prensa tazas', 'sublimacion', 'Prensa de tazas', 2, 48, 30, ['Taza 11 oz', 'Full color', 'Sublimación', 'Cerámica']],
            ['Plotter de corte 72 cm', 'Corte de vinil', 'vinil', 'Plotter de corte', 1, 40, 24, ['72 cm', '500 g', '3', 'Sí']],
            ['Prensa de calor 40 × 60', 'Prensa', 'vinil', 'Prensa de calor plana', 1, 50, 30, ['40 × 60 cm', '200 °C', 'Manual', '15 s']],
            ['Bordadora 12 cabezas', 'Bordadora 12', 'bordado', 'Bordadora industrial', 1, 45, 40, ['12', '15', '25 × 35 cm', '1,000 ppm']],
            ['Bordadora 6 cabezas', 'Bordadora 6', 'bordado', 'Bordadora industrial', 1, 22, 36, ['6', '12', '20 × 30 cm', '850 ppm']],
        ],
        'villanueva' => [
            ['Pulpo automático 6 colores', 'Pulpo 6', 'serigrafia', 'Pulpo automático', 1, 150, 36, ['6', '6', '35 × 45 cm', '24']],
            ['Pulpo manual 4 colores', 'Pulpo 4', 'serigrafia', 'Pulpo manual', 1, 80, 24, ['4', '4', '30 × 40 cm', '2']],
            ['Plotter DTF 60 cm', 'Plotter DTF', 'dtf', 'Plotter DTF', 1, 120, 24, ['60 cm', 'Full color + blanco', '1,200 dpi', 'Integrado']],
            ['Prensa de calor 40 × 60', 'Prensa', 'dtf', 'Prensa de calor plana', 2, 60, 24, ['40 × 60 cm', '230 °C', 'Neumática', '18 s']],
        ],
        'xela' => [
            ['Bordadora 6 cabezas', 'Bordadora 6', 'bordado', 'Bordadora industrial', 1, 22, 36, ['6', '12', '20 × 30 cm', '850 ppm']],
            ['Bordadora 4 cabezas', 'Bordadora 4', 'bordado', 'Bordadora industrial', 1, 15, 30, ['4', '12', '20 × 30 cm', '800 ppm'], [5, 'Esperando repuesto del cabezal']],
            ['Impresora de sublimación 61 cm', 'Sublimación', 'sublimacion', 'Impresora de sublimación', 1, 70, 24, ['61 cm', 'Full color', '4 canales', 'Poliéster y cerámica']],
            ['Prensa de tazas', 'Prensa tazas', 'sublimacion', 'Prensa de tazas', 1, 48, 24, ['Taza 11 oz', 'Full color', 'Sublimación', 'Cerámica']],
            ['Plotter de corte 60 cm', 'Corte de vinil', 'vinil', 'Plotter de corte', 1, 35, 20, ['60 cm', '500 g', '3', 'Sí']],
        ],
    ];

    /** Límites de trabajo que se anotan en la capacidad de cada técnica. */
    private const LIMITES = [
        'serigrafia' => [['Máx. colores', '8'], ['Área máx.', '35 × 45 cm'], ['Mín. por pedido', '24 pzas']],
        'bordado' => [['Máx. hilos', '15'], ['Área máx.', '25 × 35 cm'], ['Mín. por pedido', '10 pzas']],
        'dtf' => [['Colores', 'Full color'], ['Ancho máx.', '60 cm'], ['Mín. por pedido', '6 pzas']],
        'sublimacion' => [['Colores', 'Full color'], ['Ancho máx.', '61 cm'], ['Sustrato', 'Solo poliéster y cerámica']],
        'vinil' => [['Máx. colores', '3'], ['Ancho máx.', '72 cm'], ['Mín. por pedido', '8 pzas']],
    ];

    /** Sin pedidos con qué medirla, la capacidad declarada es esta parte de lo que rinden las máquinas. */
    private const FRACCION_DECLARADA = 0.10;

    /**
     * Horario: [desde, hasta] entre semana y el sábado.
     *
     * @var array<string, array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}}>
     */
    private const HORARIOS = [
        'zona10' => [['08:00', '18:00'], ['08:00', '13:00']],
        'mixco' => [['08:00', '18:00'], ['08:00', '13:00']],
        'villanueva' => [['07:30', '17:30'], ['07:30', '12:30']],
        'xela' => [['08:00', '17:30'], ['08:00', '12:00']],
    ];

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

            $sembrada = new MaquinaSembrada($maquina->getKey(), $nombre, $tecnica, $cantidad, $piezas, $horas, $parada === null);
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
     * medición entre el uso que le da la sucursal: Villa Nueva produce más de lo que declaró y
     * Quetzaltenango usa menos de la mitad. Va después de sembrar los pedidos.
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
     * De lunes a viernes el taller trabaja las horas que dan sus máquinas
     * activas entre 5.5 días; el sábado, la mitad; el domingo cierra.
     */
    private function horario(Plaza $plaza, int $horasSemanales): void
    {
        [$entreSemana, $sabado] = self::HORARIOS[$plaza->sucursal->clave];
        $horasDelDia = (int) round($horasSemanales / 5.5);

        foreach (TallerHorario::DIAS as $dia => $nombre) {
            $abierto = $dia <= 6;
            [$desde, $hasta] = $dia === 6 ? $sabado : $entreSemana;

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
