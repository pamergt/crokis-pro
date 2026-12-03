<?php

namespace App\Livewire\Taller\Configuracion;

use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Services\Taller\ConfiguracionDelTaller;
use App\Support\Marca\PaletaDeMarca;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Configuración → Perfil del taller: identidad, logo y color de la marca,
 * ubicación y cobertura, contacto y horarios de atención.
 */
class Perfil extends Component
{
    use EdicionDelTaller, WithFileUploads;

    /** Ocho dígitos, con espacios o guiones y, si acaso, el prefijo de Guatemala. */
    private const TELEFONO = '/^\s*(?:\+?502[\s-]?)?(?:\d[\s-]?){8}\s*$/';

    /** `#RRGGBB`, con el numeral y seis dígitos hexadecimales: nada de nombres de color ni abreviaturas. */
    private const COLOR_DE_MARCA = '/^#[0-9A-Fa-f]{6}$/D';

    private const REGLAS_LOGO = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'];

    private const MENSAJES = [
        'nombre.required' => 'El nombre del taller no puede quedar vacío.',
        'nombre.max' => 'El nombre del taller no puede tener más de :max caracteres.',
        'descripcion.max' => 'La descripción no puede tener más de :max caracteres.',
        'radioEntrega.in' => 'Elegí un radio de entrega de la lista.',
        'zonas.*.in' => 'Elegí las zonas de la lista.',
        'telefono.regex' => 'Poné un teléfono de 8 dígitos.',
        'whatsapp.regex' => 'Poné un WhatsApp de 8 dígitos.',
        'correo.email' => 'Ese correo no se ve bien. Revisalo.',
        'horarios.*.desde.required' => 'Poné la hora en que abrís y la hora en que cerrás.',
        'horarios.*.hasta.required' => 'Poné la hora en que abrís y la hora en que cerrás.',
        'horarios.*.desde.date_format' => 'Esa hora no se ve bien. Revisala.',
        'horarios.*.hasta.date_format' => 'Esa hora no se ve bien. Revisala.',
        'horarios.*.hasta.after' => 'La hora de cierre tiene que ser después de la de apertura.',
        'colorMarca.regex' => 'Poné el color como #RRGGBB, por ejemplo #E3007E.',
        'logo.image' => 'El logo tiene que ser una imagen PNG, JPG o WebP.',
        'logo.mimes' => 'El logo tiene que ser una imagen PNG, JPG o WebP.',
        'logo.max' => 'El logo no puede pesar más de 5 MB.',
    ];

    public string $nombre = '';

    public string $descripcion = '';

    /** `#RRGGBB`; vacío = el color de Crokis. */
    public string $colorMarca = '';

    public string $direccion = '';

    public ?string $radioEntrega = null;

    /** @var list<string> */
    public array $zonas = [];

    public string $telefono = '';

    public string $whatsapp = '';

    public string $correo = '';

    /** @var array<int, array{abierto: bool, desde: string, hasta: string}> día de la semana (1 = lunes) → horario */
    public array $horarios = [];

    /** @var TemporaryUploadedFile|null logo recién subido, todavía sin guardar */
    public $logo = null;

    public function mount(): void
    {
        $this->cargar();
    }

    /**
     * El logo se revisa apenas termina de subir: uno que no sirve se descarta en el acto.
     */
    public function updatedLogo(): void
    {
        $this->authorize('taller.editar');

        try {
            $this->validateOnly('logo', ['logo' => self::REGLAS_LOGO], self::MENSAJES);
        } catch (ValidationException $error) {
            $this->descartarLogo();

            throw $error;
        }
    }

    public function guardar(ConfiguracionDelTaller $configuracion): void
    {
        $this->authorize('taller.editar');

        if (! $this->editando) {
            return;
        }

        // Un espacio de más al pegar un correo o un teléfono no es un error de la persona.
        foreach (['nombre', 'colorMarca', 'direccion', 'telefono', 'whatsapp', 'correo'] as $campo) {
            $this->{$campo} = trim($this->{$campo});
        }

        $taller = $this->taller();
        $datos = $this->validarParaGuardar($this->reglas($configuracion), self::MENSAJES);
        $nombreAnterior = $taller->nombre;
        $colorAnterior = $taller->color_marca;

        $configuracion->guardarPerfil($taller, [
            'nombre' => $datos['nombre'],
            'descripcion' => self::textoONulo($datos['descripcion']),
            'color_marca' => self::textoONulo($datos['colorMarca']),
            'direccion' => self::textoONulo($datos['direccion']),
            'radio_entrega' => $datos['radioEntrega'],
            'zonas_entrega' => array_values($datos['zonas']),
            'telefono' => $datos['telefono'],
            'whatsapp' => $datos['whatsapp'],
            'correo' => $datos['correo'],
        ], $datos['horarios'], $this->logo, Auth::user());

        $this->descartarLogo();

        // El nombre también está en la barra superior y el color de marca pinta todo el workspace:
        // los dos viven fuera de este componente, así que se recarga la página para verlos.
        if ($taller->nombre !== $nombreAnterior || $taller->color_marca !== $colorAnterior) {
            $this->redirectRoute('taller.configuracion');

            return;
        }

        $this->cerrarEdicion();
    }

    /**
     * Vuelve al color de Crokis: queda vacío y se aplica al guardar, como el resto de los campos.
     */
    public function usarColorDeCrokis(): void
    {
        $this->authorize('taller.editar');

        if (! $this->editando) {
            return;
        }

        $this->colorMarca = '';
        $this->resetValidation('colorMarca');
    }

    public function cancelar(): void
    {
        $this->descartarLogo();
        $this->cerrarEdicion();
    }

    public function render(ConfiguracionDelTaller $configuracion): View
    {
        $taller = $this->taller();

        return view('livewire.taller.configuracion.perfil', [
            'iniciales' => $taller->iniciales(),
            'logoUrl' => $this->logoUrl($taller),
            'colorDeCrokis' => PaletaDeMarca::COLOR_DE_CROKIS,
            'colorGuardado' => $taller->color_marca,
            'coordenadas' => $taller->latitud !== null && $taller->longitud !== null
                ? number_format((float) $taller->latitud, 4).', '.number_format((float) $taller->longitud, 4)
                : null,
            'radios' => Taller::RADIOS_ENTREGA,
            'notasDeRadio' => self::notasDeRadio(),
            'zonasDisponibles' => $configuracion->zonasDisponibles($taller),
            'dias' => TallerHorario::DIAS,
        ]);
    }

    protected function cargar(): void
    {
        $taller = $this->taller();

        $this->nombre = $taller->nombre;
        $this->descripcion = (string) $taller->descripcion;
        $this->colorMarca = (string) $taller->color_marca;
        $this->direccion = (string) $taller->direccion;
        $this->radioEntrega = $taller->radio_entrega;
        $this->zonas = $taller->zonas_entrega;
        $this->telefono = (string) $taller->telefono;
        $this->whatsapp = (string) $taller->whatsapp;
        $this->correo = (string) $taller->correo;
        $this->horarios = app(ConfiguracionDelTaller::class)->horariosDe($taller);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglas(ConfiguracionDelTaller $configuracion): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:180'],
            'colorMarca' => ['nullable', 'string', 'regex:'.self::COLOR_DE_MARCA],
            'direccion' => ['nullable', 'string', 'max:255'],
            'radioEntrega' => ['nullable', 'string', Rule::in(array_keys(Taller::RADIOS_ENTREGA))],
            'zonas' => ['array', 'max:40'],
            'zonas.*' => ['string', 'distinct', Rule::in($configuracion->zonasDisponibles($this->taller()))],
            'telefono' => ['nullable', 'string', 'regex:'.self::TELEFONO],
            'whatsapp' => ['nullable', 'string', 'regex:'.self::TELEFONO],
            'correo' => ['nullable', 'string', 'email', 'max:190'],
            'horarios' => ['required', 'array:'.implode(',', array_keys(TallerHorario::DIAS)), 'size:'.count(TallerHorario::DIAS)],
            'horarios.*.abierto' => ['required', 'boolean'],
            'horarios.*.desde' => ['exclude_unless:horarios.*.abierto,true', 'required', 'date_format:H:i'],
            'horarios.*.hasta' => ['exclude_unless:horarios.*.abierto,true', 'required', 'date_format:H:i', 'after:horarios.*.desde'],
            'logo' => self::REGLAS_LOGO,
        ];
    }

    /**
     * Lo que se dibuja en el recuadro del logo: el recién subido, el guardado o nada (iniciales).
     */
    private function logoUrl(Taller $taller): ?string
    {
        if ($this->logo instanceof TemporaryUploadedFile && $this->logo->isPreviewable()) {
            return $this->logo->temporaryUrl();
        }

        return $taller->logo_ruta !== null ? asset('storage/'.$taller->logo_ruta) : null;
    }

    private function descartarLogo(): void
    {
        if ($this->logo instanceof TemporaryUploadedFile) {
            $this->logo->delete();
        }

        $this->logo = null;
    }

    /**
     * Texto de ayuda que acompaña a cada radio de entrega.
     *
     * @return array<string, string>
     */
    private static function notasDeRadio(): array
    {
        $notas = ['' => 'Todavía no elegiste hasta dónde entregás.'];

        foreach (Taller::RADIOS_ENTREGA as $clave => $etiqueta) {
            $notas[(string) $clave] = match ((string) $clave) {
                'pais' => 'Entregás en cualquier parte del país; el flete se cotiza aparte en cada pedido.',
                'ciudad' => 'Entregás en toda la ciudad. Fuera de ella, el pedido queda marcado para cotizar flete.',
                default => "Dentro de {$etiqueta} desde el taller. Más lejos, el pedido queda marcado para cotizar flete.",
            };
        }

        return $notas;
    }

    private static function textoONulo(?string $texto): ?string
    {
        $texto = trim((string) $texto);

        return $texto === '' ? null : $texto;
    }
}
