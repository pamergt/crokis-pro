<?php

namespace App\Livewire\Taller\Pedidos\Concerns;

use Livewire\WithFileUploads;

/**
 * Subida de archivos con un aviso en español cuando falla. Livewire valida
 * cada archivo en su propio extremo (12 MB por defecto, o lo que fije
 * `livewire.temporary_file_upload.rules`) y su mensaje habla de «files.0»:
 * acá se cambia por uno que entienda quien sube el arte.
 */
trait SubeArchivos
{
    use WithFileUploads;

    public function _uploadErrored($name, $errorsInJson, $isMultiple): void
    {
        $this->dispatch('upload:errored', name: $name)->self();

        $this->addError($name, 'No pudimos subir ese archivo. Revisá que sea del tipo permitido y que no pese demasiado.');
    }
}
