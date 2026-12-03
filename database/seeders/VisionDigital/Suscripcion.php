<?php

namespace Database\Seeders\VisionDigital;

use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\MetodoPago;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion as SuscripcionDelTaller;
use App\Services\Plataforma\Planes\PrimerCobro;

/**
 * Cada sucursal tiene su propia suscripción al plan Multitaller: ciclo
 * mensual, al día, con el próximo cobro en unos días y las facturas de los
 * últimos tres meses ya pagadas. Las facturas siguen la forma de las que genera
 * `RenovacionDeTaller`: precio de lista más 12 % de IVA, periodo de un mes y
 * número correlativo que da la base.
 */
final class Suscripcion
{
    /** Días que faltan para el próximo cobro. */
    private const DIAS_PARA_EL_COBRO = 15;

    private const MESES_FACTURADOS = 3;

    /** Últimos cuatro dígitos de las tarjetas de demostración de cada sucursal. */
    private const TARJETAS = ['cayala' => '4417', 'majadas' => '5521', 'vistahermosa' => '4032', 'planta' => '4188'];

    public function sembrar(Plaza $plaza, Plan $plan): void
    {
        $taller = $plaza->taller;
        $cobro = $plaza->hoy()->addDays(self::DIAS_PARA_EL_COBRO);
        $primerPeriodo = $cobro->subMonthsNoOverflow(self::MESES_FACTURADOS);

        $suscripcion = SuscripcionDelTaller::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'ciclo' => 'mensual',
            'estado' => EstadoSuscripcion::AlDia,
            'monto_centavos' => $plan->precio_mensual_centavos,
            'inicia_el' => $primerPeriodo->toDateString(),
            'proximo_cobro_el' => $cobro->toDateString(),
            'vigente' => true,
        ]);

        MetodoPago::query()->create([
            'taller_id' => $taller->getKey(),
            'marca' => 'visa',
            'ultimos4' => self::TARJETAS[$plaza->sucursal->clave],
            'mes_vence' => 9,
            'anio_vence' => 2029,
            'nombre_titular' => $plaza->personal->nombres[$plaza->personal->direccion],
            'principal' => true,
        ]);

        $precio = PrimerCobro::de($plan->precio_mensual_centavos, $plan->precio_mensual_centavos);

        for ($mes = self::MESES_FACTURADOS; $mes >= 1; $mes--) {
            $inicia = $cobro->subMonthsNoOverflow($mes);

            Factura::query()->create([
                'taller_id' => $taller->getKey(),
                'suscripcion_id' => $suscripcion->getKey(),
                'fecha' => $inicia->toDateString(),
                'concepto' => "{$plan->nombre} — renovación del plan mensual",
                'nit' => $taller->nit,
                'periodo_inicia_el' => $inicia->toDateString(),
                'periodo_termina_el' => $inicia->addMonthNoOverflow()->subDay()->toDateString(),
                'descuento_centavos' => 0,
                'subtotal_centavos' => $precio->subtotalCentavos,
                'iva_centavos' => $precio->ivaCentavos,
                'total_centavos' => $precio->totalCentavos,
                'estado' => 'pagada',
                'pagada_at' => $inicia->addDays(2)->setTime(10, 0)->toIso8601String(),
            ]);
        }
    }
}
