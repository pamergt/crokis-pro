<?php

namespace App\Livewire\Taller\Onboarding;

use App\Services\Taller\Onboarding\VerificacionDelAsistente;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Asistente de alta → «Verificación» (opcional): el documento (patente de
 * comercio o RTU) con el que el equipo de Crokis verifica el taller. Se
 * guarda apenas termina de subir, en el disco privado.
 */
class Verificacion extends Component
{
    use PasoDelAsistente, WithFileUploads;

    private const MENSAJES = [
        'documento.max' => 'Ese archivo pesa más de 10 MB. Probá con un PDF más liviano.',
        'documento.mimes' => 'Subí un PDF o una imagen (PNG o JPG).',
        'documento.file' => 'Subí un PDF o una imagen (PNG o JPG).',
        'documento.uploaded' => 'Ese archivo pesa más de 10 MB. Probá con un PDF más liviano.',
    ];

    /** @var TemporaryUploadedFile|null archivo recién subido, antes de pasarlo al disco privado */
    public $documento = null;

    /**
     * El archivo se revisa y se guarda apenas termina de subir.
     */
    public function updatedDocumento(VerificacionDelAsistente $verificacion): void
    {
        $this->authorize('taller.editar');

        try {
            $this->validateOnly('documento', [
                'documento' => ['required', 'file', 'mimes:'.implode(',', VerificacionDelAsistente::EXTENSIONES), 'max:'.VerificacionDelAsistente::MAXIMO_EN_KB],
            ], self::MENSAJES);

            $verificacion->guardar($this->taller(), $this->documento, $this->usuario());
        } catch (ValidationException $error) {
            $this->descartar();

            throw $error;
        }

        $this->descartar();
    }

    public function quitar(VerificacionDelAsistente $verificacion): void
    {
        $this->authorize('taller.editar');

        $this->resetValidation();

        $verificacion->quitar($this->taller(), $this->usuario());
    }

    public function continuar(): void
    {
        $this->authorize('taller.editar');

        $this->avanzar();
    }

    public function render(VerificacionDelAsistente $verificacion): View
    {
        return view('livewire.taller.onboarding.verificacion', [
            'documento' => $verificacion->documento($this->taller()),
        ]);
    }

    protected function paso(): string
    {
        return 'verificacion';
    }

    /**
     * El documento ya quedó guardado al subirlo: no hay nada más que guardar.
     */
    protected function guardarAlSalir(): bool
    {
        return true;
    }

    private function descartar(): void
    {
        if ($this->documento instanceof TemporaryUploadedFile) {
            $this->documento->delete();
        }

        $this->documento = null;
    }
}
