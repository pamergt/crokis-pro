<?php

namespace App\Livewire\Admin;

use App\Models\Plataforma\Plan;
use App\Services\Plataforma\Talleres\AltaDeTaller;
use App\Services\Plataforma\Talleres\DatosDeAlta;
use App\Services\Plataforma\Talleres\PlanesDelTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Alta de un taller. En Crokis no hay registro abierto: lo crea el equipo, con
 * su plan y el usuario que será su Dueño, y a ese usuario le llega el enlace
 * de activación. Pide `admin.talleres.gestionar`.
 */
#[Layout('components.layouts.admin', [
    'seccion' => 'talleres',
    'subtitulo' => 'Alta de taller',
    'tituloCorto' => 'Talleres',
    'buscador' => 'Buscar taller, NIT o correo',
    'buscadorEtiqueta' => 'Buscar taller',
])]
class TalleresCrear extends Component
{
    use AuthorizesRequests;

    private const PERMISO = 'admin.talleres.gestionar';

    public string $nombre = '';

    public string $departamento = DatosDeAlta::DEPARTAMENTOS[0];

    public string $zona = '';

    /** Opción del selector de plan: la clave del plan, con «:prueba» si arranca en prueba. */
    public string $plan = Plan::CLAVE_GRATIS;

    public string $administrador = '';

    public string $correo = '';

    /**
     * Lo que quedó creado, para la confirmación.
     *
     * @var array{uuid: string, nombre: string, administrador: string, correo: string, plan: string}|null
     */
    #[Locked]
    public ?array $creado = null;

    public function boot(): void
    {
        $this->authorize(self::PERMISO);
    }

    public function crear(AltaDeTaller $alta, PlanesDelTaller $planes): void
    {
        $this->authorize(self::PERMISO);

        // Un segundo toque sobre «Crear» no repite el alta.
        if ($this->creado !== null) {
            return;
        }

        $this->nombre = Str::squish($this->nombre);
        $this->zona = Str::squish($this->zona);
        $this->administrador = Str::squish($this->administrador);
        $this->correo = mb_strtolower(trim($this->correo));

        $this->validate(
            [
                'nombre' => ['required', 'string', 'min:3', 'max:120'],
                'departamento' => ['required', 'string', Rule::in(DatosDeAlta::DEPARTAMENTOS)],
                'zona' => ['nullable', 'string', 'max:80'],
                'plan' => ['required', 'string', Rule::in(array_keys($planes->opcionesDeAlta()))],
                'administrador' => ['required', 'string', 'min:3', 'max:120'],
                'correo' => ['bail', 'required', 'string', 'email', 'max:190'],
            ],
            [
                'nombre' => 'Poné el nombre del taller.',
                'departamento' => 'Ese departamento no está en la lista.',
                'zona' => 'La zona o el municipio es muy largo.',
                'plan' => 'Elegí un plan de la lista.',
                'administrador' => 'Poné el nombre completo.',
                'correo' => 'Ese correo no se ve bien. Revisalo antes de enviar el enlace.',
            ],
        );

        [$plan, $ciclo] = $planes->resolverOpcion($this->plan);

        $taller = $alta->crear(
            new DatosDeAlta(
                nombre: $this->nombre,
                departamento: $this->departamento === DatosDeAlta::DEPARTAMENTOS[0] ? null : $this->departamento,
                zona: $this->zona === '' ? null : $this->zona,
                plan: $plan,
                ciclo: $ciclo,
                dueno: $this->administrador,
                correo: $this->correo,
            ),
            Auth::user(),
        );

        $this->creado = [
            'uuid' => $taller->uuid,
            'nombre' => $taller->nombre,
            'administrador' => $this->administrador,
            'correo' => $this->correo,
            'plan' => $planes->opcionesDeAlta()[$this->plan],
        ];
    }

    /**
     * «Crear otro taller»: el formulario vuelve a empezar.
     */
    public function nuevo(): void
    {
        $this->authorize(self::PERMISO);

        $this->reset('nombre', 'departamento', 'zona', 'administrador', 'correo', 'creado');
        $this->plan = Plan::CLAVE_GRATIS;
        $this->resetValidation();
    }

    public function render(PlanesDelTaller $planes): View
    {
        return view('livewire.admin.talleres-crear', [
            'departamentos' => DatosDeAlta::DEPARTAMENTOS,
            'planes' => $planes->opcionesDeAlta(),
            'dias' => (int) config('crokis.acceso.invitacion.dias_vigencia'),
        ]);
    }
}
