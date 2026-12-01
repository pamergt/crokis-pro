<?php

namespace App\Livewire\Admin\Planes;

use App\Enums\EstadoDeCupon;
use App\Enums\TipoDeCupon;
use App\Livewire\Admin\Planes\Concerns\ConAvisoDelServicio;
use App\Livewire\Admin\Planes\Concerns\ConFormatoDeFechas;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Plan;
use App\Services\Plataforma\Planes\CalculadoraDeDescuento;
use App\Services\Plataforma\Planes\GestorDeCupones;
use App\Services\Plataforma\Planes\OfertaDePlanes;
use App\Services\Plataforma\Planes\Quetzales;
use App\Services\Plataforma\Planes\ResumenDePlanes;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;

/**
 * Planes → pestaña Cupones: la tabla de cupones con sus acciones y la pantalla
 * para crear uno o ajustar la vigencia y el límite de uno existente.
 *
 * Un cupón vencido se «extiende» y uno agotado «sube su límite»: ambos abren la
 * pantalla del cupón con el cambio propuesto. Las reglas viven en
 * GestorDeCupones; esta pantalla arma el formulario y muestra el motivo.
 */
#[Lazy]
class ListaDeCupones extends Component
{
    use AuthorizesRequests, ConAvisoDelServicio, ConFormatoDeFechas;

    public const NUEVO = 'nuevo';

    private const PERMISO_GESTIONAR = 'admin.planes.gestionar';

    private const LARGO_BUSQUEDA = 40;

    private const POR_VEZ = 30;

    /** Usos que suma «Subir límite». */
    private const USOS_AL_SUBIR = 10;

    /** Meses por delante que propone «Extender» y un cupón nuevo (hasta fin de mes). */
    private const MESES_DE_VIGENCIA = 3;

    public string $busqueda = '';

    #[Locked]
    public int $limite = self::POR_VEZ;

    /** Pantalla abierta: ninguna (la tabla), NUEVO o el uuid del cupón que se ajusta. */
    #[Locked]
    public ?string $editando = null;

    public string $codigo = '';

    /** Valor de TipoDeCupon. */
    public string $tipo = 'porcentaje';

    /** Porcentaje o meses, como texto de dígitos. */
    public string $valor = '';

    /** Descuento de un cupón de monto fijo, en centavos. */
    public int $monto = 0;

    /** Vacío o 0 es «sin límite». */
    public string $limiteUsos = '';

    public string $desde = '';

    public string $hasta = '';

    /**
     * Uuid de los planes de pago donde aplica.
     *
     * @var list<string>
     */
    public array $planes = [];

    public function placeholder(): View
    {
        return view('livewire.admin.planes.cargando');
    }

    public function boot(): void
    {
        $this->authorize('admin.planes.ver');
    }

    // --- Crear y ajustar -----------------------------------------------------

    public function crear(): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $this->volver();
        $this->editando = self::NUEVO;
        $this->desde = today()->toDateString();
        $this->hasta = $this->vigenciaPropuesta();
        $primero = Plan::query()->dePago()->ordenados()->value('uuid');
        $this->planes = $primero === null ? [] : [$primero];
    }

    /**
     * @param  string  $propuesta  `extender` propone una vigencia nueva; `limite` suma usos al límite
     */
    public function ajustar(string $uuid, string $propuesta = ''): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $cupon = $this->cupon($uuid);
        $cupon->load('planes');

        $this->volver();
        $this->editando = $cupon->uuid;
        $this->codigo = $cupon->codigo;
        $this->tipo = $cupon->tipo->value;
        $this->valor = $cupon->tipo === TipoDeCupon::MontoFijo ? '' : (string) $cupon->valor;
        $this->monto = $cupon->tipo === TipoDeCupon::MontoFijo ? $cupon->valor : 0;
        $this->limiteUsos = $cupon->limite_usos === null ? '' : (string) ($cupon->limite_usos + ($propuesta === 'limite' ? self::USOS_AL_SUBIR : 0));
        $this->desde = $cupon->valido_desde->toDateString();
        $this->hasta = $propuesta === 'extender' ? $this->vigenciaPropuesta() : $cupon->valido_hasta->toDateString();
        $this->planes = Plan::query()->dePago()
            ->when(! $cupon->aplica_a_todos, fn (Builder $planes) => $planes->whereIn('id', $cupon->planes->modelKeys()))
            ->pluck('uuid')
            ->all();
    }

    public function volver(): void
    {
        $this->reset('editando', 'codigo', 'tipo', 'valor', 'monto', 'limiteUsos', 'desde', 'hasta', 'planes');
        $this->aviso = null;
        $this->resetErrorBag();
    }

    public function elegirTipo(string $tipo): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        // El tipo de un cupón creado no cambia.
        abort_unless($this->editando === self::NUEVO && TipoDeCupon::tryFrom($tipo) !== null, Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->tipo = $tipo;
        $this->reset('valor', 'monto');
        $this->resetErrorBag(['valor', 'monto']);
    }

    public function alternarPlan(string $uuid): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        abort_unless(Str::isUuid($uuid), Response::HTTP_NOT_FOUND);

        $this->planes = in_array($uuid, $this->planes, true)
            ? array_values(array_diff($this->planes, [$uuid]))
            : [...$this->planes, $uuid];
    }

    public function guardar(GestorDeCupones $cupones): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        abort_if($this->editando === null, Response::HTTP_NOT_FOUND);

        $this->codigo = self::normalizarCodigo($this->codigo);

        $guardado = $this->conAviso(function () use ($cupones): void {
            $datos = [
                'limite_usos' => (int) $this->limiteUsos,
                'valido_desde' => $this->desde,
                'valido_hasta' => $this->hasta,
                'planes' => $this->planes,
            ];

            $this->editando === self::NUEVO
                ? $cupones->crear([...$datos, 'codigo' => $this->codigo, 'tipo' => $this->tipo, 'valor' => $this->valorEnteroDelFormulario()], Auth::user())
                : $cupones->actualizar($this->cupon((string) $this->editando), $datos, Auth::user());
        }, [
            'codigo' => 'codigo',
            'tipo' => 'tipo',
            'valor' => $this->tipo === TipoDeCupon::MontoFijo->value ? 'monto' : 'valor',
            'limite_usos' => 'limiteUsos',
            'valido_desde' => 'desde',
            'valido_hasta' => 'hasta',
            'planes' => 'planes',
        ]);

        if ($guardado) {
            $this->volver();
        }
    }

    /**
     * Normaliza lo que se escribe: el código va en mayúsculas sin símbolos y
     * el porcentaje, los meses y el límite son solo dígitos.
     */
    public function updated(string $propiedad, mixed $valor): void
    {
        match ($propiedad) {
            'codigo' => $this->codigo = self::normalizarCodigo((string) $valor),
            'valor' => $this->valor = Str::substr(preg_replace('/\D/', '', (string) $valor) ?? '', 0, 3),
            'limiteUsos' => $this->limiteUsos = Str::substr(preg_replace('/\D/', '', (string) $valor) ?? '', 0, 7),
            default => null,
        };
    }

    // --- Desde la tabla ------------------------------------------------------

    public function pausar(string $uuid, GestorDeCupones $cupones): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $cupon = $this->cupon($uuid);

        $this->conAviso(fn () => $cupones->pausar($cupon, Auth::user()));
    }

    public function activar(string $uuid, GestorDeCupones $cupones): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $cupon = $this->cupon($uuid);

        $this->conAviso(fn () => $cupones->activar($cupon, Auth::user()));
    }

    public function updatedBusqueda(): void
    {
        $this->limite = self::POR_VEZ;
    }

    public function mostrarMas(): void
    {
        $this->limite += self::POR_VEZ;
    }

    // --- Pantalla --------------------------------------------------------------

    public function render(OfertaDePlanes $oferta, ResumenDePlanes $resumen, CalculadoraDeDescuento $calculadora): View
    {
        $soloGratis = $oferta->soloGratis();
        $puedeGestionar = Auth::user()->can(self::PERMISO_GESTIONAR);

        $vista = [
            'conteos' => $resumen->pestanas(),
            'puedeGestionar' => $puedeGestionar,
            'soloGratis' => $soloGratis,
            'sinPlanes' => Plan::query()->doesntExist(),
            'puedeCrear' => $puedeGestionar && ! $soloGratis,
            'editor' => null,
            'filas' => [],
            'hayMas' => false,
            'hayCupones' => false,
        ];

        if ($this->editando !== null) {
            return view('livewire.admin.planes.lista-de-cupones', [...$vista, 'editor' => $this->editor($calculadora)]);
        }

        if ($soloGratis) {
            return view('livewire.admin.planes.lista-de-cupones', $vista);
        }

        $cupones = $this->cupones();
        $hoy = today();

        return view('livewire.admin.planes.lista-de-cupones', [
            ...$vista,
            'hayCupones' => $cupones['hay'],
            'hayMas' => $cupones['hayMas'],
            'filas' => $cupones['filas']->map(fn (Cupon $cupon): array => $this->fila($cupon, $hoy))->all(),
        ]);
    }

    /**
     * La página de cupones, del más reciente al más antiguo, con sus planes cargados de una vez.
     *
     * @return array{hay: bool, hayMas: bool, filas: Collection<int, Cupon>}
     */
    private function cupones(): array
    {
        $texto = mb_substr(trim($this->busqueda), 0, self::LARGO_BUSQUEDA);

        $pagina = Cupon::query()
            ->recientes()
            ->with('planes')
            ->when($texto !== '', fn (Builder $cupones) => $cupones->where('codigo', 'ilike', '%'.addcslashes($texto, '\\%_').'%'))
            ->limit($this->limite + 1)
            ->get();

        return [
            'hay' => $pagina->isNotEmpty() || $texto !== '' && Cupon::query()->exists(),
            'hayMas' => $pagina->count() > $this->limite,
            'filas' => $pagina->take($this->limite),
        ];
    }

    /**
     * Lo que la tabla necesita de cada cupón, ya resuelto.
     *
     * @return array<string, mixed>
     */
    private function fila(Cupon $cupon, Carbon $hoy): array
    {
        $estado = $cupon->estado($hoy);
        $usos = $cupon->usos;
        $limite = $cupon->limite_usos;

        return [
            'uuid' => $cupon->uuid,
            'codigo' => $cupon->codigo,
            'aplica' => $cupon->aplica_a_todos ? 'Todos los planes' : $cupon->planes->sortBy('orden')->pluck('nombre')->join(', '),
            'vigencia' => self::fechaCorta($cupon->valido_desde).' – '.self::fechaCorta($cupon->valido_hasta),
            'descuento' => match ($cupon->tipo) {
                TipoDeCupon::Porcentaje => "{$cupon->valor}% off",
                TipoDeCupon::MontoFijo => Quetzales::formato($cupon->valor).' off',
                TipoDeCupon::MesesGratis => $cupon->valor === 1 ? '1 mes gratis' : "{$cupon->valor} meses gratis",
            },
            'usos' => $limite !== null ? "{$usos} de {$limite}" : ($usos === 1 ? '1 uso' : "{$usos} usos"),
            // Sin límite no hay proporción que mostrar: la barra queda en un sexto, como en el diseño.
            'porcentajeDeUso' => $limite !== null ? min(100, (int) round($usos / $limite * 100)) : 6,
            'estado' => $estado,
            'colores' => $estado->colores(),
            'activo' => $estado === EstadoDeCupon::Activo,
            'agotado' => $cupon->estaAgotado(),
            'cerrado' => $estado->estaCerrado(),
            'accion' => match (true) {
                $estado === EstadoDeCupon::Vencido => ['Extender', "ajustar('{$cupon->uuid}', 'extender')", false],
                $estado === EstadoDeCupon::Agotado => ['Subir límite', "ajustar('{$cupon->uuid}', 'limite')", false],
                $estado === EstadoDeCupon::Activo => ['Pausar', "pausar('{$cupon->uuid}')", true],
                default => ['Activar', "activar('{$cupon->uuid}')", false],
            },
        ];
    }

    /**
     * Todo lo que dibuja la pantalla del cupón: vista previa «Qué va a pasar» y estado del botón.
     *
     * @return array<string, mixed>
     */
    private function editor(CalculadoraDeDescuento $calculadora): array
    {
        $esNuevo = $this->editando === self::NUEVO;
        $tipo = TipoDeCupon::tryFrom($this->tipo) ?? TipoDeCupon::Porcentaje;
        $valor = $this->valorEnteroDelFormulario();

        $disponibles = Plan::query()->dePago()->ordenados()->get(['id', 'uuid', 'nombre', 'precio_mensual_centavos']);

        // La vista previa usa el precio del primer plan elegido (o, sin elegir, el del primer plan de pago).
        $referencia = $disponibles->first(fn (Plan $plan): bool => in_array($plan->uuid, $this->planes, true)) ?? $disponibles->first();
        $precio = $referencia?->precio_mensual_centavos ?? 0;
        $cobro = $calculadora->primerCobro($precio, $tipo, $valor);

        return [
            'esNuevo' => $esNuevo,
            'titulo' => $esNuevo ? 'Crear cupón' : 'Editar cupón',
            'subtitulo' => $esNuevo
                ? 'Un descuento sobre la suscripción a Crokis Pro. El taller lo aplica al contratar o al renovar.'
                : 'Ajustá la vigencia, el límite de usos o los planes. El código y el descuento no se cambian.',
            'tipos' => TipoDeCupon::cases(),
            'etiquetaDelValor' => match ($tipo) {
                TipoDeCupon::Porcentaje => 'Porcentaje de descuento',
                TipoDeCupon::MontoFijo => 'Monto de descuento',
                TipoDeCupon::MesesGratis => 'Meses gratis',
            },
            'codigoCorto' => $this->codigo !== '' && mb_strlen($this->codigo) < 4,
            'listo' => mb_strlen($this->codigo) >= 4 && $valor > 0 && $this->planes !== [],
            'disponibles' => $disponibles,
            'previa' => [
                'codigo' => $this->codigo !== '' ? $this->codigo : 'SINCÓDIGO',
                'texto' => match (true) {
                    $valor <= 0 => 'Poné el valor del descuento para ver cuánto pagaría el taller.',
                    $tipo === TipoDeCupon::Porcentaje => 'El taller paga '.(100 - min(100, $valor)).'% de su suscripción mientras el cupón esté vigente.',
                    $tipo === TipoDeCupon::MontoFijo => 'Se le descuentan '.Quetzales::formato($valor).' de cada cobro mientras el cupón esté vigente.',
                    default => "No se le cobra durante los primeros {$valor} meses.",
                },
                'etiqueta' => $tipo === TipoDeCupon::MesesGratis ? 'Deja de cobrar' : 'Sobre el plan de '.Quetzales::formato($precio).' paga',
                'monto' => match (true) {
                    $valor <= 0 => '—',
                    $tipo === TipoDeCupon::MesesGratis => Quetzales::formato($precio * $valor),
                    default => Quetzales::formato($cobro, compacto: false),
                },
            ],
        ];
    }

    /**
     * El valor del descuento según el tipo elegido: centavos en el monto fijo; porcentaje o meses en los demás.
     */
    private function valorEnteroDelFormulario(): int
    {
        return $this->tipo === TipoDeCupon::MontoFijo->value ? $this->monto : (int) $this->valor;
    }

    private function vigenciaPropuesta(): string
    {
        return today()->addMonths(self::MESES_DE_VIGENCIA)->endOfMonth()->toDateString();
    }

    private static function normalizarCodigo(string $codigo): string
    {
        return Str::substr(preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($codigo)) ?? '', 0, 40);
    }

    /**
     * El cupón por su uuid público. Nunca se confía en un id que venga del navegador.
     */
    private function cupon(string $uuid): Cupon
    {
        abort_unless(Str::isUuid($uuid), Response::HTTP_NOT_FOUND);

        return Cupon::query()->where('uuid', $uuid)->firstOr(fn () => abort(Response::HTTP_NOT_FOUND));
    }
}
