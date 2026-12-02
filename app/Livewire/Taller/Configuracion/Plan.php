<?php

namespace App\Livewire\Taller\Configuracion;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\MetodoPago;
use App\Models\Plataforma\Plan as PlanDeSuscripcion;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Services\Plataforma\Planes\BajaAPlanGratis;
use App\Services\Plataforma\Planes\Quetzales;
use App\Services\Plataforma\Planes\SolicitudesDePlan;
use App\Services\Plataforma\Planes\UsoDelTaller;
use App\Support\Tenencia\ContextoTaller;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Configuración → Plan y facturación (solo quien tiene `facturacion.ver`): lo que
 * el taller le paga a Crokis. Cambiar de plan lo pide quien tiene
 * `facturacion.gestionar` (el Dueño).
 *
 * Sin pasarela de pagos, el taller **solicita** el cambio y el equipo de Crokis
 * confirma el pago a mano: mientras la solicitud está en revisión, el plan
 * vigente no cambia y no se puede pedir otra. «Cancelar suscripción» (o elegir
 * Gratis) baja al plan Gratis al instante, si lo que el taller usa cabe en él.
 * Las reglas viven en `SolicitudesDePlan` y `BajaAPlanGratis`; las tarjetas
 * siguen deshabilitadas. Cada factura se abre en una página lista para imprimir
 * o guardar como PDF (`FacturaController`).
 *
 * Con el pago vencido pasada la gracia el taller queda en solo lectura, pero esta
 * pantalla sigue funcionando: `facturacion.*` es lo que queda libre para regularizar.
 */
class Plan extends Component
{
    private const FACTURAS_VISIBLES = 12;

    private const PERMISO_GESTIONAR = 'facturacion.gestionar';

    /** Sin límite no hay un 100 %: la barra se dibuja contra esta escala, solo como referencia visual. */
    private const ESCALA_SIN_LIMITE = ['pedidos' => 100, 'usuarios' => 15, 'maquinas' => 20];

    /** Ventana abierta: `cambiar` o nada. */
    #[Locked]
    public ?string $modal = null;

    /** Uuid del plan elegido en la ventana (puede ser el de Gratis). */
    public string $planElegido = '';

    /** `mensual` o `anual`. */
    public string $cicloElegido = 'mensual';

    /** Lo que se escribe en el campo del cupón. */
    public string $cupon = '';

    /** Código del cupón ya comprobado; el servidor lo vuelve a comprobar al solicitar. */
    #[Locked]
    public ?string $cuponAplicado = null;

    /** Motivo por el que no se pudo hacer la última acción. */
    #[Locked]
    public ?string $aviso = null;

    /** Lo que se hizo en la última acción («Cancelaste tu solicitud…»). */
    #[Locked]
    public ?string $confirmacion = null;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('facturacion.ver');
    }

    // --- Ventana «Cambiar de plan» ---------------------------------------------------

    /**
     * Abre la ventana; `aGratis` la deja con el plan Gratis elegido («Cancelar suscripción»).
     */
    public function abrirCambio(bool $aGratis = false): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $this->cerrarCambio();
        $this->confirmacion = null;

        $taller = $this->taller();
        $vigente = $this->vigente($taller);

        if (app(SolicitudesDePlan::class)->abierta($taller) !== null) {
            $this->aviso = 'Ya tenés una solicitud en revisión. Cancelala o esperá a que Crokis la confirme.';

            return;
        }

        $this->modal = 'cambiar';
        $opciones = $this->opciones($vigente);

        if ($aGratis && $opciones['gratis'] !== null) {
            $this->planElegido = $opciones['gratis']->uuid;

            return;
        }

        [$plan, $ciclo] = $this->primeraCombinacion($opciones['planes'], $vigente);
        $this->planElegido = (string) $plan?->uuid;
        $this->cicloElegido = $ciclo;
    }

    public function cerrarCambio(): void
    {
        $this->reset('modal', 'planElegido', 'cicloElegido', 'cupon', 'cuponAplicado');
        $this->aviso = null;
        $this->resetErrorBag();
    }

    /**
     * Si el plan no tiene precio anual, el ciclo vuelve al mensual.
     */
    public function updatedPlanElegido(): void
    {
        $plan = $this->opciones($this->vigente($this->taller()))['planes']->firstWhere('uuid', $this->planElegido);

        if ($plan !== null && $plan->precio_anual_centavos === 0) {
            $this->cicloElegido = CicloDeSuscripcion::Mensual->value;
        }

        $this->resetErrorBag();
        $this->aviso = null;
    }

    /**
     * Comprueba el cupón escrito contra el plan elegido; si sirve, queda aplicado.
     */
    public function aplicarCupon(SolicitudesDePlan $solicitudes): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);
        $this->resetErrorBag();
        $this->aviso = null;

        $this->cuponAplicado = null;
        $plan = $this->opciones($this->vigente($this->taller()))['planes']->firstWhere('uuid', $this->planElegido);

        if ($plan === null) {
            $this->addError('cupon', 'Elegí primero el plan de pago al que se lo querés aplicar.');

            return;
        }

        $this->conAviso(function () use ($solicitudes, $plan): void {
            $cupon = $solicitudes->validarCupon($this->taller(), $plan, $this->cupon);

            $this->cuponAplicado = $cupon->codigo;
            $this->cupon = $cupon->codigo;
        }, ['cupon' => 'cupon']);
    }

    public function quitarCupon(): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $this->reset('cupon', 'cuponAplicado');
        $this->resetErrorBag('cupon');
    }

    /**
     * «Solicitar cambio» (plan de pago) o «Pasar al plan Gratis», según lo elegido.
     * El monto lo calcula el servidor con el plan, el ciclo y el cupón: nada de lo que llega vale como precio.
     */
    public function confirmarCambio(SolicitudesDePlan $solicitudes, BajaAPlanGratis $baja): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $taller = $this->taller();
        $gratis = $this->opciones($this->vigente($taller))['gratis'];
        $aGratis = $gratis !== null && $this->planElegido === $gratis->uuid;

        $hecho = $aGratis
            ? $this->conAviso(fn () => $baja->bajar($taller, Auth::user()))
            : $this->conAviso(
                fn () => $solicitudes->solicitar($taller, Auth::user(), $this->planElegido, $this->cicloElegido, $this->cuponAplicado),
                ['plan' => 'planElegido', 'ciclo' => 'cicloElegido', 'cupon' => 'cupon'],
            );

        if ($hecho) {
            $this->cerrarCambio();
            $this->confirmacion = $aGratis ? 'Tu taller pasó al plan Gratis.' : null;
        }
    }

    /**
     * El taller retira su solicitud en revisión: su plan sigue igual.
     */
    public function cancelarSolicitud(SolicitudesDePlan $solicitudes): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $this->confirmacion = null;

        if ($this->conAviso(fn () => $solicitudes->cancelar($this->taller(), Auth::user()))) {
            $this->confirmacion = 'Cancelaste tu solicitud. Tu plan sigue igual.';
        }
    }

    // --- Pantalla --------------------------------------------------------------------

    public function render(SolicitudesDePlan $solicitudes, BajaAPlanGratis $baja, UsoDelTaller $uso): View
    {
        $taller = $this->taller();
        $suscripcion = $this->vigente($taller);
        $plan = $suscripcion?->plan;
        $abierta = $solicitudes->abierta($taller);

        return view('livewire.taller.configuracion.plan', [
            'plan' => $plan === null ? null : $this->resumen($suscripcion, $plan),
            'uso' => $this->uso($taller, $plan, $uso),
            'tarjetas' => $this->tarjetas($taller),
            'facturas' => $this->facturas($taller),
            'esGratis' => $plan?->esGratis() ?? true,
            'puedeGestionar' => Gate::allows(self::PERMISO_GESTIONAR),
            'solicitud' => $abierta === null ? null : $this->resumenDeSolicitud($abierta, $taller),
            // Un cobro de renovación (o el primer cobro tras la prueba) esperando que Crokis confirme el pago.
            'cobroPendiente' => $abierta === null && $suscripcion?->estado === EstadoSuscripcion::Pendiente && ! ($plan?->esGratis() ?? true),
            'cambio' => $this->modal === 'cambiar' && $abierta === null ? $this->cambio($taller, $suscripcion, $solicitudes, $baja) : null,
        ]);
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }

    private function vigente(Taller $taller): ?Suscripcion
    {
        return $taller->suscripcionVigente()->with('plan')->first();
    }

    /**
     * Ejecuta la acción; si una regla la frena, deja el motivo bajo su campo o, si no tiene, arriba.
     *
     * @param  array<string, string>  $campos  nombre del error del servicio → propiedad del formulario
     * @return bool verdadero si se hizo
     */
    private function conAviso(Closure $accion, array $campos = []): bool
    {
        $this->aviso = null;
        $this->resetErrorBag();

        try {
            $accion();
        } catch (ValidationException $excepcion) {
            foreach ($excepcion->errors() as $campo => $mensajes) {
                if (isset($campos[$campo])) {
                    $this->addError($campos[$campo], $mensajes[0]);
                } else {
                    $this->aviso = $mensajes[0];
                }
            }

            return false;
        }

        return true;
    }

    /**
     * Los planes que se pueden elegir: los de pago visibles y, si el taller ya paga, el Gratis.
     *
     * @return array{planes: Collection<int, PlanDeSuscripcion>, gratis: ?PlanDeSuscripcion}
     */
    private function opciones(?Suscripcion $vigente): array
    {
        $enPlanDePago = $vigente !== null && ! $vigente->plan->esGratis();

        return [
            'planes' => app(SolicitudesDePlan::class)->planesSolicitables(),
            'gratis' => $enPlanDePago ? app(BajaAPlanGratis::class)->planGratis() : null,
        ];
    }

    /**
     * El primer plan y ciclo que el taller todavía no tiene: lo que la ventana trae elegido al abrirse.
     *
     * @param  Collection<int, PlanDeSuscripcion>  $planes
     * @return array{0: ?PlanDeSuscripcion, 1: string}
     */
    private function primeraCombinacion(Collection $planes, ?Suscripcion $vigente): array
    {
        foreach ($planes as $plan) {
            foreach (SolicitudesDePlan::CICLOS as $ciclo) {
                if ($ciclo === CicloDeSuscripcion::Anual && $plan->precio_anual_centavos === 0) {
                    continue;
                }

                if (! self::esElVigente($vigente, $plan, $ciclo)) {
                    return [$plan, $ciclo->value];
                }
            }
        }

        return [$planes->first(), CicloDeSuscripcion::Mensual->value];
    }

    private static function esElVigente(?Suscripcion $vigente, PlanDeSuscripcion $plan, CicloDeSuscripcion $ciclo): bool
    {
        return $vigente !== null
            && $vigente->estado !== EstadoSuscripcion::Cancelada
            && $vigente->plan_id === $plan->getKey()
            && $vigente->ciclo === $ciclo->value;
    }

    /**
     * Todo lo que dibuja la ventana: los planes, los ciclos del elegido, el cupón y el resumen del primer cobro
     * o, si se elige el plan Gratis, lo que hay que reducir para poder pasar.
     *
     * @return array<string, mixed>
     */
    private function cambio(Taller $taller, ?Suscripcion $vigente, SolicitudesDePlan $solicitudes, BajaAPlanGratis $baja): array
    {
        ['planes' => $planes, 'gratis' => $gratis] = $this->opciones($vigente);

        $opciones = $planes->map(fn (PlanDeSuscripcion $plan): array => [
            'uuid' => $plan->uuid,
            'nombre' => $plan->nombre,
            'detalle' => self::limites($plan).', '.self::incluye($plan).'.',
            'precio' => Quetzales::formato($plan->precio_mensual_centavos).' por mes',
            'actual' => $vigente !== null && $vigente->estado !== EstadoSuscripcion::Cancelada && $vigente->plan_id === $plan->getKey(),
            'bloqueado' => $plan->precio_anual_centavos === 0 && self::esElVigente($vigente, $plan, CicloDeSuscripcion::Mensual),
        ])->all();

        if ($gratis !== null) {
            $opciones[] = [
                'uuid' => $gratis->uuid,
                'nombre' => $gratis->nombre,
                'detalle' => self::limites($gratis).'.',
                'precio' => 'Sin costo',
                'actual' => false,
                'bloqueado' => false,
            ];
        }

        $base = ['opciones' => $opciones, 'sinPlanes' => $opciones === []];

        if ($gratis !== null && $this->planElegido === $gratis->uuid) {
            $excesos = $baja->excesos($taller, $gratis);

            return $base + ['aGratis' => true, 'excesos' => $excesos, 'listo' => $excesos === []];
        }

        $plan = $planes->firstWhere('uuid', $this->planElegido);

        if ($plan === null) {
            return $base + ['aGratis' => false, 'listo' => false];
        }

        $ciclo = $this->cicloElegido === CicloDeSuscripcion::Anual->value && $plan->precio_anual_centavos > 0
            ? CicloDeSuscripcion::Anual
            : CicloDeSuscripcion::Mensual;

        $vista = $solicitudes->vistaPrevia($plan, $ciclo, $this->cuponAplicado);
        $cobro = $vista['cobro'];

        $ciclos = [[
            'valor' => CicloDeSuscripcion::Mensual->value,
            'etiqueta' => 'Mensual',
            'precio' => Quetzales::formato($plan->precio_mensual_centavos).' por mes',
            'nota' => null,
            'actual' => self::esElVigente($vigente, $plan, CicloDeSuscripcion::Mensual),
        ]];

        if ($plan->precio_anual_centavos > 0) {
            $ahorro = $plan->precio_mensual_centavos * 12 - $plan->precio_anual_centavos;

            $ciclos[] = [
                'valor' => CicloDeSuscripcion::Anual->value,
                'etiqueta' => 'Anual',
                'precio' => Quetzales::formato($plan->precio_anual_centavos).' por año',
                'nota' => $ahorro > 0 ? 'Ahorrás '.Quetzales::formato($ahorro).' al año' : null,
                'actual' => self::esElVigente($vigente, $plan, CicloDeSuscripcion::Anual),
            ];
        }

        return $base + [
            'aGratis' => false,
            'plan' => $plan->nombre,
            'ciclo' => $ciclo,
            'ciclos' => $ciclos,
            'cupon' => $vista['cupon'],
            'errorCupon' => $vista['errorCupon'],
            'precio' => Quetzales::formato($cobro->precioCentavos, compacto: false),
            'descuento' => $cobro->descuentoCentavos() > 0 ? Quetzales::formato($cobro->descuentoCentavos(), compacto: false) : null,
            'iva' => Quetzales::formato($cobro->ivaCentavos, compacto: false),
            'total' => Quetzales::formato($cobro->totalCentavos, compacto: false),
            'listo' => $vista['errorCupon'] === null && ! self::esElVigente($vigente, $plan, $ciclo),
            'esElVigente' => self::esElVigente($vigente, $plan, $ciclo),
        ];
    }

    /**
     * Lo que dice el aviso «Solicitud en revisión».
     *
     * @return array{plan: string, ciclo: string, total: string, fecha: string, cupon: ?string}
     */
    private function resumenDeSolicitud(Suscripcion $solicitud, Taller $taller): array
    {
        return [
            'plan' => $solicitud->plan->nombre,
            'ciclo' => mb_strtolower(CicloDeSuscripcion::tryFrom($solicitud->ciclo)?->etiqueta() ?? $solicitud->ciclo),
            'total' => Quetzales::formato((int) $solicitud->facturas->sum('total_centavos'), compacto: false),
            'fecha' => $solicitud->solicitada_at->timezone($taller->zona_horaria)->isoFormat('D [de] MMMM [de] YYYY'),
            'cupon' => $solicitud->cupon?->codigo,
        ];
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
            $fecha = $suscripcion->proximo_cobro_el->isoFormat('D [de] MMMM [de] YYYY');

            // Con el pago pendiente la renovación ya se facturó: lo que cuenta es cuándo vence (o venció) el pago.
            $detalle .= match (true) {
                $suscripcion->estado !== EstadoSuscripcion::Pendiente => " Se renueva el {$fecha}.",
                $suscripcion->proximo_cobro_el->lt(today()) => " Su pago venció el {$fecha}.",
                default => " Su pago vence el {$fecha}.",
            };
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
    private function uso(Taller $taller, ?PlanDeSuscripcion $plan, UsoDelTaller $uso): array
    {
        $limiteDeMaquinas = $plan?->limite_maquinas;

        return [
            self::medida('Pedidos este mes', $uso->pedidosDelMes($taller), $plan?->limite_pedidos_mes, 'ilimitados', self::ESCALA_SIN_LIMITE['pedidos']),
            self::medida('Usuarios', $uso->usuarios($taller), $plan?->limite_usuarios, 'ilimitados', self::ESCALA_SIN_LIMITE['usuarios']),
            self::medida($limiteDeMaquinas === null ? 'Máquinas registradas' : 'Máquinas', $uso->maquinas($taller), $limiteDeMaquinas, 'ilimitadas', self::ESCALA_SIN_LIMITE['maquinas']),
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
     * @return list<array{uuid: string, numero: string, fecha: string, concepto: string, total: string, estado: string, etiqueta: string}>
     */
    private function facturas(Taller $taller): array
    {
        return $taller->facturas()
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->limit(self::FACTURAS_VISIBLES)
            ->get()
            ->map(static fn (Factura $factura): array => [
                'uuid' => $factura->uuid,
                'numero' => $factura->numeroImpreso(),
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
