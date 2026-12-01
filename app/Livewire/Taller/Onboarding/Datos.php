<?php

namespace App\Livewire\Taller\Onboarding;

use App\Services\Taller\Onboarding\DatosDelTallerDeAlta;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Asistente de alta → «Datos del taller»: nombre, dirección, cobertura de
 * entrega, teléfono, logo y horario en texto libre.
 */
class Datos extends Component
{
    use PasoDelAsistente, WithFileUploads;

    /** Ocho dígitos, con espacios o guiones y, si acaso, el prefijo de Guatemala. */
    private const TELEFONO = '/^\s*(?:\+?502[\s-]?)?(?:\d[\s-]?){8}\s*$/';

    private const REGLAS_DE_LOGO = ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:5120'];

    private const MENSAJES = [
        'nombre.required' => 'Poné el nombre de tu taller.',
        'nombre.max' => 'El nombre del taller no puede tener más de :max caracteres.',
        'direccion.required' => 'Necesitamos la dirección para ubicar tu taller.',
        'direccion.max' => 'La dirección no puede tener más de :max caracteres.',
        'cobertura.in' => 'Elegí una opción de la lista.',
        'telefono.required' => 'El teléfono debe tener 8 dígitos.',
        'telefono.regex' => 'El teléfono debe tener 8 dígitos.',
        'horario.max' => 'El horario no puede tener más de :max caracteres.',
        'logo.image' => 'El logo tiene que ser una imagen PNG o JPG de hasta 5 MB.',
        'logo.mimes' => 'El logo tiene que ser una imagen PNG o JPG de hasta 5 MB.',
        'logo.max' => 'El logo no puede pesar más de 5 MB.',
    ];

    public string $nombre = '';

    public string $direccion = '';

    public string $cobertura = '';

    public string $telefono = '';

    public string $horario = '';

    /** @var TemporaryUploadedFile|null logo recién subido, todavía sin guardar */
    public $logo = null;

    public function mount(): void
    {
        $taller = $this->taller();

        $this->nombre = $taller->nombre;
        $this->direccion = (string) $taller->direccion;
        $this->cobertura = (string) $taller->radio_entrega;
        $this->telefono = (string) $taller->telefono;
        $this->horario = (string) $taller->horario_texto;
    }

    /**
     * El logo se revisa apenas termina de subir: uno que no sirve se descarta en el acto.
     */
    public function updatedLogo(): void
    {
        $this->authorize('taller.editar');

        try {
            $this->validateOnly('logo', ['logo' => self::REGLAS_DE_LOGO], self::MENSAJES);
        } catch (ValidationException $error) {
            $this->descartarLogo();

            throw $error;
        }
    }

    public function continuar(DatosDelTallerDeAlta $datos): void
    {
        $this->authorize('taller.editar');

        $this->recortar();
        $validos = $this->validate($this->reglas(), self::MENSAJES);

        $datos->guardar($this->taller(), [
            'nombre' => $validos['nombre'],
            'direccion' => $validos['direccion'],
            'radio_entrega' => $validos['cobertura'] === '' ? null : $validos['cobertura'],
            'telefono' => $validos['telefono'],
            'horario_texto' => $validos['horario'],
        ], $this->logo, $this->usuario());

        $this->descartarLogo();
        $this->avanzar();
    }

    public function render(): View
    {
        $taller = $this->taller();

        return view('livewire.taller.onboarding.datos', [
            'coberturas' => DatosDelTallerDeAlta::coberturasPara($taller),
            'logoUrl' => $this->logoUrl($taller->logo_ruta),
            'logoEtiqueta' => match (true) {
                $this->logo instanceof TemporaryUploadedFile => $this->logo->getClientOriginalName(),
                $taller->logo_ruta !== null => 'Cambiar logo',
                default => 'Subir logo',
            },
        ]);
    }

    protected function paso(): string
    {
        return 'datos';
    }

    /**
     * Guarda lo que esté bien escrito y deja el resto como estaba.
     */
    protected function guardarAlSalir(): bool
    {
        $this->recortar();

        $invalidos = array_flip(Validator::make($this->all(), $this->reglas(), self::MENSAJES)->errors()->keys());
        $datos = [];

        foreach ([
            'nombre' => ['nombre', $this->nombre],
            'direccion' => ['direccion', $this->direccion],
            'cobertura' => ['radio_entrega', $this->cobertura === '' ? null : $this->cobertura],
            'telefono' => ['telefono', $this->telefono],
            'horario' => ['horario_texto', $this->horario],
        ] as $campo => [$columna, $valor]) {
            if (! isset($invalidos[$campo])) {
                $datos[$columna] = $valor;
            }
        }

        app(DatosDelTallerDeAlta::class)->guardar(
            $this->taller(),
            $datos,
            isset($invalidos['logo']) ? null : $this->logo,
            $this->usuario(),
        );

        $this->descartarLogo();

        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglas(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'],
            'direccion' => ['required', 'string', 'max:255'],
            'cobertura' => ['nullable', 'string', Rule::in(array_keys(DatosDelTallerDeAlta::coberturasPara($this->taller())))],
            'telefono' => ['required', 'string', 'regex:'.self::TELEFONO],
            'horario' => ['nullable', 'string', 'max:190'],
            'logo' => self::REGLAS_DE_LOGO,
        ];
    }

    /**
     * Un espacio de más al pegar un dato no es un error de la persona.
     */
    private function recortar(): void
    {
        foreach (['nombre', 'direccion', 'telefono', 'horario'] as $campo) {
            $this->{$campo} = trim($this->{$campo});
        }
    }

    /**
     * Lo que se dibuja en el recuadro del logo: el recién subido, el guardado o nada.
     */
    private function logoUrl(?string $guardado): ?string
    {
        if ($this->logo instanceof TemporaryUploadedFile && $this->logo->isPreviewable()) {
            return $this->logo->temporaryUrl();
        }

        return $guardado !== null ? asset('storage/'.$guardado) : null;
    }

    private function descartarLogo(): void
    {
        if ($this->logo instanceof TemporaryUploadedFile) {
            $this->logo->delete();
        }

        $this->logo = null;
    }
}
