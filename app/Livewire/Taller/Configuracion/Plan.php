<?php

namespace App\Livewire\Taller\Configuracion;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\MetodoPago;
use App\Models\Plataforma\Plan as PlanDeSuscripcion;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Configuración → Plan y facturación (solo quien tiene `facturacion.ver`):
 * lo que el taller le paga a Crokis. Es de solo lectura; cambiar de plan,
 * cancelar y manejar tarjetas llegan con la pasarela de pagos.
 */
class Plan extends Component
{
    private const FACTURAS_VISIBLES = 12;

    /** Sin límite no hay un 100 %: la barra se dibuja contra esta escala, solo como referencia visual. */
    private const ESCALA_SIN_LIMITE = ['pedidos' => 100, 'usuarios' => 15, 'maquinas' => 20];

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('facturacion.ver');
    }

    public function render(): View
    {
        $taller = app(ContextoTaller::class)->taller() ?? abort(403);
        $suscripcion = $taller->suscripcionVigente()->with('plan')->first();
        $plan = $suscripcion?->plan;

        return view('livewire.taller.configuracion.plan', [
            'plan' => $plan === null ? null : $this->resumen($suscripcion, $plan),
            'uso' => $this->uso($taller, $plan),
            'tarjetas' => $this->tarjetas($taller),
            'facturas' => $this->facturas($taller),
            'esGratis' => $plan?->esGratis() ?? true,
        ]);
    }

    /**
     * Lo que muestra la tarjeta del plan: nombre, estado, precio y la frase que lo describe.
     *
     * @return array{nombre: string, estado: string, tono: string, detalle: string, precio: string, periodo: string, activo: bool}
     */
    private function resumen(Suscripcion $suscripcion, PlanDeSuscripcion $plan): array
    {
        $esGratis = $plan->esGratis();
        $alDia = $suscripcion->estado === EstadoSuscripcion::AlDia;

        $detalle = self::limites($plan);
        $detalle .= $esGratis ? '. Sin costo mientras no lo pasés.' : ', '.self::incluye($plan).'.';

        if (! $esGratis && $suscripcion->proximo_cobro_el !== null && $suscripcion->estado !== EstadoSuscripcion::Cancelada) {
            $detalle .= ' Se renueva el '.$suscripcion->proximo_cobro_el->isoFormat('D [de] MMMM [de] YYYY').'.';
        }

        return [
            'nombre' => $esGratis ? 'Plan gratis' : $plan->nombre,
            'estado' => $alDia ? 'Activo' : $suscripcion->estado->etiqueta(),
            'tono' => match (true) {
                $alDia && ! $esGratis => 'exito',
                $suscripcion->estado === EstadoSuscripcion::Pendiente => 'ambar',
                $suscripcion->estado === EstadoSuscripcion::Prueba => 'primario',
                default => 'neutro',
            },
            'detalle' => $detalle,
            'precio' => self::quetzales($suscripcion->monto_centavos, compacto: true),
            'periodo' => match ($suscripcion->ciclo) {
                'mensual' => 'por mes, más IVA',
                'anual' => 'por año, más IVA',
                default => 'por mes',
            },
            'activo' => $suscripcion->estado !== EstadoSuscripcion::Cancelada,
        ];
    }

    /**
     * Uso del mes contra los límites del plan (límite nulo = sin límite).
     *
     * @return list<array{etiqueta: string, valor: string, porcentaje: int, tono: string}>
     */
    private function uso(Taller $taller, ?PlanDeSuscripcion $plan): array
    {
        $pedidos = DB::table('ventas.pedidos')
            ->where('taller_id', $taller->getKey())
            ->whereNull('deleted_at')
            ->where('estado', '!=', 'borrador')
            ->where('created_at', '>=', now($taller->zona_horaria)->startOfMonth())
            ->count();

        $usuarios = $taller->membresias()->where('estado', '!=', EstadoMembresia::Desactivado)->count();

        $maquinas = (int) DB::table('produccion.maquinas')
            ->where('taller_id', $taller->getKey())
            ->whereNull('deleted_at')
            ->sum('cantidad');

        $limiteDeMaquinas = $plan?->limite_maquinas;

        return [
            self::medida('Pedidos este mes', $pedidos, $plan?->limite_pedidos_mes, 'ilimitados', self::ESCALA_SIN_LIMITE['pedidos']),
            self::medida('Usuarios', $usuarios, $taller->limiteDeUsuarios(), 'ilimitados', self::ESCALA_SIN_LIMITE['usuarios']),
            self::medida($limiteDeMaquinas === null ? 'Máquinas registradas' : 'Máquinas', $maquinas, $limiteDeMaquinas, 'ilimitadas', self::ESCALA_SIN_LIMITE['maquinas']),
        ];
    }

    /**
     * @return Collection<int, MetodoPago>
     */
    private function tarjetas(Taller $taller): Collection
    {
        return $taller->metodosPago()->orderByDesc('principal')->orderBy('id')->get();
    }

    /**
     * Las últimas facturas de la suscripción, ya con el texto que se muestra.
     *
     * @return list<array{fecha: string, concepto: string, total: string, estado: string, etiqueta: string}>
     */
    private function facturas(Taller $taller): array
    {
        return $taller->facturas()
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->limit(self::FACTURAS_VISIBLES)
            ->get()
            ->map(static fn (Factura $factura): array => [
                'fecha' => str_replace('.', '', $factura->fecha->isoFormat('D MMM YYYY')),
                'concepto' => $factura->concepto,
                'total' => self::quetzales($factura->total_centavos),
                'estado' => $factura->estado,
                'etiqueta' => Factura::ESTADOS[$factura->estado] ?? $factura->estado,
            ])
            ->all();
    }

    /**
     * @return array{etiqueta: string, valor: string, porcentaje: int, tono: string}
     */
    private static function medida(string $etiqueta, int $usado, ?int $limite, string $sinLimite, int $escala): array
    {
        if ($limite === null) {
            return [
                'etiqueta' => $etiqueta,
                'valor' => "{$usado} · {$sinLimite}",
                'porcentaje' => (int) min(100, round($usado * 100 / $escala)),
                'tono' => 'primario',
            ];
        }

        $porcentaje = $limite > 0 ? (int) min(100, round($usado * 100 / $limite)) : 100;

        return [
            'etiqueta' => $etiqueta,
            'valor' => "{$usado} de {$limite}",
            'porcentaje' => $porcentaje,
            'tono' => match (true) {
                $porcentaje >= 100 => 'coral',
                $porcentaje >= 70 => 'ambar',
                default => 'primario',
            },
        ];
    }

    /**
     * «Hasta 20 pedidos por mes y 2 usuarios» o «Pedidos y usuarios ilimitados».
     */
    private static function limites(PlanDeSuscripcion $plan): string
    {
        $pedidos = $plan->limite_pedidos_mes;
        $usuarios = $plan->limite_usuarios;
        $personas = $usuarios === 1 ? '1 usuario' : "{$usuarios} usuarios";

        return match (true) {
            $pedidos === null && $usuarios === null => 'Pedidos y usuarios ilimitados',
            $pedidos === null => "Pedidos ilimitados y hasta {$personas}",
            $usuarios === null => "Hasta {$pedidos} pedidos por mes y usuarios ilimitados",
            default => "Hasta {$pedidos} pedidos por mes y {$personas}",
        };
    }

    /**
     * «producción, inventario y reportes», según lo que trae el plan.
     */
    private static function incluye(PlanDeSuscripcion $plan): string
    {
        $modulos = array_keys(array_filter([
            'producción' => true,
            'inventario' => $plan->incluye_inventario,
            'reportes' => $plan->incluye_reportes,
        ]));

        $ultimo = array_pop($modulos);

        return $modulos === [] ? $ultimo : implode(', ', $modulos).' y '.$ultimo;
    }

    /**
     * «Q 390.88»; con `compacto`, un monto sin centavos sale como «Q 349».
     */
    private static function quetzales(int $centavos, bool $compacto = false): string
    {
        return 'Q '.number_format($centavos / 100, $compacto && $centavos % 100 === 0 ? 0 : 2);
    }
}
