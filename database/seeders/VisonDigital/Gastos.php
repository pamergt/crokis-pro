<?php

namespace Database\Seeders\VisonDigital;

use App\Enums\CategoriaDeGasto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Los gastos de los últimos tres meses de cada sucursal: renta, planilla,
 * luz e internet, algo de insumos, transporte y mantenimiento. Los montos de
 * la matriz son la base y cada sucursal los escala según su tamaño. Hay un
 * gasto anulado por haberse registrado dos veces.
 */
final class Gastos
{
    private const PROPIETARIOS = [
        'zona10' => 'Inversiones Roca, S. A.',
        'mixco' => 'Inmobiliaria Bosques de Mixco',
        'villanueva' => 'Bienes Raíces del Sur',
        'xela' => 'Arrendamientos Altiplano',
    ];

    /**
     * Gastos de la matriz: categoría, concepto (con `{mes}` por el mes del gasto), proveedor
     * (`{local}` por el dueño del local), monto en centavos, cuándo, nota y quién lo registra
     * (`d` Dirección General, `g` gerencia de la sucursal).
     *
     * Cuándo: `['mes', n, día]` es el día de ese mes (`n` meses atrás; sin día, el último), y
     * `['dias', n]` son `n` días antes de hoy.
     *
     * @var list<array{0: CategoriaDeGasto, 1: string, 2: string|null, 3: int, 4: array{0: string, 1: int, 2?: int}, 5: string|null, 6: string}>
     */
    private const BASE = [
        [CategoriaDeGasto::Renta, 'Renta del local de {mes}', '{local}', 1_850_000, ['mes', 0, 1], 'Contrato anual: se paga el día 1', 'd'],
        [CategoriaDeGasto::Renta, 'Renta del local de {mes}', '{local}', 1_850_000, ['mes', 1, 1], null, 'd'],
        [CategoriaDeGasto::Renta, 'Renta del local de {mes}', '{local}', 1_850_000, ['mes', 2, 1], null, 'd'],
        [CategoriaDeGasto::Nomina, 'Planilla de {mes}', null, 6_200_000, ['mes', 1], 'Colaboradores de producción y ventas', 'd'],
        [CategoriaDeGasto::Nomina, 'Planilla de {mes}', null, 6_050_000, ['mes', 2], null, 'd'],
        [CategoriaDeGasto::Nomina, 'Planilla de {mes}', null, 6_050_000, ['mes', 3], null, 'd'],
        [CategoriaDeGasto::Servicios, 'Luz e internet de {mes}', 'Energuate', 485_000, ['mes', 1, 20], 'Recibo del mes', 'g'],
        [CategoriaDeGasto::Servicios, 'Luz e internet de {mes}', 'Energuate', 462_000, ['mes', 2, 20], null, 'g'],
        [CategoriaDeGasto::Servicios, 'Luz e internet de {mes}', 'Energuate', 470_000, ['mes', 3, 20], null, 'g'],
        [CategoriaDeGasto::Insumos, 'Tintas, hilos y consumibles', 'Distribuidora Gráfica Guatemalteca', 1_240_000, ['dias', 8], null, 'g'],
        [CategoriaDeGasto::Insumos, 'Prendas en blanco para el mes', 'Textiles del Pacífico', 2_680_000, ['dias', 55], null, 'g'],
        [CategoriaDeGasto::Transporte, 'Flete de prendas en blanco', 'Transportes Gutiérrez', 165_000, ['dias', 15], null, 'g'],
        [CategoriaDeGasto::Mantenimiento, 'Mantenimiento de máquinas de bordado', 'Servicio Técnico Textil', 380_000, ['dias', 21], 'Cambio de agujas y limpieza de cabezales', 'g'],
        [CategoriaDeGasto::Otros, 'Artículos de limpieza y papelería', 'Despensa Familiar', 92_000, ['dias', 38], null, 'g'],
    ];

    /** Posición del gasto de insumos que se registró dos veces. */
    private const DUPLICADO = 9;

    public function sembrar(Plaza $plaza): void
    {
        $factor = (float) $plaza->sucursal->volumen['gastos'];
        $personal = $plaza->personal;
        $filas = [];

        foreach (self::BASE as [$categoria, $concepto, $proveedor, $monto, $cuando, $nota, $quien]) {
            $fecha = $this->fecha($plaza, $cuando);

            $filas[] = $this->fila(
                $plaza,
                $categoria,
                str_replace('{mes}', $fecha->locale('es')->isoFormat('MMMM'), $concepto),
                $proveedor === '{local}' ? self::PROPIETARIOS[$plaza->sucursal->clave] : $proveedor,
                (int) round($monto * $factor / 100) * 100,
                $fecha,
                $nota,
                $quien === 'd' ? $personal->direccion : $personal->gerente,
            );
        }

        // Uno que se anotó dos veces, el mismo día, y se anuló al día siguiente.
        $anulado = CarbonImmutable::parse($filas[self::DUPLICADO]['fecha'])->addDay()->setTime(9, 30);
        $filas[] = [
            ...$filas[self::DUPLICADO],
            'anulado_at' => $anulado->toIso8601String(),
            'motivo_anulacion' => 'Se registró dos veces por error',
            'updated_at' => $anulado->toIso8601String(),
        ];

        DB::table('finanzas.gastos')->insert($filas);
    }

    /**
     * @param  array{0: string, 1: int, 2?: int}  $cuando
     */
    private function fecha(Plaza $plaza, array $cuando): CarbonImmutable
    {
        if ($cuando[0] === 'dias') {
            return Calendario::habil($plaza->hoy()->subDays($cuando[1]), -1);
        }

        $mes = $plaza->hoy()->startOfMonth()->subMonthsNoOverflow($cuando[1]);

        return isset($cuando[2]) ? $mes->setDay($cuando[2]) : $mes->endOfMonth()->startOfDay();
    }

    /**
     * @return array<string, mixed>
     */
    private function fila(Plaza $plaza, CategoriaDeGasto $categoria, string $concepto, ?string $proveedor, int $monto, CarbonImmutable $fecha, ?string $nota, int $registra): array
    {
        $registrado = $fecha->setTime(10, 30)->min($plaza->ahora);

        return [
            'taller_id' => $plaza->taller->getKey(),
            'concepto' => $concepto,
            'categoria' => $categoria->value,
            'monto_centavos' => $monto,
            'fecha' => $fecha->toDateString(),
            'proveedor' => $proveedor,
            'nota' => $nota,
            'registrado_por_id' => $registra,
            'anulado_at' => null,
            'motivo_anulacion' => null,
            'created_at' => $registrado->toIso8601String(),
            'updated_at' => $registrado->toIso8601String(),
        ];
    }
}
