<?php

namespace App\Livewire\Taller\Configuracion;

use App\Models\Plataforma\Taller;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Perfil y Preferencias se ven de solo lectura hasta tocar «Editar»;
 * «Guardar» aplica y «Cancelar» descarta. Ver pide `configuracion.ver`;
 * editar y guardar, `taller.editar`. El estado «guardando» lo dibuja
 * `wire:loading` y el de error, la bolsa de errores de validación.
 */
trait EdicionDelTaller
{
    /** Solo lo cambian las acciones del componente: el navegador no puede fijarlo. */
    #[Locked]
    public bool $editando = false;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('configuracion.ver');
    }

    public function editar(): void
    {
        $this->authorize('taller.editar');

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
     * Valida lo que se va a guardar; si algo falla, avisa a la vista para
     * que lleve a la persona hasta el primer campo marcado.
     *
     * @param  array<string, mixed>  $reglas
     * @param  array<string, string>  $mensajes
     * @return array<string, mixed>
     */
    protected function validarParaGuardar(array $reglas, array $mensajes): array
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

    protected function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }
}
