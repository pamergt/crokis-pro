<?php

namespace App\Livewire\Taller\MiCuenta;

use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Mi cuenta → Perfil personal: nombre, teléfono, correo y foto de la persona
 * autenticada, y su rol en el taller (de solo lectura).
 */
class Perfil extends Component
{
    use ConModoEdicion, WithFileUploads {
        _uploadErrored as private subidaFallida;
    }

    private const DISCO = 'public';

    private const KILOBYTES_MAXIMOS = 5120;

    private const LADO_MINIMO = 200;

    private const MENSAJE_FOTO = 'Subí una foto JPG o PNG de al menos 200×200 px y hasta 5 MB.';

    public string $nombre = '';

    public string $telefono = '';

    public string $correo = '';

    /** Foto recién elegida: queda en el disco temporal hasta guardar. */
    public ?TemporaryUploadedFile $foto = null;

    /** La persona tocó «Quitar»: al guardar se borra la foto que tenía. */
    public bool $sinFoto = false;

    public function mount(): void
    {
        $this->cargar();
    }

    public function updatedFoto(): void
    {
        if (! $this->editando) {
            $this->reset('foto');

            return;
        }

        try {
            $this->validateOnly('foto');
        } catch (ValidationException $error) {
            $this->reset('foto');

            throw $error;
        }

        $this->sinFoto = false;
    }

    public function quitarFoto(): void
    {
        if (! $this->editando) {
            return;
        }

        $this->reset('foto');
        $this->resetValidation('foto');
        $this->sinFoto = true;
    }

    public function guardar(Bitacora $bitacora): void
    {
        if (! $this->editando) {
            return;
        }

        $usuario = $this->usuario();

        $this->nombre = Str::squish($this->nombre);
        $this->telefono = self::telefonoOrdenado($this->telefono);
        $this->correo = Str::lower(trim($this->correo));

        $this->validate();

        $correoAnterior = $usuario->correo;
        $fotoAnterior = $usuario->foto_ruta;

        $usuario->fill([
            'nombre' => $this->nombre,
            'telefono' => $this->telefono !== '' ? $this->telefono : null,
            'correo' => $this->correo,
            'foto_ruta' => $this->fotoAGuardar($usuario),
        ]);

        DB::transaction(function () use ($usuario, $bitacora, $correoAnterior): void {
            $usuario->save();

            if ($usuario->wasChanged('correo')) {
                $bitacora->registrar(
                    Bitacora::CATEGORIA_ACCESO,
                    'acceso.correo_cambiado',
                    "{$usuario->nombre} cambió su correo de acceso",
                    "De {$correoAnterior} a {$usuario->correo}",
                    sujeto: $usuario,
                    datos: ['antes' => $correoAnterior, 'despues' => $usuario->correo],
                    actor: $usuario,
                );
            }
        });

        if ($fotoAnterior !== null && $fotoAnterior !== $usuario->foto_ruta) {
            Storage::disk(self::DISCO)->delete($fotoAnterior);
        }

        $this->cerrarEdicion();

        // El nombre también vive en la topbar, que queda fuera del componente.
        if ($usuario->wasChanged('nombre')) {
            $this->redirectRoute('taller.cuenta');
        }
    }

    /**
     * Livewire llama acá cuando la subida temporal falla (archivo demasiado
     * pesado para el servidor, corte de red). Se conserva su manejo y solo
     * se cambia el mensaje por el de la pantalla.
     */
    public function _uploadErrored($name, $errorsInJson, $isMultiple): void
    {
        try {
            $this->subidaFallida($name, $errorsInJson, $isMultiple);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['foto' => self::MENSAJE_FOTO]);
        }
    }

    public function render(ContextoTaller $contexto): View
    {
        return view('livewire.taller.mi-cuenta.perfil', [
            'iniciales' => $this->usuario()->iniciales(),
            'fotoUrl' => $this->fotoVisible(),
            'taller' => $contexto->taller()?->nombre,
            'rol' => $contexto->membresia()?->rol->nombre,
        ]);
    }

    protected function cargar(): void
    {
        $usuario = $this->usuario();

        $this->nombre = $usuario->nombre;
        $this->telefono = (string) $usuario->telefono;
        $this->correo = $usuario->correo;

        $this->reset('foto', 'sinFoto');
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:2', 'max:120'],
            'telefono' => ['nullable', 'string', 'regex:/^\d{4} \d{4}$/'],
            'correo' => ['required', 'string', 'email:rfc', 'max:190', Rule::unique(Usuario::class, 'correo')->ignore($this->usuario())],
            'foto' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png',
                'max:'.self::KILOBYTES_MAXIMOS,
                Rule::dimensions()->minWidth(self::LADO_MINIMO)->minHeight(self::LADO_MINIMO),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'nombre' => 'Poné tu nombre completo.',
            'telefono' => 'Poné un teléfono de 8 dígitos.',
            'correo.unique' => 'Ese correo ya lo usa otra cuenta.',
            'correo' => 'Poné un correo válido, como vos@tutaller.com.',
            'foto' => self::MENSAJE_FOTO,
        ];
    }

    /**
     * Siempre la persona autenticada: ningún dato de esta pantalla sale de
     * un identificador que mande el navegador.
     */
    private function usuario(): Usuario
    {
        return Auth::user();
    }

    /**
     * Ruta que queda en `foto_ruta`: la foto nueva ya guardada en el disco
     * público, ninguna si la quitó, o la que ya tenía.
     */
    private function fotoAGuardar(Usuario $usuario): ?string
    {
        if ($this->foto === null) {
            return $this->sinFoto ? null : $usuario->foto_ruta;
        }

        $ruta = $this->foto->store("usuarios/{$usuario->uuid}", self::DISCO);

        if ($ruta === false) {
            throw ValidationException::withMessages(['foto' => 'No pudimos guardar tu foto. Probá de nuevo.']);
        }

        return $ruta;
    }

    private function fotoVisible(): ?string
    {
        if ($this->foto !== null) {
            return $this->foto->temporaryUrl();
        }

        $ruta = $this->sinFoto ? null : $this->usuario()->foto_ruta;

        // El disco público se sirve desde /storage de la propia aplicación.
        return $ruta !== null ? asset("storage/{$ruta}") : null;
    }

    /**
     * «55482210», «5548-2210» o «+502 5548 2210» → «5548 2210». Lo que no es
     * un teléfono de 8 dígitos vuelve tal cual, para que la validación lo marque.
     */
    private static function telefonoOrdenado(string $telefono): string
    {
        $telefono = trim($telefono);

        if (preg_match('/^(?:\+?502)?[\s-]*(\d{4})[\s-]*(\d{4})$/', $telefono, $partes) === 1) {
            return "{$partes[1]} {$partes[2]}";
        }

        return $telefono;
    }
}
