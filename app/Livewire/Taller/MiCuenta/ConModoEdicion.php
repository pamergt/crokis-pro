<?php

namespace App\Livewire\Taller\MiCuenta;

use Livewire\Attributes\Locked;

/**
 * Cada sección de «Mi cuenta» se ve de solo lectura hasta tocar «Editar»;
 * «Guardar cambios» aplica y «Cancelar» descarta. El estado «guardando» lo
 * dibuja `wire:loading` y el de error, la bolsa de errores de validación.
 */
trait ConModoEdicion
{
    /** Solo lo cambian las acciones del componente: el navegador no puede fijarlo. */
    #[Locked]
    public bool $editando = false;

    public function editar(): void
    {
        $this->editando = true;
    }

    public function cancelar(): void
    {
        $this->cerrarEdicion();
    }

    /**
     * Deja el formulario con lo que está guardado.
     */
    abstract protected function cargar(): void;

    /**
     * Vuelve al modo de solo lectura, sin errores ni cambios a medias.
     */
    protected function cerrarEdicion(): void
    {
        $this->resetValidation();
        $this->cargar();
        $this->editando = false;
    }
}
