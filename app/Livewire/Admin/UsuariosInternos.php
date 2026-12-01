<?php

namespace App\Livewire\Admin;

use App\Enums\AmbitoRol;
use App\Enums\ClaveRol;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Usuarios\GestorEquipoInterno;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;

/**
 * Equipo interno de Crokis: quién entra al panel, con qué rol y en qué estado.
 *
 * Ver exige `admin.internos.ver`; toda acción que cambia algo exige
 * `admin.internos.gestionar` y delega sus reglas en los servicios. Desde acá
 * solo se alcanzan cuentas internas: nunca una de taller.
 */
#[Layout('components.layouts.admin', [
    'seccion' => 'internos',
    'subtitulo' => 'Equipo de Crokis',
    'tituloCorto' => 'Equipo',
    'buscador' => 'Buscar por nombre o correo',
    'buscadorEtiqueta' => 'Buscar usuario interno',
])]
class UsuariosInternos extends Component
{
    use AuthorizesRequests;

    public const MODAL_INVITAR = 'invitar';

    public const MODAL_EDITAR = 'editar';

    private const PERMISO_VER = 'admin.internos.ver';

    private const PERMISO_GESTIONAR = 'admin.internos.gestionar';

    private const MENSAJE_ROL = 'Ese rol no existe en el equipo interno.';

    private const LARGO_BUSQUEDA = 80;

    /** Días durante los que el último ingreso se cuenta en relativo («Hace 2 horas»). */
    private const DIAS_EN_RELATIVO = 7;

    public string $busqueda = '';

    /** Modal abierto: uno de MODAL_* o ninguno. */
    #[Locked]
    public ?string $modal = null;

    /** Uuid de la persona que se está editando. */
    #[Locked]
    public ?string $editando = null;

    // Campos del modal abierto (invitar usa correo y rol; editar, los tres).
    public string $nombre = '';

    public string $correo = '';

    public string $rol = ClaveRol::Soporte->value;

    /**
     * Uuids a los que se les reenvió la invitación durante esta visita.
     *
     * @var list<string>
     */
    #[Locked]
    public array $reenviados = [];

    /** Motivo por el que no se pudo hacer la última acción sobre la lista. */
    #[Locked]
    public ?string $aviso = null;

    /** Cambia cuando una acción falla, para que la fila vuelva a dibujar sus controles. */
    protected string $sello = '';

    public function boot(): void
    {
        $this->authorize(self::PERMISO_VER);
    }

    // --- Invitar ----------------------------------------------------------

    public function abrirInvitacion(): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $this->abrirModal(self::MODAL_INVITAR);
    }

    public function invitar(GestorInvitaciones $invitaciones): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $this->correo = self::normalizarCorreo($this->correo);

        $this->validate(
            ['correo' => ['required', 'string', 'email', 'max:190'], 'rol' => $this->reglasDeRol()],
            ['correo' => 'Ese correo no se ve bien. Revisalo.', 'rol' => self::MENSAJE_ROL],
        );

        $invitaciones->invitarInterno(
            GestorInvitaciones::nombreDesdeCorreo($this->correo),
            $this->correo,
            $this->rolInterno($this->rol),
            Auth::user(),
        );

        $this->cerrarModal();
    }

    // --- Editar -----------------------------------------------------------

    public function editar(string $uuid): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $usuario = $this->interno($uuid);

        $this->abrirModal(self::MODAL_EDITAR);
        $this->editando = $usuario->uuid;
        $this->nombre = $usuario->nombre;
        $this->correo = $usuario->correo;
        $this->rol = (string) $usuario->rolInterno?->clave;
    }

    public function guardarEdicion(GestorEquipoInterno $equipo): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);

        $usuario = $this->interno((string) $this->editando);

        $this->nombre = trim($this->nombre);
        $this->correo = self::normalizarCorreo($this->correo);

        $this->validate(
            [
                'nombre' => ['required', 'string', 'min:3', 'max:120'],
                'correo' => [
                    'bail', 'required', 'string', 'email', 'max:190',
                    $this->reglaDeDominioInterno(),
                    Rule::unique(Usuario::class, 'correo')->ignore($usuario),
                ],
                'rol' => $this->reglasDeRol(),
            ],
            [
                'nombre' => 'Poné el nombre completo.',
                'correo.unique' => 'Ya existe una cuenta con ese correo.',
                'correo' => 'Ese correo no se ve bien.',
                'rol' => self::MENSAJE_ROL,
            ],
        );

        // Datos y rol se guardan juntos: si una regla frena el cambio de rol, no queda nada a medias.
        DB::transaction(function () use ($equipo, $usuario): void {
            $equipo->actualizarDatos($usuario, $this->nombre, $this->correo, Auth::user());
            $equipo->cambiarRol($usuario, $this->rolInterno($this->rol), Auth::user());
        });

        $this->cerrarModal();
    }

    public function cerrarModal(): void
    {
        $this->reset('modal', 'editando', 'nombre', 'correo', 'rol');
        $this->resetValidation();
    }

    // --- Acciones de la lista ---------------------------------------------

    public function cambiarRol(string $uuid, string $clave, GestorEquipoInterno $equipo): void
    {
        $this->sobreLaLista(fn () => $equipo->cambiarRol($this->interno($uuid), $this->rolInterno($clave), Auth::user()));
    }

    public function desactivar(string $uuid, GestorEquipoInterno $equipo): void
    {
        $this->sobreLaLista(fn () => $equipo->desactivar($this->interno($uuid), Auth::user()));
    }

    public function reactivar(string $uuid, GestorEquipoInterno $equipo): void
    {
        $this->sobreLaLista(fn () => $equipo->reactivar($this->interno($uuid), Auth::user()));
    }

    public function reenviar(string $uuid, GestorInvitaciones $invitaciones): void
    {
        $this->sobreLaLista(function () use ($uuid, $invitaciones): void {
            $usuario = $this->interno($uuid);

            $invitaciones->reenviar($usuario, null, Auth::user());

            $this->reenviados = array_values(array_unique([...$this->reenviados, $usuario->uuid]));
        });
    }

    public function descartarAviso(): void
    {
        $this->aviso = null;
    }

    // --- Datos de la pantalla ---------------------------------------------

    /**
     * Roles del equipo interno, en el orden del diseño.
     *
     * @return Collection<int, Rol>
     */
    #[Computed]
    public function roles(): Collection
    {
        return Rol::query()->deAmbito(AmbitoRol::Interno)->get();
    }

    public function render(GestorEquipoInterno $equipo): View
    {
        $porEstado = $this->internos()->toBase()
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        $total = (int) $porEstado->sum();
        $usuarios = $total > 1 ? $this->buscar() : new Collection;

        return view('livewire.admin.usuarios-internos', [
            'vacio' => $total <= 1,
            'resumen' => self::resumen($total, $porEstado->all()),
            'filas' => $this->filas($usuarios, $equipo),
            'puedeGestionar' => Auth::user()->can(self::PERMISO_GESTIONAR),
            'dominio' => (string) config('crokis.acceso.dominio_interno'),
            'edicion' => $this->edicion($equipo),
            'sello' => $this->sello,
        ]);
    }

    /**
     * @return Collection<int, Usuario>
     */
    private function buscar(): Collection
    {
        $texto = mb_substr(trim($this->busqueda), 0, self::LARGO_BUSQUEDA);

        return $this->internos()
            ->with('rolInterno')
            ->when($texto !== '', function (Builder $consulta) use ($texto): void {
                $patron = '%'.addcslashes($texto, '\\%_').'%';

                $consulta->where(function (Builder $coincide) use ($patron): void {
                    $coincide->where('nombre', 'ilike', $patron)
                        ->orWhere('correo', 'ilike', $patron)
                        ->orWhereHas('rolInterno', fn (Builder $rol) => $rol->where('nombre', 'ilike', $patron));
                });
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Lo que la vista necesita de cada persona, ya resuelto.
     *
     * @param  Collection<int, Usuario>  $usuarios
     * @return list<array<string, mixed>>
     */
    private function filas(Collection $usuarios, GestorEquipoInterno $equipo): array
    {
        $actor = Auth::user();
        $invitados = $this->ultimosEnvios($usuarios);

        return $usuarios->map(function (Usuario $usuario) use ($actor, $equipo, $invitados): array {
            $esVos = $usuario->is($actor);

            return [
                'uuid' => $usuario->uuid,
                'nombre' => $usuario->nombre,
                'correo' => $usuario->correo,
                'iniciales' => $usuario->iniciales(),
                'esVos' => $esVos,
                'rol' => (string) $usuario->rolInterno?->clave,
                'esSuperAdmin' => $usuario->rolInterno?->es(ClaveRol::SuperAdmin) === true,
                'estado' => $usuario->estado,
                // Nadie cambia su propio rol ni se desactiva, y siempre queda un Super-admin activo.
                'bloqueado' => $esVos || $equipo->esElUnicoSuperAdmin($usuario),
                'actividad' => $usuario->estado === EstadoUsuario::Pendiente
                    ? self::invitadoHace($invitados[$usuario->getKey()] ?? $usuario->created_at)
                    : 'Último acceso: '.self::ultimoAcceso($usuario, $esVos),
                'reenviado' => in_array($usuario->uuid, $this->reenviados, true),
            ];
        })->all();
    }

    /**
     * Encabezado y bloqueos del modal de edición, según a quién se edita.
     *
     * @return array{nombre: string, esVos: bool, rolBloqueado: bool}|null
     */
    private function edicion(GestorEquipoInterno $equipo): ?array
    {
        if ($this->modal !== self::MODAL_EDITAR) {
            return null;
        }

        $usuario = $this->interno((string) $this->editando);
        $esVos = $usuario->is(Auth::user());

        return [
            'nombre' => $usuario->nombre,
            'esVos' => $esVos,
            'rolBloqueado' => $esVos || $equipo->esElUnicoSuperAdmin($usuario),
        ];
    }

    /**
     * Fecha del último envío de la invitación interna de cada persona pendiente.
     *
     * @param  Collection<int, Usuario>  $usuarios
     * @return array<int, Carbon>
     */
    private function ultimosEnvios(Collection $usuarios): array
    {
        $pendientes = $usuarios->where('estado', EstadoUsuario::Pendiente)->modelKeys();

        if ($pendientes === []) {
            return [];
        }

        return Invitacion::query()
            ->whereNull('taller_id')
            ->whereIn('usuario_id', $pendientes)
            ->toBase()
            ->selectRaw('usuario_id, max(ultimo_envio_at) as ultimo')
            ->groupBy('usuario_id')
            ->pluck('ultimo', 'usuario_id')
            ->map(static fn (string $ultimo): Carbon => Carbon::parse($ultimo))
            ->all();
    }

    /**
     * @param  array<string, int>  $porEstado
     */
    private static function resumen(int $total, array $porEstado): string
    {
        if ($total <= 1) {
            return 'Solo tu cuenta tiene acceso al panel';
        }

        $partes = ["{$total} usuarios"];

        foreach ([
            [EstadoUsuario::Activo, 'activo', 'activos'],
            [EstadoUsuario::Pendiente, 'por activar', 'por activar'],
            [EstadoUsuario::Desactivado, 'desactivado', 'desactivados'],
        ] as [$estado, $uno, $varios]) {
            $cantidad = (int) ($porEstado[$estado->value] ?? 0);

            if ($cantidad > 0) {
                $partes[] = $cantidad.' '.($cantidad === 1 ? $uno : $varios);
            }
        }

        return implode(' · ', $partes);
    }

    private static function invitadoHace(Carbon $envio): string
    {
        $dias = (int) $envio->copy()->startOfDay()->diffInDays(now()->startOfDay());

        return match (true) {
            $dias <= 0 => 'Invitado hoy',
            $dias === 1 => 'Invitado hace 1 día',
            default => "Invitado hace {$dias} días",
        };
    }

    private static function ultimoAcceso(Usuario $usuario, bool $esVos): string
    {
        $ingreso = $usuario->ultimo_ingreso_at;

        return match (true) {
            $esVos => 'Ahora mismo',
            $ingreso === null => 'Sin ingresar',
            $ingreso->greaterThan(now()->subMinute()) => 'Ahora mismo',
            $ingreso->greaterThan(now()->subDays(self::DIAS_EN_RELATIVO)) => Str::ucfirst($ingreso->diffForHumans()),
            // «14 jul 2026»: el mes abreviado, sin el punto que agrega la traducción.
            default => str_replace('.', '', $ingreso->translatedFormat('j M Y')),
        };
    }

    // --- Piezas -----------------------------------------------------------

    /**
     * Ejecuta una acción sobre alguien de la lista. Si una regla de negocio
     * la impide, muestra el motivo en vez de dejar la fila a medias.
     */
    private function sobreLaLista(Closure $accion): void
    {
        $this->authorize(self::PERMISO_GESTIONAR);
        $this->aviso = null;

        try {
            $accion();
        } catch (ValidationException $excepcion) {
            $this->aviso = (string) Arr::first(Arr::flatten($excepcion->errors()));
            $this->sello = Str::random(6);
        }
    }

    private function abrirModal(string $modal): void
    {
        $this->cerrarModal();
        $this->aviso = null;
        $this->modal = $modal;
    }

    /**
     * Cuentas del equipo interno: el único universo de esta pantalla.
     *
     * @return Builder<Usuario>
     */
    private function internos(): Builder
    {
        return Usuario::query()->where('tipo', TipoUsuario::Interno);
    }

    /**
     * Persona interna por su uuid público. Una cuenta de taller no existe acá.
     */
    private function interno(string $uuid): Usuario
    {
        abort_unless(Str::isUuid($uuid), Response::HTTP_NOT_FOUND);

        $usuario = $this->internos()->with('rolInterno')->where('uuid', $uuid)->first();

        abort_if($usuario === null, Response::HTTP_NOT_FOUND);

        return $usuario;
    }

    /**
     * @throws ValidationException si la clave no es de un rol interno
     */
    private function rolInterno(string $clave): Rol
    {
        return $this->roles->firstWhere('clave', $clave)
            ?? throw ValidationException::withMessages(['rol' => self::MENSAJE_ROL]);
    }

    /**
     * @return list<mixed>
     */
    private function reglasDeRol(): array
    {
        return ['required', 'string', Rule::in($this->roles->pluck('clave')->all())];
    }

    /**
     * El equipo interno usa correos de su propio dominio, también al editarlos.
     */
    private function reglaDeDominioInterno(): Closure
    {
        return static function (string $atributo, mixed $valor, Closure $fallar): void {
            $dominio = (string) config('crokis.acceso.dominio_interno');

            if ($dominio !== '' && ! str_ends_with((string) $valor, '@'.$dominio)) {
                $fallar("El equipo interno usa correos @{$dominio}.");
            }
        };
    }

    private static function normalizarCorreo(string $correo): string
    {
        return mb_strtolower(trim($correo));
    }
}
