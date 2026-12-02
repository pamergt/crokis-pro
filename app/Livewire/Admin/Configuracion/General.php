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
 * Configuración → General: nombre, contacto y logo de la plataforma (lo que ven
 * los talleres en Ayuda y al pie de los correos) y los datos de «Facturación y
 * cobros»: quién cobra, cómo se le paga y qué dice al pie el comprobante de
 * cobro. Se ve de solo lectura hasta tocar «Editar»; solo un super-admin puede
 * cambiarlo.
 */
#[Lazy]
class General extends Component
{
    use EdicionDeConfiguracion, WithFileUploads;

    private const LARGO_BUSQUEDA = 80;

    /** Las claves de `visibles()` que pertenecen al grupo «Facturación y cobros». */
    private const CAMPOS_DE_FACTURACION = ['razonSocial', 'nit', 'direccionFiscal', 'instruccionesDePago', 'leyendaDelComprobante'];

    /** «CF» no vale: es el NIT de un cliente final, no el de quien cobra. Un número con su dígito final (un número o K), con o sin guion. */
    private const REGLA_NIT = 'regex:/^\d{1,9}-?[0-9K]$/';

    /** Sin caracteres de control (salvo el salto de línea, donde el campo lo admite). */
    private const REGLA_UNA_LINEA = 'regex:/^[^\p{Cc}]*$/u';

    /** Lo más largo que puede ser el texto de las instrucciones de pago. */
    private const MAXIMO_DE_INSTRUCCIONES = 600;

    private const REGLA_VARIAS_LINEAS = 'regex:/^(?:[^\p{Cc}]|\n)*$/u';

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
        'razonSocial.max' => 'La razón social no puede tener más de :max caracteres.',
        'razonSocial.regex' => 'La razón social tiene caracteres que no podemos guardar. Revisala.',
        'nit.regex' => 'El NIT se escribe con números y un dígito final, por ejemplo 2841902-6.',
        'direccionFiscal.max' => 'La dirección fiscal no puede tener más de :max caracteres.',
        'direccionFiscal.regex' => 'La dirección fiscal tiene caracteres que no podemos guardar. Revisala.',
        'instruccionesDePago.max' => 'Las instrucciones de pago no pueden tener más de :max caracteres.',
        'instruccionesDePago.regex' => 'Las instrucciones tienen caracteres que no podemos guardar. Revisalas.',
        'leyendaDelComprobante.required' => 'La leyenda no puede quedar vacía: es lo que aclara que el comprobante no es una factura electrónica.',
        'leyendaDelComprobante.max' => 'La leyenda no puede tener más de :max caracteres.',
        'leyendaDelComprobante.regex' => 'La leyenda tiene caracteres que no podemos guardar. Revisala.',
        'logo.image' => 'El logo tiene que ser una imagen PNG, JPG o WebP.',
        'logo.mimes' => 'El logo tiene que ser una imagen PNG, JPG o WebP.',
        'logo.max' => 'El logo no puede pesar más de 2 MB.',
    ];

    public string $nombre = '';

    public string $telefono = '';

    public string $correoGeneral = '';

    public string $correoSoporte = '';

    public string $razonSocial = '';

    public string $nit = '';

    public string $direccionFiscal = '';

    public string $instruccionesDePago = '';

    public string $leyendaDelComprobante = '';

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
        $this->razonSocial = trim($this->razonSocial);
        $this->nit = mb_strtoupper(str_replace(' ', '', trim($this->nit)));
        $this->direccionFiscal = trim($this->direccionFiscal);
        $this->instruccionesDePago = $this->ordenarSaltos($this->instruccionesDePago);
        $this->leyendaDelComprobante = trim($this->leyendaDelComprobante);

        $datos = $this->validarParaGuardar([
            'nombre' => ['required', 'string', 'max:60'],
            'telefono' => ['required', 'string', 'regex:/^\+?[0-9][0-9 ()\-]{5,18}[0-9]$/'],
            'correoGeneral' => ['required', 'string', 'email', 'max:190'],
            'correoSoporte' => ['required', 'string', 'email', 'max:190'],
            'razonSocial' => ['nullable', 'string', 'max:120', self::REGLA_UNA_LINEA],
            'nit' => ['nullable', 'string', self::REGLA_NIT],
            'direccionFiscal' => ['nullable', 'string', 'max:200', self::REGLA_UNA_LINEA],
            'instruccionesDePago' => ['nullable', 'string', 'max:'.self::MAXIMO_DE_INSTRUCCIONES, self::REGLA_VARIAS_LINEAS],
            'leyendaDelComprobante' => ['required', 'string', 'max:200', self::REGLA_UNA_LINEA],
            'logo' => self::REGLAS_LOGO,
        ], self::MENSAJES);

        $ajustes->guardarGeneral([
            Ajustes::NOMBRE_PLATAFORMA => $datos['nombre'],
            Ajustes::TELEFONO_SOPORTE => $datos['telefono'],
            Ajustes::CORREO_GENERAL => $datos['correoGeneral'],
            Ajustes::CORREO_SOPORTE => $datos['correoSoporte'],
            Ajustes::RAZON_SOCIAL => $datos['razonSocial'],
            Ajustes::NIT => $datos['nit'],
            Ajustes::DIRECCION_FISCAL => $datos['direccionFiscal'],
            Ajustes::INSTRUCCIONES_DE_PAGO => $datos['instruccionesDePago'],
            Ajustes::LEYENDA_DEL_COMPROBANTE => $datos['leyendaDelComprobante'],
        ], $this->logo, Auth::user());

        $this->descartarLogo();
        $this->cerrarEdicion();
    }

    public function render(Ajustes $ajustes): View
    {
        $visibles = $this->visibles();

        return view('livewire.admin.configuracion.general', [
            'visibles' => $visibles,
            'logoUrl' => $this->logoUrl($ajustes),
            'hayDatos' => in_array(true, array_diff_key($visibles, array_flip(self::CAMPOS_DE_FACTURACION)), true),
            'hayFacturacion' => in_array(true, array_intersect_key($visibles, array_flip(self::CAMPOS_DE_FACTURACION)), true),
            'maximoDeInstrucciones' => self::MAXIMO_DE_INSTRUCCIONES,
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
        $this->razonSocial = (string) $ajustes->get(Ajustes::RAZON_SOCIAL, '');
        $this->nit = (string) $ajustes->get(Ajustes::NIT, '');
        $this->direccionFiscal = (string) $ajustes->get(Ajustes::DIRECCION_FISCAL, '');
        $this->instruccionesDePago = (string) $ajustes->get(Ajustes::INSTRUCCIONES_DE_PAGO, '');
        $this->leyendaDelComprobante = (string) $ajustes->get(Ajustes::LEYENDA_DEL_COMPROBANTE, Ajustes::LEYENDA_POR_DEFECTO);

        $this->descartarLogo();
    }

    /**
     * Qué ajustes muestra la búsqueda de la topbar: los que nombran lo buscado o lo tienen escrito.
     *
     * @return array{logo: bool, nombre: bool, telefono: bool, correoGeneral: bool, correoSoporte: bool, razonSocial: bool, nit: bool, direccionFiscal: bool, instruccionesDePago: bool, leyendaDelComprobante: bool}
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
            'razonSocial' => $coincide('Facturación y cobros', 'Razón social', $this->razonSocial),
            'nit' => $coincide('Facturación y cobros', 'NIT', $this->nit),
            'direccionFiscal' => $coincide('Facturación y cobros', 'Dirección fiscal', $this->direccionFiscal),
            'instruccionesDePago' => $coincide('Facturación y cobros', 'Instrucciones de pago', $this->instruccionesDePago),
            'leyendaDelComprobante' => $coincide('Facturación y cobros', 'Leyenda del comprobante', $this->leyendaDelComprobante),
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

    /**
     * Un texto de varias líneas listo para guardar: saltos de línea uniformes, sin espacios al final
     * de cada línea, a lo más una línea en blanco seguida y sin blancos al principio ni al final.
     */
    private function ordenarSaltos(string $texto): string
    {
        $texto = preg_replace(['/\r\n?/', '/[ \t]+$/m', '/\n{3,}/'], ["\n", '', "\n\n"], $texto) ?? $texto;

        return trim($texto);
    }

    private function descartarLogo(): void
    {
        if ($this->logo instanceof TemporaryUploadedFile) {
            $this->logo->delete();
        }

        $this->logo = null;
    }
}
