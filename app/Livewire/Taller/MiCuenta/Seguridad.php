<?php

namespace App\Livewire\Taller\MiCuenta;

use App\Models\Seguridad\Usuario;
use App\Rules\PasswordSegura;
use App\Services\Usuarios\GestorCuenta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Mi cuenta → Seguridad: cambiar la contraseña propia. Las reglas (pedir la
 * actual, cerrar las demás sesiones, bitácora) son de GestorCuenta.
 */
class Seguridad extends Component
{
    use ConModoEdicion;

    public string $actual = '';

    public string $nueva = '';

    public string $confirmacion = '';

    /**
     * Quien llega a esta sección viene a cambiar la contraseña: el
     * formulario abre listo para escribir, como en el diseño.
     */
    public function mount(): void
    {
        $this->editando = true;
    }

    public function guardar(GestorCuenta $cuenta, Request $request): void
    {
        if (! $this->editando) {
            return;
        }

        /** @var Usuario $usuario */
        $usuario = Auth::user();
        $intentos = "cuenta:password:{$usuario->getKey()}";

        // Una sesión abierta no alcanza para adivinar la contraseña actual a fuerza de intentos.
        if (RateLimiter::tooManyAttempts($intentos, (int) config('crokis.acceso.intentos_maximos'))) {
            $minutos = (int) ceil(RateLimiter::availableIn($intentos) / 60);

            throw ValidationException::withMessages([
                'actual' => "Demasiados intentos. Probá de nuevo en {$minutos} min.",
            ]);
        }

        $this->validate();

        try {
            $cuenta->cambiarPassword($usuario, $this->actual, $this->nueva, $request);
        } catch (ValidationException $error) {
            if (array_key_exists('actual', $error->errors())) {
                RateLimiter::hit($intentos, (int) config('crokis.acceso.minutos_bloqueo') * 60);
            }

            throw $error;
        }

        RateLimiter::clear($intentos);

        $this->cerrarEdicion();
    }

    public function render(): View
    {
        return view('livewire.taller.mi-cuenta.seguridad');
    }

    protected function cargar(): void
    {
        $this->reset('actual', 'nueva', 'confirmacion');
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'actual' => ['required', 'string'],
            'nueva' => ['required', new PasswordSegura],
            'confirmacion' => ['required', 'same:nueva'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'actual' => 'Escribí tu contraseña actual.',
            'nueva.required' => 'Escribí la nueva contraseña.',
            'confirmacion.required' => 'Repetí la nueva contraseña.',
            'confirmacion.same' => 'No coincide con la nueva contraseña.',
        ];
    }
}
