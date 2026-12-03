<?php

namespace Database\Seeders\VisionDigital;

use App\Enums\CategoriaDeGasto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Los gastos de los últimos tres meses de cada sucursal: renta del local o de la
 * planta, planilla, luz e internet, papel, tóner o planchas y tinta, mantenimiento
 * de equipos, flete y mensajería. Los montos son los de la planta, la base, y cada
 * sucursal los escala según su tamaño; hay gastos propios de la planta (planchas,
 * tinta y prensas) y otros propios de las tiendas (tóner, impresoras y mensajería).
 * Hay un gasto anulado por haberse registrado dos veces.
 *
 * Los proveedores y arrendadores son inventados.
 */
final class Gastos
{
    private const PROPIETARIOS = [
        'cayala' => 'Desarrollos Landívar, S. A.',
        'majadas' => 'Inmobiliaria Parque Majadas, S. A.',
        'vistahermosa' => 'Inversiones Hermosa Plaza, S. A.',
        'planta' => 'Bodegas Industriales Calzada Sur, S. A.',
    ];

    /**
     * Gastos de la planta: categoría, concepto (con `{mes}` por el mes del gasto y `{lugar}` por «del local»
     * o «de la planta»), proveedor (`{local}` por quien alquila el local), monto en centavos, cuándo, nota,
     * quién lo registra (`d` Dirección General, `g` gerencia de la sucursal) y dónde aplica (`p` solo la
     * planta, `t` solo las tiendas, `x` todas).
     *
     * Cuándo: `['mes', n, día]` es el día de ese mes (`n` meses atrás; sin día, el último), y
     * `['dias', n]` son `n` días antes de hoy.
     *
     * @var list<array{0: CategoriaDeGasto, 1: string, 2: string|null, 3: int, 4: array{0: string, 1: int, 2?: int}, 5: string|null, 6: string, 7: string}>
     */
    private const BASE = [
        [CategoriaDeGasto::Renta, 'Renta {lugar} de {mes}', '{local}', 2_400_000, ['mes', 0, 1], 'Contrato anual: se paga el día 1', 'd', 'x'],
        [CategoriaDeGasto::Renta, 'Renta {lugar} de {mes}', '{local}', 2_400_000, ['mes', 1, 1], null, 'd', 'x'],
        [CategoriaDeGasto::Renta, 'Renta {lugar} de {mes}', '{local}', 2_400_000, ['mes', 2, 1], null, 'd', 'x'],
        [CategoriaDeGasto::Nomina, 'Planilla de {mes}', null, 9_800_000, ['mes', 1], 'Personal de producción, acabados y ventas', 'd', 'x'],
        [CategoriaDeGasto::Nomina, 'Planilla de {mes}', null, 9_650_000, ['mes', 2], null, 'd', 'x'],
        [CategoriaDeGasto::Nomina, 'Planilla de {mes}', null, 9_650_000, ['mes', 3], null, 'd', 'x'],
        [CategoriaDeGasto::Servicios, 'Energía eléctrica e internet de {mes}', 'Empresa distribuidora de energía', 1_420_000, ['mes', 1, 20], 'Recibo del mes', 'g', 'x'],
        [CategoriaDeGasto::Servicios, 'Energía eléctrica e internet de {mes}', 'Empresa distribuidora de energía', 1_360_000, ['mes', 2, 20], null, 'g', 'x'],
        [CategoriaDeGasto::Servicios, 'Energía eléctrica e internet de {mes}', 'Empresa distribuidora de energía', 1_390_000, ['mes', 3, 20], null, 'g', 'x'],
        [CategoriaDeGasto::Insumos, 'Papel couché, bond y cartulina', 'Papelera del Centro', 4_950_000, ['dias', 8], null, 'g', 'x'],
        [CategoriaDeGasto::Insumos, 'Planchas offset y tinta', 'Suministros Gráficos Norte', 2_380_000, ['dias', 19], 'Planchas de aluminio, tinta offset y solución de fuente', 'g', 'p'],
        [CategoriaDeGasto::Insumos, 'Tóner y consumibles de impresión', 'Suministros Gráficos Norte', 2_380_000, ['dias', 19], null, 'g', 't'],
        [CategoriaDeGasto::Insumos, 'Papel y cartulina del mes anterior', 'Papelera del Centro', 4_300_000, ['dias', 55], null, 'g', 'x'],
        [CategoriaDeGasto::Transporte, 'Flete de papel y cartón', 'Fletes y Mudanzas del Sur', 340_000, ['dias', 15], null, 'g', 'p'],
        [CategoriaDeGasto::Transporte, 'Mensajería de pedidos a domicilio', 'Mensajería Express Metropolitana', 340_000, ['dias', 15], null, 'g', 't'],
        [CategoriaDeGasto::Mantenimiento, 'Mantenimiento de prensas offset y CTP', 'Servicio Técnico Gráfico', 1_150_000, ['dias', 21], 'Cambio de mantillas, calibración de rodillos y limpieza del CTP', 'g', 'p'],
        [CategoriaDeGasto::Mantenimiento, 'Servicio técnico de impresoras y laminadora', 'Servicio Técnico Gráfico', 1_150_000, ['dias', 21], 'Revisión de fusores y cambio de rodillos', 'g', 't'],
        [CategoriaDeGasto::Otros, 'Artículos de limpieza y papelería', 'Papelería y Limpieza El Ahorro', 168_000, ['dias', 38], null, 'g', 'x'],
    ];

    public function sembrar(Plaza $plaza): void
    {
        $factor = (float) $plaza->sucursal->volumen['gastos'];
        $personal = $plaza->personal;
        $filas = [];

        $esPlanta = $plaza->sucursal->esPlanta();

        foreach (self::BASE as [$categoria, $concepto, $proveedor, $monto, $cuando, $nota, $quien, $donde]) {
            if (($donde === 'p' && ! $esPlanta) || ($donde === 't' && $esPlanta)) {
                continue;
            }

            $fecha = $this->fecha($plaza, $cuando);

            $filas[] = $this->fila(
                $plaza,
                $categoria,
                str_replace(['{mes}', '{lugar}'], [$fecha->locale('es')->isoFormat('MMMM'), $esPlanta ? 'de la planta' : 'del local'], $concepto),
                $proveedor === '{local}' ? self::PROPIETARIOS[$plaza->sucursal->clave] : $proveedor,
                (int) round($monto * $factor / 100) * 100,
                $fecha,
                $nota,
                $quien === 'd' ? $personal->direccion : $personal->gerente,
            );
        }

        // El primer gasto de insumos se anotó dos veces, el mismo día, y se anuló al día siguiente.
        $duplicado = (int) array_key_first(array_filter($filas, static fn (array $fila): bool => $fila['categoria'] === CategoriaDeGasto::Insumos->value));
        $anulado = CarbonImmutable::parse($filas[$duplicado]['fecha'])->addDay()->setTime(9, 30);
        $filas[] = [
            ...$filas[$duplicado],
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
