<?php

namespace App\Livewire\Admin\Configuracion;

use App\Models\Plataforma\Taller;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * General, Correos, Transportistas y Feature flags se ven de solo lectura hasta
 * tocar «Editar»: «Guardar» aplica y «Cancelar» descarta. Ver exige
 * `admin.configuracion.ver`; editar y guardar, `admin.configuracion.gestionar`.
 * El estado «guardando» lo dibuja `wire:loading` y el de error, la bolsa de
 * errores de validación.
 */
trait EdicionDeConfiguracion
{
    /** Solo lo cambian las acciones del componente: el navegador no puede fijarlo. */
    #[Locked]
    public bool $editando = false;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('admin.configuracion.ver');
    }

    public function editar(): void
    {
        $this->authorize('admin.configuracion.gestionar');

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
     * Para el comienzo de «guardar»: exige el permiso y que se esté editando.
     */
    protected function exigirEdicion(): bool
    {
        $this->authorize('admin.configuracion.gestionar');

        return $this->editando;
    }

    /**
     * Valida lo que se va a guardar; si algo falla, avisa a la vista para que
     * lleve a la persona hasta el primer campo marcado.
     *
     * @param  array<string, mixed>  $reglas
     * @param  array<string, string>  $mensajes
     * @return array<string, mixed>
     */
    protected function validarParaGuardar(array $reglas, array $mensajes = []): array
    {
        try {
            return $this->validate($reglas, $mensajes);
        } catch (ValidationException $error) {
            $this->dispatch('configuracion-con-errores');

            throw $error;
        }
    }

    /**
     * Vuelve al modo de solo lectura, sin errores ni cambios a medias.
     */
    protected function cerrarEdicion(): void
    {
        $this->resetValidation();
        $this->cargar();
        $this->editando = false;
    }

    /**
     * A cuántos talleres alcanza lo que se está editando (se avisa en el pie, mientras se edita).
     */
    protected function cantidadDeTalleres(): int
    {
        return Taller::query()->count();
    }
}
