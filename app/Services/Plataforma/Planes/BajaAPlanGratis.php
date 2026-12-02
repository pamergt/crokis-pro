<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Cancelar suscripción»: el taller pasa por su cuenta al plan Gratis, hoy y sin
 * cobro (sin devoluciones ni prorrateo en esta versión). Solo si lo que usa ahora
 * cabe en los límites de ese plan —personas, máquinas y pedidos del mes—; si no, se
 * dice exactamente qué hay que reducir. El cambio lo hace `CambioDePlan`, que
 * deja la bitácora. No se hace dentro de una sesión de «Entrar como este taller»
 * ni mientras hay una solicitud abierta (primero se cancela esa).
 *
 * Quien llama ya comprobó `facturacion.gestionar`.
 */
final class BajaAPlanGratis
{
    public function __construct(
        private readonly CambioDePlan $cambio,
        private readonly SolicitudesDePlan $solicitudes,
        private readonly UsoDelTaller $uso,
        private readonly GestorSesiones $sesiones,
        private readonly AvisosDePlan $avisos,
    ) {}

    public function planGratis(): ?Plan
    {
        return Plan::query()->where('clave', Plan::CLAVE_GRATIS)->first();
    }

    /**
     * Lo que hay que reducir para que el taller quepa en el plan, una frase por cada límite
     * que se pasa. Vacío si cabe.
     *
     * @return list<string>
     */
    public function excesos(Taller $taller, Plan $gratis): array
    {
        $excesos = [];

        $usuarios = $this->uso->usuarios($taller);

        if ($gratis->limite_usuarios !== null && $usuarios > $gratis->limite_usuarios) {
            $excesos[] = "Tenés {$usuarios} ".($usuarios === 1 ? 'usuario' : 'usuarios')." y el plan {$gratis->nombre} permite {$gratis->limite_usuarios}. Desactivá ".($usuarios - $gratis->limite_usuarios).' en Usuarios y roles.';
        }

        $maquinas = $this->uso->maquinas($taller);

        if ($gratis->limite_maquinas !== null && $maquinas > $gratis->limite_maquinas) {
            $excesos[] = "Tenés {$maquinas} ".($maquinas === 1 ? 'máquina' : 'máquinas')." y el plan {$gratis->nombre} permite {$gratis->limite_maquinas}. Quitá ".($maquinas - $gratis->limite_maquinas).' en Máquinas.';
        }

        $pedidos = $this->uso->pedidosDelMes($taller);

        if ($gratis->limite_pedidos_mes !== null && $pedidos > $gratis->limite_pedidos_mes) {
            $desde = now($taller->zona_horaria)->startOfMonth()->addMonth()->isoFormat('D [de] MMMM');
            $excesos[] = "Este mes registraste {$pedidos} ".($pedidos === 1 ? 'pedido' : 'pedidos')." y el plan {$gratis->nombre} permite {$gratis->limite_pedidos_mes}. Podés pasar a ese plan desde el {$desde}.";
        }

        return $excesos;
    }

    /**
     * @throws ValidationException con el campo `plan` (o `solicitud` si hay una abierta)
     */
    public function bajar(Taller $taller, Usuario $actor): Suscripcion
    {
        $this->sesiones->exigirSesionPropia(request());

        $nueva = DB::transaction(function () use ($taller, $actor): Suscripcion {
            $this->cambio->bloquearTaller($taller);

            $gratis = $this->planGratis() ?? throw ValidationException::withMessages(['plan' => 'El plan Gratis no está disponible por ahora. Escribinos desde Ayuda.']);

            $actual = Suscripcion::query()->where('taller_id', $taller->getKey())->vigentes()->first();

            if ($actual !== null && $actual->plan_id === $gratis->getKey() && $actual->estado !== EstadoSuscripcion::Cancelada) {
                throw ValidationException::withMessages(['plan' => 'Tu taller ya está en el plan Gratis.']);
            }

            if ($this->solicitudes->abierta($taller) !== null) {
                throw ValidationException::withMessages(['solicitud' => 'Tenés una solicitud en revisión. Cancelala antes de pasar al plan Gratis.']);
            }

            $excesos = $this->excesos($taller, $gratis);

            if ($excesos !== []) {
                throw ValidationException::withMessages(['plan' => implode(' ', $excesos)]);
            }

            return $this->cambio->cambiar($taller, $gratis, CicloDeSuscripcion::SinCobro->value, $actor, 'Lo pidió el propio taller: canceló su suscripción.');
        });

        $this->avisos->alTaller($taller, 'plan.baja_a_gratis', 'Tu taller pasó al plan Gratis. Podés volver a pedir un plan de pago cuando quieras.', TonoNotificacion::Info, ['suscripcion' => $nueva->uuid]);
        $this->avisos->alEquipo('plan.baja_a_gratis', "{$taller->nombre} canceló su suscripción y pasó al plan Gratis.", TonoNotificacion::Aviso, ['taller' => $taller->uuid, 'suscripcion' => $nueva->uuid]);

        return $nueva;
    }
}
