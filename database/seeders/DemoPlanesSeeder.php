<?php

namespace Database\Seeders;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use App\Enums\TipoDeCupon;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Datos de ejemplo del prototipo de Planes del panel admin: los cinco cupones y
 * las suscripciones de los talleres del diseño (al día, con pago pendiente, en
 * prueba y canceladas).
 *
 * Las fechas del prototipo parten de su «hoy» (4 sep 2026) y se corren al día
 * en que se siembra, para que cada cupón conserve su estado (activo, agotado
 * o vencido). Es idempotente: un cupón se busca por su código, y una
 * suscripción solo se crea si el taller no tiene una en curso, o se ajusta si
 * es la que dejó por defecto otra semilla (Gratis, sin cobro, al día). La
 * consola corre con ámbito de plataforma, por eso cada fila lleva su
 * `taller_id`. Nunca corre en producción.
 */
class DemoPlanesSeeder extends Seeder
{
    /** El «hoy» de los prototipos. */
    private const HOY_DEL_PROTOTIPO = '2026-09-04';

    /**
     * Del más antiguo al más reciente: la tabla muestra primero el último que se creó.
     * Columnas: tipo, valor, límite de usos, usos, desde, hasta, activo, plan (o `todos`).
     *
     * @var array<string, array{0: TipoDeCupon, 1: int, 2: int, 3: int, 4: string, 5: string, 6: bool, 7: string}>
     */
    private const CUPONES = [
        'PRIMEROS10' => [TipoDeCupon::Porcentaje, 100, 10, 10, '2026-05-01', '2026-06-30', true, 'pro'],
        'FERIAXELA' => [TipoDeCupon::Porcentaje, 30, 25, 4, '2026-06-10', '2026-07-15', false, 'todos'],
        'AMIGOTALLER' => [TipoDeCupon::MontoFijo, 10_000, 10, 10, '2026-07-01', '2026-10-31', true, 'pro'],
        'GREMIO2MESES' => [TipoDeCupon::MesesGratis, 2, 15, 2, '2026-08-15', '2026-12-31', true, 'todos'],
        'LANZAMIENTO50' => [TipoDeCupon::Porcentaje, 50, 20, 6, '2026-08-01', '2026-09-30', true, 'pro'],
    ];

    /**
     * Estado de cada taller del prototipo: plan, ciclo, estado y los días (respecto de hoy)
     * del próximo cobro o de la cancelación. Mono Branding y Serigrafía El Quetzal ya
     * traen su suscripción de DemoSeeder y no se tocan.
     *
     * @var array<string, array{0: string, 1: CicloDeSuscripcion, 2: EstadoSuscripcion, 3: int|null}>
     */
    private const SUSCRIPCIONES = [
        'Uniformes del Sur' => ['pro', CicloDeSuscripcion::Mensual, EstadoSuscripcion::Pendiente, -3],
        'Bordados Xela' => ['pro', CicloDeSuscripcion::Prueba, EstadoSuscripcion::Prueba, 28],
        'Promocionales Antigua' => ['gratis', CicloDeSuscripcion::SinCobro, EstadoSuscripcion::AlDia, null],
        'Textiles Mixco' => ['gratis', CicloDeSuscripcion::SinCobro, EstadoSuscripcion::AlDia, null],
        'Rotulación Pérez' => ['gratis', CicloDeSuscripcion::SinCobro, EstadoSuscripcion::AlDia, null],
        'Serigrafía La Ceiba' => ['gratis', CicloDeSuscripcion::SinCobro, EstadoSuscripcion::Cancelada, -2],
        'Gráficas Petén' => ['pro', CicloDeSuscripcion::Mensual, EstadoSuscripcion::Cancelada, -15],
        'Estampados Zacapa' => ['pro', CicloDeSuscripcion::Mensual, EstadoSuscripcion::Pendiente, -7],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Esta semilla de demostración no se ejecuta en producción.');
        }

        $planes = Plan::query()->get()->keyBy('clave');

        if ($planes->has(Plan::CLAVE_GRATIS) && $planes->has('pro')) {
            $this->cupones($planes->all());
            $this->suscripciones($planes->all());
        }
    }

    /**
     * @param  array<string, Plan>  $planes
     */
    private function cupones(array $planes): void
    {
        $desfase = (int) Carbon::parse(self::HOY_DEL_PROTOTIPO)->diffInDays(today(), false);

        foreach (self::CUPONES as $codigo => [$tipo, $valor, $limite, $usos, $desde, $hasta, $activo, $plan]) {
            $cupon = Cupon::query()->firstOrNew(['codigo' => $codigo]);

            $cupon->fill([
                'tipo' => $tipo,
                'valor' => $valor,
                'limite_usos' => $limite,
                'valido_desde' => Carbon::parse($desde)->addDays($desfase),
                'valido_hasta' => Carbon::parse($hasta)->addDays($desfase),
                'activo' => $activo,
                'aplica_a_todos' => $plan === 'todos',
            ]);
            $cupon->forceFill(['usos' => $usos])->save();

            $cupon->planes()->sync($plan === 'todos' ? [] : [$planes[$plan]->getKey()]);
        }
    }

    /**
     * @param  array<string, Plan>  $planes
     */
    private function suscripciones(array $planes): void
    {
        $hoy = today();

        foreach (self::SUSCRIPCIONES as $nombre => [$clave, $ciclo, $estado, $dias]) {
            $taller = Taller::query()->where('nombre', $nombre)->first();

            if ($taller === null) {
                continue;
            }

            $plan = $planes[$clave];
            $actual = Suscripcion::query()->where('taller_id', $taller->getKey())->vigentes()->with('plan')->first();

            if ($actual !== null && ! self::esLaPorDefecto($actual)) {
                continue;
            }

            $fecha = $dias === null ? null : $hoy->copy()->addDays($dias);
            $cancelada = $estado === EstadoSuscripcion::Cancelada;

            $suscripcion = $actual ?? new Suscripcion;
            $suscripcion->fill([
                'taller_id' => $taller->getKey(),
                'plan_id' => $plan->getKey(),
                'ciclo' => $ciclo->value,
                'estado' => $estado,
                'monto_centavos' => $ciclo === CicloDeSuscripcion::SinCobro ? 0 : $plan->precio_mensual_centavos,
                'inicia_el' => $actual?->inicia_el ?? $hoy->copy()->subMonths(3),
                'proximo_cobro_el' => $cancelada ? null : $fecha,
                'prueba_termina_el' => $ciclo === CicloDeSuscripcion::Prueba ? $fecha : null,
                'vigente' => true,
            ]);
            $suscripcion->forceFill(['cancelada_at' => $cancelada ? $fecha : null])->save();
        }
    }

    /**
     * La que deja otra semilla a un taller: Gratis, sin cobro y al día.
     */
    private static function esLaPorDefecto(Suscripcion $suscripcion): bool
    {
        return $suscripcion->plan->clave === Plan::CLAVE_GRATIS
            && $suscripcion->ciclo === CicloDeSuscripcion::SinCobro->value
            && $suscripcion->estado === EstadoSuscripcion::AlDia;
    }
}
