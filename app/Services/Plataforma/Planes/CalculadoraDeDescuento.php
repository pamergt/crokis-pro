<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoDeCupon;
use App\Enums\TipoDeCupon;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use Illuminate\Support\Carbon;

/**
 * Cuánto se le cobra a un taller con un cupón puesto. Es el motor de los
 * descuentos: no hay pasarela que cobre, así que lo usan la vista previa del
 * cupón y las solicitudes de cambio de plan (`SolicitudesDePlan`), que con él
 * arman el primer cobro de la factura.
 *
 * Un cupón descuenta en cada cobro mientras esté vigente:
 *
 *  - porcentaje: se cobra el resto (100 % deja el cobro en cero);
 *  - monto fijo: se resta de cada cobro, sin bajar de cero;
 *  - meses gratis: no se cobran los primeros N meses de la suscripción. En el
 *    ciclo mensual, los cobros de esos meses salen en cero; en el anual, el
 *    primer cobro se reduce en N doceavos (con un tope de 12).
 *
 * Todo en centavos. Un cupón que no está activo hoy, o que no vale para el
 * plan, no descuenta: se cobra el precio completo.
 */
final class CalculadoraDeDescuento
{
    /**
     * Centavos a cobrar por el cobro de `$fecha` (por defecto, el próximo de la suscripción).
     * Con un plan en vez de una suscripción calcula el primer cobro.
     */
    public function aplicar(Suscripcion|Plan $sobre, Cupon $cupon, CicloDeSuscripcion $ciclo, ?Carbon $fecha = null): int
    {
        $plan = $sobre instanceof Suscripcion ? $sobre->plan : $sobre;
        $precio = $this->precioDelCiclo($plan, $ciclo);

        if ($precio === 0 || $cupon->estado() !== EstadoDeCupon::Activo || ! $cupon->aplicaA($plan)) {
            return $precio;
        }

        $mesesTranscurridos = $sobre instanceof Suscripcion
            ? $this->mesesTranscurridos($sobre, $fecha)
            : 0;

        return $this->descontar($precio, $cupon->tipo, $cupon->valor, $ciclo, $mesesTranscurridos);
    }

    /**
     * El primer cobro de un precio dado con un descuento. Lo usa la vista
     * previa del cupón, que todavía no existe en la base.
     */
    public function primerCobro(int $precioCentavos, TipoDeCupon $tipo, int $valor, CicloDeSuscripcion $ciclo = CicloDeSuscripcion::Mensual): int
    {
        return $this->descontar(max(0, $precioCentavos), $tipo, $valor, $ciclo, 0);
    }

    private function descontar(int $precio, TipoDeCupon $tipo, int $valor, CicloDeSuscripcion $ciclo, int $mesesTranscurridos): int
    {
        return match ($tipo) {
            TipoDeCupon::Porcentaje => $precio - (int) round($precio * min(100, $valor) / 100),
            TipoDeCupon::MontoFijo => max(0, $precio - $valor),
            TipoDeCupon::MesesGratis => match (true) {
                $ciclo === CicloDeSuscripcion::Anual => $mesesTranscurridos < 12
                    ? $precio - (int) round($precio * min(12, $valor) / 12)
                    : $precio,
                default => $mesesTranscurridos < $valor ? 0 : $precio,
            },
        };
    }

    private function precioDelCiclo(Plan $plan, CicloDeSuscripcion $ciclo): int
    {
        return match ($ciclo) {
            CicloDeSuscripcion::Anual => $plan->precio_anual_centavos,
            CicloDeSuscripcion::SinCobro => 0,
            default => $plan->precio_mensual_centavos,
        };
    }

    private function mesesTranscurridos(Suscripcion $suscripcion, ?Carbon $fecha): int
    {
        $cobro = ($fecha ?? $suscripcion->proximo_cobro_el ?? today())->copy()->startOfDay();

        return max(0, (int) $suscripcion->inicia_el->copy()->startOfDay()->diffInMonths($cobro));
    }
}
