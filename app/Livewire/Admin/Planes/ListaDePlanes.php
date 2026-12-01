<?php

namespace App\Livewire\Admin\Planes;

use App\Livewire\Admin\Planes\Concerns\ConAvisoDelServicio;
use App\Models\Plataforma\Plan;
use App\Services\Plataforma\Planes\GestorDePlanes;
use App\Services\Plataforma\Planes\OfertaDePlanes;
use App\Services\Plataforma\Planes\Quetzales;
use App\Services\Plataforma\Planes\ResumenDePlanes;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;

/**
 * Planes → pestaña Planes: una tarjeta por plan y, al crear o editar, la
 * pantalla del plan con su vista previa «Cómo lo ve el taller».
 *
 * Las reglas (no ocultar un plan con talleres, precios, nombre único) viven en
 * GestorDePlanes; esta pantalla solo arma el formulario y muestra el motivo.
 */
#[Lazy]
class ListaDePlanes extends Component
{
    use AuthorizesRequests, ConAvisoDelServicio;

    public const NUEVO = 'nuevo';

    private const PERMISO_GESTIONAR = 'admin.planes.gestionar';

    private const LARGO_BUSQUEDA = 80;

    /** Lo que se incluye en un plan: propiedad del formulario → etiqueta y ayuda del diseño. */
    private const INCLUSIONES = [
        'reportes' => ['Reportes y estadísticas', 'Ventas en el tiempo, top de servicios y entregas a tiempo'],
        'inventario' => ['Inventario de materiales', 'Existencias, punto de reorden y movimientos'],
        'capacidad' => ['Capacidad y agenda de producción', 'Carga por máquina y programación semanal'],
        'soporte' => ['Soporte prioritario', 'Respuesta en menos de 4 horas hábiles'],
    ];

    /** Columna de la base de cada inclusión del formulario. */
    private const COLUMNAS_DE_INCLUSION = [
        'reportes' => 'incluye_reportes',
        'inventario' => 'incluye_inventario',
        'capacidad' => 'incluye_capacidad',
        'soporte' => 'incluye_soporte_prioritario',
    ];

    /** Columna de la base → propiedad del formulario donde se muestra su error. */
    private const CAMPOS = [
        'nombre' => 'nombre',
        'descripcion' => 'descripcion',
        'precio_mensual_centavos' => 'mensual',
        'precio_anual_centavos' => 'anual',
        'limite_usuarios' => 'usuarios',
        'limite_pedidos_mes' => 'pedidos',
        'limite_maquinas' => 'maquinas',
    ];

    public string $busqueda = '';

    /** Pantalla abierta: ninguna (la lista), NUEVO o el uuid del plan que se edita. */
    #[Locked]
    public ?string $editando = null;

    public string $nombre = '';

    public string $descripcion = '';

    /** Precios en centavos. */
    public int $mensual = 0;

    public int $anual = 0;

    /** Límites como texto: vacío o 0 es «ilimitado». */
    public string $usuarios = '';

    public string $pedidos = '';

    public string $maquinas = '';

    public bool $reportes = true;

    public bool $inventario = true;

    public bool $capacidad = true;

    public bool $soporte = false;

    public bool $visible = true;

    public function placeholder(): View
    {
        return view('livewire.admin.planes.cargando');
    }

    public function boot(): void
    {
        $this->authorize('admin.planes.ver');
    }

    // --- Crear y editar ----------------------------------------------------

    public function crear(): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $this->volver();
        $this->editando = self::NUEVO;
    }

    public function editar(string $uuid): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $plan = $this->plan($uuid);

        $this->volver();
        $this->editando = $plan->uuid;
        $this->nombre = $plan->nombre;
        $this->descripcion = (string) $plan->descripcion;
        $this->mensual = $plan->precio_mensual_centavos;
        $this->anual = $plan->precio_anual_centavos;
        $this->usuarios = (string) ($plan->limite_usuarios ?? '');
        $this->pedidos = (string) ($plan->limite_pedidos_mes ?? '');
        $this->maquinas = (string) ($plan->limite_maquinas ?? '');
        $this->reportes = $plan->incluye_reportes;
        $this->inventario = $plan->incluye_inventario;
        $this->capacidad = $plan->incluye_capacidad;
        $this->soporte = $plan->incluye_soporte_prioritario;
        $this->visible = $plan->visible;
    }

    public function volver(): void
    {
        $this->reset('editando', 'nombre', 'descripcion', 'mensual', 'anual', 'usuarios', 'pedidos', 'maquinas', 'reportes', 'inventario', 'capacidad', 'soporte', 'visible');
        $this->aviso = null;
        $this->resetErrorBag();
    }

    public function guardar(GestorDePlanes $planes): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        abort_if($this->editando === null, Response::HTTP_NOT_FOUND);

        $this->nombre = trim($this->nombre);

        $guardado = $this->conAviso(function () use ($planes): void {
            $datos = $this->datos();

            $this->editando === self::NUEVO
                ? $planes->crear($datos, Auth::user())
                : $planes->actualizar($this->plan((string) $this->editando), $datos, Auth::user());
        }, self::CAMPOS + ['visible' => 'visible']);

        if ($guardado) {
            $this->volver();
        }
    }

    public function eliminar(GestorDePlanes $planes): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $plan = $this->plan((string) $this->editando);

        if ($this->conAviso(fn () => $planes->eliminar($plan, Auth::user()))) {
            $this->volver();
        }
    }

    /**
     * Normaliza lo que se escribe: los límites son solo dígitos.
     */
    public function updated(string $propiedad, mixed $valor): void
    {
        if (in_array($propiedad, ['usuarios', 'pedidos', 'maquinas'], true)) {
            $this->{$propiedad} = Str::substr(preg_replace('/\D/', '', (string) $valor) ?? '', 0, 7);
        }
    }

    // --- Desde la tarjeta --------------------------------------------------

    public function alternarVisibilidad(string $uuid, GestorDePlanes $planes): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $plan = $this->plan($uuid);

        $this->conAviso(fn () => $plan->visible
            ? $planes->ocultar($plan, Auth::user())
            : $planes->publicar($plan, Auth::user()));
    }

    // --- Pantalla ------------------------------------------------------------

    public function render(OfertaDePlanes $oferta, ResumenDePlanes $resumen, GestorDePlanes $gestor): View
    {
        $soloGratis = $oferta->soloGratis();
        $editando = $this->editando !== null;
        $planes = $editando ? new Collection : $this->planes($soloGratis);

        return view('livewire.admin.planes.lista-de-planes', [
            'conteos' => $resumen->pestanas(),
            'puedeGestionar' => Auth::user()->can(self::PERMISO_GESTIONAR),
            'soloGratis' => $soloGratis,
            'hayPlanes' => $planes->isNotEmpty() || $this->busqueda !== '',
            'tarjetas' => $planes->map(fn (Plan $plan): array => $this->tarjeta($plan))->all(),
            'editor' => $editando ? $this->editor($gestor) : null,
        ]);
    }

    /**
     * Los planes de la lista, con su número de talleres suscritos en una sola consulta.
     * Con la oferta «Solo Gratis» solo se muestran los gratuitos.
     *
     * @return Collection<int, Plan>
     */
    private function planes(bool $soloGratis): Collection
    {
        $texto = mb_substr(trim($this->busqueda), 0, self::LARGO_BUSQUEDA);

        return Plan::query()
            ->ordenados()
            ->when($soloGratis, fn (Builder $planes) => $planes->gratuitos())
            ->withCount(['suscripciones as suscritos' => fn (Builder $suscripciones) => $suscripciones->vigentes()->where('estado', '!=', 'cancelada')])
            ->when($texto !== '', function (Builder $planes) use ($texto): void {
                $patron = '%'.addcslashes($texto, '\\%_').'%';

                $planes->where(fn (Builder $coincide) => $coincide
                    ->where('nombre', 'ilike', $patron)
                    ->orWhere('descripcion', 'ilike', $patron)
                    ->orWhereHas('suscripciones', fn (Builder $suscripciones) => $suscripciones
                        ->vigentes()
                        ->whereHas('taller', fn (Builder $taller) => $taller->where('nombre', 'ilike', $patron))));
            })
            ->get();
    }

    /**
     * Lo que dibuja la tarjeta de un plan, ya resuelto.
     *
     * @return array<string, mixed>
     */
    private function tarjeta(Plan $plan): array
    {
        $conPrecio = ! $plan->esGratis();
        $ahorro = $conPrecio ? $plan->precio_mensual_centavos * 12 - $plan->precio_anual_centavos : 0;
        $suscritos = (int) $plan->getAttribute('suscritos');
        $bloqueado = $plan->visible && ($plan->es_base || $suscritos > 0);

        return [
            'uuid' => $plan->uuid,
            'nombre' => $plan->nombre,
            'descripcion' => (string) $plan->descripcion,
            'visible' => $plan->visible,
            'destacada' => $plan->visible && $conPrecio,
            'mensual' => Quetzales::formato($plan->precio_mensual_centavos),
            'anual' => $conPrecio ? Quetzales::formato($plan->precio_anual_centavos) : 'Sin cobro',
            'ahorro' => $ahorro > 0 && $plan->precio_anual_centavos > 0 ? 'Ahorra '.Quetzales::formato($ahorro) : null,
            'limites' => self::limites($plan),
            'suscritos' => $suscritos,
            'bloqueado' => $bloqueado,
            'nota' => match (true) {
                ! $bloqueado => null,
                $suscritos > 0 => 'No se puede ocultar: tiene '.($suscritos === 1 ? '1 taller suscrito' : "{$suscritos} talleres suscritos").'.',
                default => 'El plan base siempre está visible.',
            },
        ];
    }

    /**
     * Las cuatro líneas de límites de la tarjeta: usuarios, pedidos, máquinas
     * (o talleres, en un plan multitaller) y reportes.
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function limites(Plan $plan): array
    {
        $multitaller = $plan->limite_talleres > 1;

        return [
            ['Usuarios', $plan->limite_usuarios === null ? 'Ilimitados' : (string) $plan->limite_usuarios],
            ['Pedidos por mes', $plan->limite_pedidos_mes === null ? 'Ilimitados' : (string) $plan->limite_pedidos_mes],
            $multitaller
                ? ['Talleres', "Hasta {$plan->limite_talleres}"]
                : ['Máquinas', $plan->limite_maquinas === null ? 'Ilimitadas' : (string) $plan->limite_maquinas],
            ['Reportes', match (true) {
                ! $plan->incluye_reportes => 'No incluye',
                $multitaller => 'Consolidados',
                default => 'Completos',
            }],
        ];
    }

    /**
     * Todo lo que dibuja la pantalla del plan: títulos, aviso de ahorro, vista previa y estado del botón.
     *
     * @return array<string, mixed>
     */
    private function editor(GestorDePlanes $gestor): array
    {
        $esNuevo = $this->editando === self::NUEVO;
        $plan = $esNuevo ? null : $this->plan((string) $this->editando);
        $suscritos = $plan === null ? 0 : $gestor->talleresSuscritos($plan);

        $ahorro = $this->mensual > 0 && $this->anual > 0 ? $this->mensual * 12 - $this->anual : 0;
        $porcentaje = $ahorro > 0 ? (int) round($ahorro / ($this->mensual * 12) * 100) : 0;

        return [
            'esNuevo' => $esNuevo,
            'esBase' => $plan?->es_base === true,
            'titulo' => $esNuevo ? 'Crear plan' : 'Editar '.$plan->nombre,
            'subtitulo' => $esNuevo
                ? 'Definí el precio y los límites. Mientras esté oculto, ningún taller lo va a ver.'
                : 'Los cambios de precio aplican en la próxima renovación de cada taller suscrito.',
            'listo' => mb_strlen(trim($this->nombre)) > 2,
            'ahorro' => [
                'texto' => match (true) {
                    $this->mensual === 0 => 'Sin precio mensual, el plan queda como gratuito para el taller.',
                    $this->anual === 0 => 'Poné el precio anual para ofrecer el pago adelantado.',
                    $ahorro > 0 => "Pagando el año completo el taller ahorra {$porcentaje}% contra los 12 meses sueltos.",
                    default => 'El anual sale igual o más caro que 12 meses sueltos. Revisalo.',
                },
                'valor' => $ahorro > 0 ? Quetzales::formato($ahorro) : null,
                'tono' => match (true) {
                    $this->mensual === 0 => 'neutro',
                    $ahorro > 0 => 'exito',
                    default => 'ambar',
                },
            ],
            'inclusiones' => array_map(
                fn (string $propiedad, array $textos): array => ['propiedad' => $propiedad, 'etiqueta' => $textos[0], 'ayuda' => $textos[1], 'activa' => $this->{$propiedad}],
                array_keys(self::INCLUSIONES),
                self::INCLUSIONES,
            ),
            'previa' => [
                'nombre' => $this->nombre !== '' ? $this->nombre : 'Plan sin nombre',
                'precio' => Quetzales::formato($this->mensual).' / mes',
                'descripcion' => $this->descripcion !== '' ? $this->descripcion : 'Todavía no le pusiste descripción; el taller ve esta línea al elegir su plan.',
                'lista' => [
                    self::limiteEnTexto($this->usuarios, 'usuario', 'usuarios', 'Usuarios ilimitados'),
                    self::limiteEnTexto($this->pedidos, 'pedido por mes', 'pedidos por mes', 'Pedidos ilimitados'),
                    self::limiteEnTexto($this->maquinas, 'máquina', 'máquinas', 'Máquinas ilimitadas'),
                    ...array_values(array_map(
                        fn (string $propiedad): string => self::INCLUSIONES[$propiedad][0],
                        array_filter(array_keys(self::INCLUSIONES), fn (string $propiedad): bool => $this->{$propiedad}),
                    )),
                ],
            ],
            'impacto' => $suscritos > 0
                ? 'Este plan tiene '.($suscritos === 1 ? '1 taller suscrito' : "{$suscritos} talleres suscritos").': el precio nuevo les aplica en su próxima renovación, no de inmediato.'
                : null,
        ];
    }

    private static function limiteEnTexto(string $valor, string $singular, string $plural, string $ilimitado): string
    {
        return $valor === '' || (int) $valor === 0 ? $ilimitado : (int) $valor.' '.((int) $valor === 1 ? $singular : $plural);
    }

    /**
     * @return array<string, mixed> columnas del plan que arma el formulario
     */
    private function datos(): array
    {
        $datos = [
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'precio_mensual_centavos' => $this->mensual,
            'precio_anual_centavos' => $this->anual,
            'limite_usuarios' => (int) $this->usuarios,
            'limite_pedidos_mes' => (int) $this->pedidos,
            'limite_maquinas' => (int) $this->maquinas,
            'visible' => $this->visible,
        ];

        foreach (self::COLUMNAS_DE_INCLUSION as $propiedad => $columna) {
            $datos[$columna] = $this->{$propiedad};
        }

        return $datos;
    }

    /**
     * El plan por su uuid público. Nunca se confía en un id que venga del navegador.
     */
    private function plan(string $uuid): Plan
    {
        abort_unless(Str::isUuid($uuid), Response::HTTP_NOT_FOUND);

        return Plan::query()->where('uuid', $uuid)->firstOr(fn () => abort(Response::HTTP_NOT_FOUND));
    }
}
