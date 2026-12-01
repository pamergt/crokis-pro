<?php

namespace App\Livewire\Admin\Configuracion;

use App\Models\Comunicacion\EnvioCorreo;
use App\Models\Comunicacion\PlantillaCorreo;
use App\Services\Comunicacion\PlantillasDeCorreo;
use App\Services\Plataforma\Configuracion\Ajustes;
use App\Services\Plataforma\Configuracion\GestorDeAjustes;
use App\Services\Plataforma\Configuracion\GestorDeCorreos;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Configuración → Correos del sistema: el remitente y el asunto y texto de cada
 * correo automático, que se puede apagar (menos los críticos) y probar.
 * Se ve de solo lectura hasta tocar «Editar»; el borrador vive acá y recién
 * «Guardar» lo escribe.
 */
#[Lazy]
class Correos extends Component
{
    use EdicionDeConfiguracion;

    private const LARGO_BUSQUEDA = 80;

    private const MENSAJES = [
        'remitenteNombre.required' => 'Poné el nombre del remitente.',
        'remitenteNombre.max' => 'El nombre no puede tener más de :max caracteres.',
        'remitenteCorreo.required' => 'Poné el correo del remitente.',
        'remitenteCorreo.email' => 'Ese correo no se ve bien. Revisalo.',
        'remitenteCorreo.max' => 'El correo no puede tener más de :max caracteres.',
        'plantillas.*.asunto.required' => 'El asunto no puede quedar vacío.',
        'plantillas.*.asunto.max' => 'El asunto no puede tener más de :max caracteres.',
        'plantillas.*.cuerpo.required' => 'El texto del correo no puede quedar vacío.',
        'plantillas.*.cuerpo.max' => 'El texto no puede tener más de :max caracteres.',
    ];

    public string $remitenteNombre = '';

    public string $remitenteCorreo = '';

    /** @var array<string, array{asunto: string, cuerpo: string, activo: bool}> clave de la plantilla → borrador */
    public array $plantillas = [];

    public string $busqueda = '';

    /** Clave de la plantilla a la que se le mandó la última prueba, y a qué correo. */
    #[Locked]
    public ?string $pruebaDe = null;

    #[Locked]
    public ?string $pruebaA = null;

    /** Motivo por el que no se pudo mandar la última prueba. */
    #[Locked]
    public ?string $avisoDePrueba = null;

    public function mount(): void
    {
        $this->cargar();
    }

    public function placeholder(): View
    {
        return view('livewire.admin.configuracion.cargando');
    }

    /**
     * Apaga o vuelve a encender un correo en el borrador. Los críticos no se apagan.
     */
    public function alternar(string $clave): void
    {
        $this->authorize('admin.configuracion.gestionar');

        $plantilla = $this->plantilla($clave);

        if (! $this->editando || $plantilla->critico) {
            return;
        }

        $this->plantillas[$clave]['activo'] = ! $this->plantillas[$clave]['activo'];
    }

    /**
     * Manda el correo, con datos de ejemplo, a la cuenta de quien lo pide.
     */
    public function enviarPrueba(string $clave, GestorDeCorreos $correos): void
    {
        $this->authorize('admin.configuracion.gestionar');

        $plantilla = $this->plantilla($clave);

        if (! $this->editando) {
            return;
        }

        $this->reset('pruebaDe', 'pruebaA', 'avisoDePrueba');
        $this->resetValidation();

        $borrador = $this->validarParaGuardar($this->reglasDeLaPlantilla($plantilla), self::MENSAJES)['plantillas'][$clave] ?? $this->plantillas[$clave];

        try {
            $correos->enviarPrueba($plantilla, $borrador['asunto'], $borrador['cuerpo'], Auth::user());
        } catch (ValidationException $error) {
            $this->avisoDePrueba = (string) collect($error->errors())->flatten()->first();

            return;
        }

        $this->pruebaDe = $clave;
        $this->pruebaA = Auth::user()->correo;
    }

    public function guardar(GestorDeAjustes $ajustes, GestorDeCorreos $correos): void
    {
        if (! $this->exigirEdicion()) {
            return;
        }

        $this->remitenteNombre = trim($this->remitenteNombre);
        $this->remitenteCorreo = mb_strtolower(trim($this->remitenteCorreo));

        $datos = $this->validarParaGuardar([
            'remitenteNombre' => ['required', 'string', 'max:80'],
            'remitenteCorreo' => ['required', 'string', 'email', 'max:190'],
            ...$this->reglasDePlantillas(),
        ], self::MENSAJES);

        DB::transaction(function () use ($ajustes, $correos, $datos): void {
            $ajustes->guardarRemitente([
                Ajustes::REMITENTE_NOMBRE => $datos['remitenteNombre'],
                Ajustes::REMITENTE_CORREO => $datos['remitenteCorreo'],
            ], Auth::user());

            $correos->guardar($this->borradorDeLasPlantillas($datos['plantillas']), Auth::user());
        });

        $this->reset('pruebaDe', 'pruebaA', 'avisoDePrueba');
        $this->cerrarEdicion();
    }

    public function render(): View
    {
        $texto = mb_substr(trim($this->busqueda), 0, self::LARGO_BUSQUEDA);
        $todas = $this->todasLasPlantillas();
        $mostradas = $texto === '' ? $todas : $todas->whereIn('id', PlantillaCorreo::query()->buscar($texto)->pluck('id'));

        return view('livewire.admin.configuracion.correos', [
            'plantillasMostradas' => $mostradas->values(),
            'envios' => $this->enviosDelMes(),
            'activos' => $todas->filter(fn (PlantillaCorreo $plantilla): bool => $this->plantillas[$plantilla->clave]['activo'] ?? $plantilla->activo)->count(),
            'total' => $todas->count(),
            'puedeGestionar' => Auth::user()->can('admin.configuracion.gestionar'),
            'talleres' => $this->cantidadDeTalleres(),
            'primera' => $todas->first()?->clave,
            'correoSoporte' => app(Ajustes::class)->get(Ajustes::CORREO_SOPORTE, config('crokis.soporte.correo')),
        ]);
    }

    protected function cargar(): void
    {
        $ajustes = app(Ajustes::class);

        $this->remitenteNombre = (string) $ajustes->get(Ajustes::REMITENTE_NOMBRE, config('mail.from.name'));
        $this->remitenteCorreo = (string) $ajustes->get(Ajustes::REMITENTE_CORREO, config('mail.from.address'));
        $this->plantillas = $this->todasLasPlantillas()->mapWithKeys(static fn (PlantillaCorreo $plantilla): array => [
            $plantilla->clave => ['asunto' => $plantilla->asunto, 'cuerpo' => $plantilla->cuerpo, 'activo' => $plantilla->activo],
        ])->all();
    }

    /**
     * @return Collection<int, PlantillaCorreo>
     */
    private function todasLasPlantillas(): Collection
    {
        return PlantillaCorreo::query()->orderBy('id')->get();
    }

    private function plantilla(string $clave): PlantillaCorreo
    {
        return PlantillaCorreo::query()->where('clave', $clave)->first() ?? abort(404);
    }

    /**
     * Envíos reales de lo que va del mes, por plantilla.
     *
     * @return array<int, int> id de plantilla → cantidad
     */
    private function enviosDelMes(): array
    {
        return EnvioCorreo::query()->delMes()->toBase()
            ->selectRaw('plantilla_id, count(*) as total')
            ->whereNotNull('plantilla_id')
            ->groupBy('plantilla_id')
            ->pluck('total', 'plantilla_id')
            ->all();
    }

    /**
     * Reglas de asunto y texto de todas las plantillas.
     *
     * @return array<string, list<mixed>>
     */
    private function reglasDePlantillas(): array
    {
        $reglas = [];

        foreach ($this->todasLasPlantillas() as $plantilla) {
            $reglas += $this->reglasDeLaPlantilla($plantilla);
        }

        return $reglas;
    }

    /**
     * Asunto y texto: obligatorios y solo con las variables que la plantilla declara.
     *
     * @return array<string, list<mixed>>
     */
    private function reglasDeLaPlantilla(PlantillaCorreo $plantilla): array
    {
        $solo = $this->soloSusVariables($plantilla);

        return [
            "plantillas.{$plantilla->clave}.asunto" => ['required', 'string', 'max:200', $solo],
            "plantillas.{$plantilla->clave}.cuerpo" => ['required', 'string', 'max:2000', $solo],
        ];
    }

    private function soloSusVariables(PlantillaCorreo $plantilla): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($plantilla): void {
            $fuera = app(PlantillasDeCorreo::class)->variablesNoDeclaradas((string) $valor, $plantilla->variables);

            if ($fuera !== []) {
                $fallar('Usá solo las variables de la lista: '.implode(', ', $plantilla->variables).'. No existe '.implode(', ', $fuera).'.');
            }
        };
    }

    /**
     * Lo validado de cada plantilla, con su estado de activa.
     *
     * @param  array<string, array{asunto: string, cuerpo: string}>  $validadas
     * @return array<string, array{asunto: string, cuerpo: string, activo: bool}>
     */
    private function borradorDeLasPlantillas(array $validadas): array
    {
        $borrador = [];

        foreach ($validadas as $clave => $texto) {
            $borrador[$clave] = [...$texto, 'activo' => (bool) $this->plantillas[$clave]['activo']];
        }

        return $borrador;
    }
}
