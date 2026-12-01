<?php

namespace App\Services\Taller;

use App\Models\Plataforma\Taller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cuánto de su plan lleva usado un taller en lo que cuenta por mes.
 *
 * Los cupos de usuarios y de máquinas viven donde se agregan (`Taller::cupoDeUsuariosAgotado()`,
 * `GestionDeMaquinas`); acá están los pedidos del mes, que consultan la pantalla de
 * Configuración → Plan y el registro de pedidos con la misma regla. Un límite nulo es
 * «sin límite».
 */
final class LimitesDelPlan
{
    /**
     * Pedidos registrados en el mes en curso del taller (los borradores no cuentan).
     */
    public function pedidosDelMes(Taller $taller): int
    {
        return DB::table('ventas.pedidos')
            ->where('taller_id', $taller->getKey())
            ->whereNull('deleted_at')
            ->where('estado', '!=', 'borrador')
            ->where('created_at', '>=', now($taller->zona_horaria)->startOfMonth())
            ->count();
    }

    public function limiteDePedidosPorMes(Taller $taller): ?int
    {
        return $taller->suscripcionVigente()->with('plan')->first()?->plan?->limite_pedidos_mes;
    }

    /**
     * Frena un pedido más cuando el plan ya llegó a su tope del mes.
     *
     * @param  string  $campo  el campo de la pantalla donde se muestra el error
     *
     * @throws ValidationException
     */
    public function exigirCupoDePedido(Taller $taller, string $campo = 'plan'): void
    {
        $limite = $this->limiteDePedidosPorMes($taller);

        if ($limite !== null && $this->pedidosDelMes($taller) >= $limite) {
            throw ValidationException::withMessages([
                $campo => "Tu plan permite hasta {$limite} pedidos por mes y ya los usaste. Mejorá tu plan para registrar más.",
            ]);
        }
    }
}
