<?php

namespace App\Livewire\Admin\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use App\Livewire\Admin\Planes\Concerns\ConAvisoDelServicio;
use App\Livewire\Admin\Planes\Concerns\ConFormatoDeFechas;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Services\Plataforma\Planes\CambioDePlan;
use App\Services\Plataforma\Planes\ConsultaDeSuscripciones;
use App\Services\Plataforma\Planes\GestorDeSuscripciones;
use App\Services\Plataforma\Planes\OfertaDePlanes;
use App\Services\Plataforma\Planes\Quetzales;
use App\Services\Plataforma\Planes\ResumenDePlanes;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;

/**
 * Planes → pestaña Suscripciones: las cifras de cobro, los filtros y la tabla
 * de la suscripción en curso de cada taller. Quien gestiona abre, desde cada
 * fila, la ventana para cambiar el plan, marcar el pago o cancelar.
 *
 * Las reglas viven en CambioDePlan y GestorDeSuscripciones, que dejan su
 * registro en la bitácora; esta pantalla solo las pide y muestra el motivo.
 */
#[Lazy]
class ListaDeSuscripciones extends Component
{
    use AuthorizesRequests, ConAvisoDelServicio, ConFormatoDeFechas;

    private const PERMISO_GESTIONAR = 'admin.planes.gestionar';

    private const LARGO_BUSQUEDA = 80;

    private const POR_VEZ = 30;

    /** `todos` o el valor de un EstadoSuscripcion. */
    public string $estado = 'todos';

    /** Uuid del plan por el que se filtra; vacío son todos. */
    public string $plan = '';

    public string $busqueda = '';

    #[Locked]
    public int $limite = self::POR_VEZ;

    /** Uuid de la suscripción cuya ventana está abierta. */
    #[Locked]
    public ?string $gestionando = null;

    /** Uuid del plan elegido en la ventana. */
    public string $planElegido = '';

    /** Valor de CicloDeSuscripcion elegido en la ventana. */
    public string $cicloElegido = '';

    public function placeholder(): View
    {
        return view('livewire.admin.planes.cargando');
    }

    public function boot(): void
    {
        $this->authorize('admin.planes.ver');
    }

    // --- Filtros -----------------------------------------------------------------

    public function elegirEstado(string $estado): void
    {
        $this->estado = $estado === 'todos' || EstadoSuscripcion::tryFrom($estado) !== null ? $estado : 'todos';
        $this->limite = self::POR_VEZ;
    }

    public function updatedPlan(): void
    {
        $this->limite = self::POR_VEZ;
    }

    public function updatedBusqueda(): void
    {
        $this->limite = self::POR_VEZ;
    }

    public function mostrarMas(): void
    {
        $this->limite += self::POR_VEZ;
    }

    // --- Ventana de la suscripción ---------------------------------------------

    public function gestionar(string $uuid): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $suscripcion = $this->suscripcion($uuid);

        $this->cerrarModal();
        $this->gestionando = $suscripcion->uuid;
        $this->planElegido = $suscripcion->plan->uuid;
        $this->cicloElegido = $suscripcion->ciclo;
    }

    public function cerrarModal(): void
    {
        $this->reset('gestionando', 'planElegido', 'cicloElegido');
        $this->aviso = null;
        $this->resetErrorBag();
    }

    /**
     * Al cambiar de plan, el ciclo se ajusta a lo que ese plan admite: el
     * gratuito no cobra y uno de pago parte del mensual (el «sin cobro» de un
     * plan de pago es una cortesía, que se elige a propósito).
     */
    public function updatedPlanElegido(): void
    {
        if ($this->planPorUuid($this->planElegido)->esGratis()) {
            $this->cicloElegido = CicloDeSuscripcion::SinCobro->value;
        } elseif ($this->cicloElegido === CicloDeSuscripcion::SinCobro->value) {
            $this->cicloElegido = CicloDeSuscripcion::Mensual->value;
        }
    }

    public function cambiarPlan(CambioDePlan $cambio): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $suscripcion = $this->suscripcion((string) $this->gestionando);
        $plan = $this->planPorUuid($this->planElegido);

        $hecho = $this->conAviso(
            fn () => $cambio->cambiar($suscripcion->taller, $plan, $this->cicloElegido, Auth::user()),
            ['plan' => 'planElegido', 'ciclo' => 'cicloElegido'],
        );

        if ($hecho) {
            $this->cerrarModal();
        }
    }

    public function marcarPagada(GestorDeSuscripciones $suscripciones): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $suscripcion = $this->suscripcion((string) $this->gestionando);

        if ($this->conAviso(fn () => $suscripciones->marcarPagada($suscripcion, Auth::user()))) {
            $this->cerrarModal();
        }
    }

    public function cancelar(GestorDeSuscripciones $suscripciones): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $suscripcion = $this->suscripcion((string) $this->gestionando);

        if ($this->conAviso(fn () => $suscripciones->cancelar($suscripcion, Auth::user()))) {
            $this->cerrarModal();
        }
    }

    // --- Pantalla --------------------------------------------------------------------

    public function render(OfertaDePlanes $oferta, ResumenDePlanes $resumen, ConsultaDeSuscripciones $consulta): View
    {
        $soloGratis = $oferta->soloGratis();
        $planes = Plan::query()->ordenados()->when($soloGratis, fn ($planes) => $planes->gratuitos())->get(['id', 'uuid', 'nombre', 'visible']);
        $cifras = $consulta->indicadores();
        $pagina = $consulta->lista($this->estado, mb_substr($this->plan, 0, 36), mb_substr(trim($this->busqueda), 0, self::LARGO_BUSQUEDA), $this->limite);
        $hoy = today();

        return view('livewire.admin.planes.lista-de-suscripciones', [
            'conteos' => $resumen->pestanas(),
            'puedeGestionar' => Auth::user()->can(self::PERMISO_GESTIONAR),
            'soloGratis' => $soloGratis,
            'sinPlanes' => Plan::query()->doesntExist(),
            'kpis' => self::kpis($cifras, $soloGratis),
            'chips' => $this->chips($cifras),
            'planes' => $planes,
            'filas' => $pagina['filas']->map(fn (Suscripcion $suscripcion): array => self::fila($suscripcion, $hoy))->all(),
            'hayMas' => $pagina['hayMas'],
            'nota' => match (true) {
                $soloGratis => 'Todos los talleres están en el plan Gratis, así que no hay cobros ni facturación de suscripción por ahora.',
                $cifras['pendiente'] > 0 => ($cifras['pendiente'] === 1 ? '1 taller tiene su cobro vencido.' : "{$cifras['pendiente']} talleres tienen su cobro vencido.").' Conviene escribirles antes de suspenderles el acceso.',
                default => null,
            },
            'ventana' => $this->gestionando !== null ? $this->ventana($planes) : null,
        ]);
    }

    /**
     * Las cuatro tarjetas de arriba: ingreso mensual, talleres pagando, en prueba y pago pendiente.
     *
     * @param  array<string, int>  $cifras
     * @return list<array{etiqueta: string, valor: string, ayuda: string, color: string, fondo: string, borde: string}>
     */
    private static function kpis(array $cifras, bool $soloGratis): array
    {
        $enPrueba = $cifras['prueba'];
        $pendientes = $cifras['pendiente'];
        $talleres = $cifras['total'] === 1 ? '1 taller' : "{$cifras['total']} talleres";

        return [
            [
                'etiqueta' => 'Ingreso mensual',
                'valor' => Quetzales::formato($cifras['ingresoMensual']),
                'ayuda' => $soloGratis ? 'Nadie paga suscripción todavía' : 'Suma de las suscripciones activas',
                'color' => $soloGratis ? 'text-tinta-suave' : 'text-primario',
                'fondo' => 'bg-white',
                'borde' => 'border-borde',
            ],
            [
                'etiqueta' => 'Talleres pagando',
                'valor' => (string) $cifras['pagando'],
                'ayuda' => "De {$talleres} en total",
                'color' => 'text-tinta',
                'fondo' => 'bg-white',
                'borde' => 'border-borde',
            ],
            [
                'etiqueta' => 'En prueba',
                'valor' => (string) $enPrueba,
                'ayuda' => $enPrueba > 0 ? 'Hay que darles seguimiento' : 'Ninguno en prueba',
                'color' => $enPrueba > 0 ? 'text-ambar-fuerte' : 'text-tinta',
                'fondo' => $enPrueba > 0 ? 'bg-[#FFFDF8]' : 'bg-white',
                'borde' => $enPrueba > 0 ? 'border-ambar-borde' : 'border-borde',
            ],
            [
                'etiqueta' => 'Pago pendiente',
                'valor' => (string) $pendientes,
                'ayuda' => $pendientes > 0 ? 'Cobros vencidos por revisar' : 'Todo cobrado',
                'color' => $pendientes > 0 ? 'text-coral-fuerte' : 'text-exito',
                'fondo' => $pendientes > 0 ? 'bg-[#FFFAF8]' : 'bg-white',
                'borde' => $pendientes > 0 ? 'border-coral-borde' : 'border-borde',
            ],
        ];
    }

    /**
     * Los filtros por estado, con su conteo.
     *
     * @param  array<string, int>  $cifras
     * @return list<array{valor: string, etiqueta: string, punto: ?string, cantidad: int, activo: bool}>
     */
    private function chips(array $cifras): array
    {
        $conteos = [
            EstadoSuscripcion::AlDia->value => $cifras['alDia'],
            EstadoSuscripcion::Pendiente->value => $cifras['pendiente'],
            EstadoSuscripcion::Prueba->value => $cifras['prueba'],
            EstadoSuscripcion::Cancelada->value => $cifras['cancelada'],
        ];

        $chips = [['valor' => 'todos', 'etiqueta' => 'Todos', 'punto' => null, 'cantidad' => $cifras['total']]];

        foreach (EstadoSuscripcion::cases() as $estado) {
            $chips[] = ['valor' => $estado->value, 'etiqueta' => $estado->etiqueta(), 'punto' => $estado->colores()['punto'], 'cantidad' => $conteos[$estado->value]];
        }

        return array_map(fn (array $chip): array => $chip + ['activo' => $chip['valor'] === $this->estado], $chips);
    }

    /**
     * Lo que la tabla necesita de cada suscripción, ya resuelto.
     *
     * @return array<string, mixed>
     */
    private static function fila(Suscripcion $suscripcion, Carbon $hoy): array
    {
        $taller = $suscripcion->taller;
        $proximo = $suscripcion->proximo_cobro_el;
        $estado = $suscripcion->estado;

        return [
            'uuid' => $suscripcion->uuid,
            'taller' => $taller->nombre,
            'ubicacion' => collect([$taller->departamento, $taller->municipio_zona])->filter()->unique()->join(' · '),
            'iniciales' => $taller->iniciales(),
            'plan' => $suscripcion->plan->nombre,
            'ciclo' => CicloDeSuscripcion::tryFrom($suscripcion->ciclo)?->etiqueta() ?? $suscripcion->ciclo,
            'estado' => $estado,
            'monto' => Quetzales::formato($suscripcion->monto_centavos),
            'pendiente' => $estado === EstadoSuscripcion::Pendiente,
            'cobro' => match (true) {
                $estado === EstadoSuscripcion::Cancelada => $suscripcion->cancelada_at !== null ? 'Canceló el '.self::fechaCorta($suscripcion->cancelada_at, false) : '—',
                $proximo === null => '—',
                $estado === EstadoSuscripcion::Pendiente && $proximo->lt($hoy) => 'Venció el '.self::fechaCorta($proximo, false),
                $estado === EstadoSuscripcion::Prueba => 'Cobra el '.self::fechaCorta($proximo, false),
                default => self::fechaCorta($proximo),
            },
        ];
    }

    /**
     * Lo que dibuja la ventana de la suscripción: a quién es y qué opciones hay.
     *
     * @param  Collection<int, Plan>  $planes
     * @return array<string, mixed>
     */
    private function ventana(Collection $planes): array
    {
        $suscripcion = $this->suscripcion((string) $this->gestionando);

        return [
            'taller' => $suscripcion->taller->nombre,
            'actual' => $suscripcion->plan->nombre.' · '.(CicloDeSuscripcion::tryFrom($suscripcion->ciclo)?->etiqueta() ?? $suscripcion->ciclo),
            'pendiente' => $suscripcion->estado === EstadoSuscripcion::Pendiente,
            'cancelada' => $suscripcion->estado === EstadoSuscripcion::Cancelada,
            'planes' => $planes->contains('uuid', $suscripcion->plan->uuid) ? $planes : $planes->push($suscripcion->plan),
            'ciclos' => self::ciclosDe($this->planPorUuid($this->planElegido)),
        ];
    }

    /**
     * Los ciclos que admite un plan: el gratuito no cobra; uno de pago admite los cuatro.
     *
     * @return list<CicloDeSuscripcion>
     */
    private static function ciclosDe(Plan $plan): array
    {
        return $plan->esGratis() ? [CicloDeSuscripcion::SinCobro] : CicloDeSuscripcion::cases();
    }

    /**
     * La suscripción vigente por su uuid público, con su taller y su plan.
     */
    private function suscripcion(string $uuid): Suscripcion
    {
        abort_unless(Str::isUuid($uuid), Response::HTTP_NOT_FOUND);

        return Suscripcion::query()->vigentes()->with(['taller', 'plan'])->where('uuid', $uuid)->firstOr(fn () => abort(Response::HTTP_NOT_FOUND));
    }

    private function planPorUuid(string $uuid): Plan
    {
        abort_unless(Str::isUuid($uuid), Response::HTTP_NOT_FOUND);

        return Plan::query()->where('uuid', $uuid)->firstOr(fn () => abort(Response::HTTP_NOT_FOUND));
    }
}
