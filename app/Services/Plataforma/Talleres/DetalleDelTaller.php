<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoPedido;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Membresia;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Services\Clientes\FormatoDeDinero;

/**
 * La ficha de un taller para el equipo de Crokis: datos, equipo, plan, uso y
 * actividad. Cada consulta lleva el `taller_id` explícito: el panel trabaja
 * con el ámbito de toda la plataforma y nada debe mezclar talleres.
 */
final class DetalleDelTaller
{
    /** Cuántos eventos de la bitácora muestra la actividad reciente. */
    private const EVENTOS = 5;

    public function de(Taller $taller): FichaDelTaller
    {
        $equipo = Membresia::query()
            ->with(['usuario', 'rol'])
            ->where('taller_id', $taller->getKey())
            ->orderByDesc('es_principal')
            ->orderBy('id')
            ->get();

        $principal = $equipo->firstWhere('es_principal', true);
        $duenoPendiente = $principal?->estado === EstadoMembresia::Pendiente;

        return new FichaDelTaller(
            uuid: $taller->uuid,
            nombre: $taller->nombre,
            iniciales: $taller->iniciales(),
            estado: $taller->estado,
            ubicacion: FormatoDeTaller::ubicacion($taller->departamento, $taller->municipio_zona),
            nit: filled($taller->nit) ? $taller->nit : 'Sin definir',
            alta: FormatoDeTaller::fecha($taller->created_at),
            ultimaActividad: FormatoDeTaller::actividad($taller->ultima_actividad_at),
            diasSinIngresar: FormatoDeTaller::diasSinIngresar($taller->ultima_actividad_at),
            motivoSuspension: $taller->motivo_suspension,
            dueno: $principal?->usuario->nombre,
            correoDelDueno: $principal?->usuario->correo,
            duenoPendiente: $duenoPendiente,
            diasDesdeEnlace: $duenoPendiente ? $this->diasDesdeElEnlace($taller, $principal) : null,
            equipo: $equipo->map(static fn (Membresia $membresia): MiembroDelTaller => new MiembroDelTaller(
                nombre: $membresia->usuario->nombre,
                correo: $membresia->usuario->correo,
                iniciales: $membresia->usuario->iniciales(),
                rol: $membresia->rol->nombre,
                estado: $membresia->estado,
            ))->values()->all(),
            plan: $this->plan($taller),
            uso: $this->uso($taller),
            actividad: $this->actividad($taller),
        );
    }

    private function diasDesdeElEnlace(Taller $taller, Membresia $principal): ?int
    {
        $envio = Invitacion::query()
            ->where('taller_id', $taller->getKey())
            ->where('usuario_id', $principal->usuario_id)
            ->whereNull('aceptada_at')
            ->latest('id')
            ->value('ultimo_envio_at');

        return FormatoDeTaller::diasSinIngresar($envio);
    }

    private function plan(Taller $taller): ?PlanDelTaller
    {
        $suscripcion = Suscripcion::query()
            ->with('plan')
            ->where('taller_id', $taller->getKey())
            ->where('vigente', true)
            ->first();

        if ($suscripcion === null) {
            return null;
        }

        $plan = $suscripcion->plan;

        return new PlanDelTaller(
            nombre: FormatoDeTaller::etiquetaDePlan($plan),
            precio: self::precio($suscripcion),
            nota: self::notaDelPlan($suscripcion),
            enPrueba: $suscripcion->ciclo === 'prueba',
            clave: $plan->clave,
            ciclo: $suscripcion->ciclo,
        );
    }

    /**
     * «Q 349 / mes», «Q 3,490 / año» o, en prueba, «Prueba · 18 días».
     */
    private static function precio(Suscripcion $suscripcion): string
    {
        if ($suscripcion->ciclo === 'prueba') {
            $dias = $suscripcion->prueba_termina_el === null
                ? 0
                : (int) now()->startOfDay()->diffInDays($suscripcion->prueba_termina_el->copy()->startOfDay(), false);

            return match (true) {
                $dias < 0 => 'Prueba terminada',
                $dias === 0 => 'Prueba · termina hoy',
                default => 'Prueba · '.FormatoDeTaller::contar($dias, 'día', 'días'),
            };
        }

        $monto = FormatoDeDinero::entero($suscripcion->monto_centavos);

        return $suscripcion->ciclo === 'anual' ? "{$monto} / año" : "{$monto} / mes";
    }

    /**
     * Lo que incluye el plan, según sus límites y cómo se cobra.
     */
    private static function notaDelPlan(Suscripcion $suscripcion): string
    {
        if ($suscripcion->ciclo === 'prueba') {
            return 'Prueba sin costo. Al terminar hay que definir si pasa a plan de pago o al gratis.';
        }

        $plan = $suscripcion->plan;
        $pedidos = $plan->limite_pedidos_mes;
        $usuarios = $plan->limite_usuarios;

        $limites = match (true) {
            $pedidos === null && $usuarios === null => 'Pedidos y usuarios ilimitados.',
            default => 'Hasta '.($pedidos === null ? 'pedidos ilimitados' : FormatoDeTaller::contar($pedidos, 'pedido', 'pedidos').' por mes')
                .' y '.($usuarios === null ? 'usuarios ilimitados' : FormatoDeTaller::contar($usuarios, 'usuario', 'usuarios')).'.',
        };

        return $limites.' '.match (true) {
            $plan->esGratis() => 'Sin facturas.',
            $suscripcion->ciclo === 'anual' => 'Se factura anual.',
            $suscripcion->ciclo === 'mensual' => 'Se factura mensual.',
            default => 'Sin cobro.',
        };
    }

    /**
     * @return list<array{etiqueta: string, valor: int}>
     */
    private function uso(Taller $taller): array
    {
        $id = $taller->getKey();
        $mes = now()->startOfMonth();

        return [
            [
                'etiqueta' => 'Pedidos este mes',
                'valor' => Pedido::query()
                    ->where('taller_id', $id)
                    ->whereNotIn('estado', EstadoPedido::descartados())
                    ->whereBetween('created_at', [$mes, $mes->copy()->endOfMonth()])
                    ->count(),
            ],
            ['etiqueta' => 'Máquinas registradas', 'valor' => Maquina::query()->where('taller_id', $id)->count()],
            ['etiqueta' => 'Servicios en catálogo', 'valor' => Servicio::query()->where('taller_id', $id)->count()],
            ['etiqueta' => 'Clientes guardados', 'valor' => Cliente::query()->where('taller_id', $id)->count()],
        ];
    }

    /**
     * @return list<EventoDeActividad>
     */
    private function actividad(Taller $taller): array
    {
        return RegistroAuditoria::query()
            ->where('taller_id', $taller->getKey())
            ->latest('created_at')
            ->latest('id')
            ->limit(self::EVENTOS)
            ->get()
            ->map(static fn (RegistroAuditoria $registro): EventoDeActividad => new EventoDeActividad(
                texto: $registro->descripcion,
                meta: self::meta($registro),
                tipo: EventoDeActividad::tipoDe($registro->evento),
            ))
            ->all();
    }

    /**
     * «Hace 12 minutos · Marta Cifuentes»; pasada una semana, la fecha y la hora.
     */
    private static function meta(RegistroAuditoria $registro): string
    {
        $cuando = $registro->created_at->greaterThan(now()->subDays(7))
            ? FormatoDeTaller::actividad($registro->created_at)
            : FormatoDeTaller::momento($registro->created_at);

        return $cuando.' · '.($registro->actor_nombre ?? 'automático');
    }
}
