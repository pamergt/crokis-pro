<?php

namespace App\Livewire\Admin\Configuracion;

use App\Services\Plataforma\Configuracion\Ajustes;
use App\Services\Plataforma\Configuracion\GestorDeAjustes;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Lazy;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Configuración → General: nombre, contacto y logo de la plataforma. Es lo que
 * ven los talleres en Ayuda y al pie de los correos. Se ve de solo lectura
 * hasta tocar «Editar»; solo un super-admin puede cambiarlo.
 */
#[Lazy]
class General extends Component
{
    use EdicionDeConfiguracion, WithFileUploads;

    private const LARGO_BUSQUEDA = 80;

    private const REGLAS_LOGO = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'];

    private const MENSAJES = [
        'nombre.required' => 'Poné el nombre de la plataforma.',
        'nombre.max' => 'El nombre no puede tener más de :max caracteres.',
        'telefono.required' => 'Poné el teléfono de soporte.',
        'telefono.regex' => 'Ese teléfono no se ve bien. Revisalo.',
        'correoGeneral.required' => 'Poné el correo general.',
        'correoGeneral.email' => 'Ese correo no se ve bien. Revisalo.',
        'correoGeneral.max' => 'El correo no puede tener más de :max caracteres.',
        'correoSoporte.required' => 'Poné el correo de soporte.',
        'correoSoporte.email' => 'Ese correo no se ve bien. Revisalo.',
        'correoSoporte.max' => 'El correo no puede tener más de :max caracteres.',
        'logo.image' => 'El logo tiene que ser una imagen PNG, JPG o WebP.',
        'logo.mimes' => 'El logo tiene que ser una imagen PNG, JPG o WebP.',
        'logo.max' => 'El logo no puede pesar más de 2 MB.',
    ];

    public string $nombre = '';

    public string $telefono = '';

    public string $correoGeneral = '';

    public string $correoSoporte = '';

    public string $busqueda = '';

    /** @var TemporaryUploadedFile|null logo recién subido, todavía sin guardar */
    public $logo = null;

    public function mount(): void
    {
        $this->cargar();
    }

    public function placeholder(): View
    {
        return view('livewire.admin.configuracion.cargando');
    }

    /**
     * El logo se revisa apenas termina de subir: uno que no sirve se descarta en el acto.
     */
    public function updatedLogo(): void
    {
        $this->authorize('admin.configuracion.gestionar');

        if (! $this->editando) {
            $this->descartarLogo();

            return;
        }

        try {
            $this->validateOnly('logo', ['logo' => self::REGLAS_LOGO], self::MENSAJES);
        } catch (ValidationException $error) {
            $this->descartarLogo();

            throw $error;
        }
    }

    public function guardar(GestorDeAjustes $ajustes): void
    {
        if (! $this->exigirEdicion()) {
            return;
        }

        $this->nombre = trim($this->nombre);
        $this->telefono = trim($this->telefono);
        $this->correoGeneral = mb_strtolower(trim($this->correoGeneral));
        $this->correoSoporte = mb_strtolower(trim($this->correoSoporte));

        $datos = $this->validarParaGuardar([
            'nombre' => ['required', 'string', 'max:60'],
            'telefono' => ['required', 'string', 'regex:/^\+?[0-9][0-9 ()\-]{5,18}[0-9]$/'],
            'correoGeneral' => ['required', 'string', 'email', 'max:190'],
            'correoSoporte' => ['required', 'string', 'email', 'max:190'],
            'logo' => self::REGLAS_LOGO,
        ], self::MENSAJES);

        $ajustes->guardarGeneral([
            Ajustes::NOMBRE_PLATAFORMA => $datos['nombre'],
            Ajustes::TELEFONO_SOPORTE => $datos['telefono'],
            Ajustes::CORREO_GENERAL => $datos['correoGeneral'],
            Ajustes::CORREO_SOPORTE => $datos['correoSoporte'],
        ], $this->logo, Auth::user());

        $this->descartarLogo();
        $this->cerrarEdicion();
    }

    public function render(Ajustes $ajustes): View
    {
        return view('livewire.admin.configuracion.general', [
            'visibles' => $this->visibles(),
            'logoUrl' => $this->logoUrl($ajustes),
            'puedeGestionar' => Auth::user()->can('admin.configuracion.gestionar'),
            'talleres' => $this->cantidadDeTalleres(),
        ]);
    }

    protected function cargar(): void
    {
        $ajustes = app(Ajustes::class);

        $this->nombre = (string) $ajustes->get(Ajustes::NOMBRE_PLATAFORMA, 'Crokis');
        $this->telefono = (string) $ajustes->get(Ajustes::TELEFONO_SOPORTE, '');
        $this->correoGeneral = (string) $ajustes->get(Ajustes::CORREO_GENERAL, '');
        $this->correoSoporte = (string) $ajustes->get(Ajustes::CORREO_SOPORTE, config('crokis.soporte.correo'));

        $this->descartarLogo();
    }

    /**
     * Qué ajustes muestra la búsqueda de la topbar: los que nombran lo buscado o lo tienen escrito.
     *
     * @return array{logo: bool, nombre: bool, telefono: bool, correoGeneral: bool, correoSoporte: bool}
     */
    private function visibles(): array
    {
        $texto = mb_strtolower(mb_substr(trim($this->busqueda), 0, self::LARGO_BUSQUEDA));
        $coincide = static fn (string ...$textos): bool => $texto === '' || str_contains(mb_strtolower(implode(' ', $textos)), $texto);

        return [
            'logo' => $coincide('Logo de la plataforma', 'Cambiar logo'),
            'nombre' => $coincide('Nombre de la plataforma', $this->nombre),
            'telefono' => $coincide('Teléfono de soporte', $this->telefono),
            'correoGeneral' => $coincide('Correo general', $this->correoGeneral),
            'correoSoporte' => $coincide('Correo de soporte', $this->correoSoporte),
        ];
    }

    /**
     * Lo que dibuja el recuadro del logo: el recién subido, el guardado o nada (las iniciales).
     */
    private function logoUrl(Ajustes $ajustes): ?string
    {
        if ($this->logo instanceof TemporaryUploadedFile && $this->logo->isPreviewable()) {
            return $this->logo->temporaryUrl();
        }

        $ruta = $ajustes->get(Ajustes::LOGO_RUTA);

        return is_string($ruta) ? asset('storage/'.$ruta) : null;
    }

    private function descartarLogo(): void
    {
        if ($this->logo instanceof TemporaryUploadedFile) {
            $this->logo->delete();
        }

        $this->logo = null;
    }
}
