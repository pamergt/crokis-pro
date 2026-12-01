<?php

namespace App\Livewire\Admin\Planes\Concerns;

use Closure;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Las pantallas de Planes delegan sus reglas en los servicios, que responden
 * con `ValidationException` y los nombres de columna de la base. Esto los
 * lleva a la pantalla: un error bajo su campo si la pantalla tiene ese campo,
 * o un aviso general si no.
 */
trait ConAvisoDelServicio
{
    /** Motivo por el que no se pudo hacer la última acción. */
    #[Locked]
    public ?string $aviso = null;

    /**
     * Ejecuta la acción; si una regla la frena, deja el motivo en pantalla.
     *
     * @param  array<string, string>  $campos  nombre de columna → propiedad del formulario
     * @return bool verdadero si se hizo
     */
    private function conAviso(Closure $accion, array $campos = []): bool
    {
        $this->aviso = null;
        $this->resetErrorBag();

        try {
            $accion();
        } catch (ValidationException $excepcion) {
            foreach ($excepcion->errors() as $campo => $mensajes) {
                if (isset($campos[$campo])) {
                    $this->addError($campos[$campo], $mensajes[0]);
                } else {
                    $this->aviso = $mensajes[0];
                }
            }

            return false;
        }

        return true;
    }
}
