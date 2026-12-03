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
     * (`{local}` por el dueño del local), monto en centavos, días atrás, nota y quién lo registra
     * (`d` Dirección General, `g` gerencia de la sucursal).
     *
     * @var list<array{0: CategoriaDeGasto, 1: string, 2: string|null, 3: int, 4: int, 5: string|null, 6: string}>
     */
    private const BASE = [
        [CategoriaDeGasto::Renta, 'Renta del local de {mes}', '{local}', 1_850_000, 1, 'Contrato anual: se paga el día 1', 'd'],
        [CategoriaDeGasto::Renta, 'Renta del local de {mes}', '{local}', 1_850_000, 32, null, 'd'],
        [CategoriaDeGasto::Renta, 'Renta del local de {mes}', '{local}', 1_850_000, 62, null, 'd'],
        [CategoriaDeGasto::Nomina, 'Planilla de {mes}', null, 6_200_000, 3, 'Colaboradores de producción y ventas', 'd'],
        [CategoriaDeGasto::Nomina, 'Planilla de {mes}', null, 6_050_000, 33, null, 'd'],
        [CategoriaDeGasto::Nomina, 'Planilla de {mes}', null, 6_050_000, 63, null, 'd'],
        [CategoriaDeGasto::Servicios, 'Luz e internet de {mes}', 'Energuate', 485_000, 12, 'Recibo del mes', 'g'],
        [CategoriaDeGasto::Servicios, 'Luz e internet de {mes}', 'Energuate', 462_000, 42, null, 'g'],
        [CategoriaDeGasto::Servicios, 'Luz e internet de {mes}', 'Energuate', 470_000, 72, null, 'g'],
        [CategoriaDeGasto::Insumos, 'Tintas, hilos y consumibles', 'Distribuidora Gráfica Guatemalteca', 1_240_000, 8, null, 'g'],
        [CategoriaDeGasto::Insumos, 'Prendas en blanco para el mes', 'Textiles del Pacífico', 2_680_000, 55, null, 'g'],
        [CategoriaDeGasto::Transporte, 'Flete de prendas en blanco', 'Transportes Gutiérrez', 165_000, 15, null, 'g'],
        [CategoriaDeGasto::Mantenimiento, 'Mantenimiento de máquinas de bordado', 'Servicio Técnico Textil', 380_000, 21, 'Cambio de agujas y limpieza de cabezales', 'g'],
        [CategoriaDeGasto::Otros, 'Artículos de limpieza y papelería', 'Despensa Familiar', 92_000, 38, null, 'g'],
    ];

    public function sembrar(Plaza $plaza): void
    {
        $factor = (float) $plaza->sucursal->volumen['gastos'];
        $personal = $plaza->personal;
        $filas = [];

        foreach (self::BASE as [$categoria, $concepto, $proveedor, $monto, $dias, $nota, $quien]) {
            $fecha = $plaza->hoy()->subDays($dias);

            $filas[] = $this->fila($plaza, $categoria, str_replace('{mes}', $fecha->locale('es')->isoFormat('MMMM'), $concepto), $proveedor === '{local}' ? self::PROPIETARIOS[$plaza->sucursal->clave] : $proveedor, (int) round($monto * $factor / 100) * 100, $fecha, $nota, $quien === 'd' ? $personal->direccion : $personal->gerente);
        }

        // Uno que se anotó dos veces y se anuló.
        $duplicado = $filas[9];
        $anulado = $plaza->hoy()->subDays(7)->setTime(9, 30);
        $filas[] = [
            ...$duplicado,
            'anulado_at' => $anulado->toIso8601String(),
            'motivo_anulacion' => 'Se registró dos veces por error',
            'created_at' => $anulado->subDay()->toIso8601String(),
            'updated_at' => $anulado->toIso8601String(),
        ];

        DB::table('finanzas.gastos')->insert($filas);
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
