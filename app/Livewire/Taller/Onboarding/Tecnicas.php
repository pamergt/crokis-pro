<?php

namespace App\Livewire\Taller\Onboarding;

use App\Services\Taller\Onboarding\TecnicasDelAsistente;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Asistente de alta → «Técnicas»: lo que ofrece el taller, a un toque cada una.
 * La capacidad de cada técnica se pide en el paso siguiente.
 */
class Tecnicas extends Component
{
    use PasoDelAsistente;

    /** @var list<string> claves de las técnicas marcadas */
    public array $elegidas = [];

    public function mount(TecnicasDelAsistente $tecnicas): void
    {
        $this->elegidas = $tecnicas->elegidas($this->taller());
    }

    public function alternar(TecnicasDelAsistente $tecnicas, string $clave): void
    {
        $this->authorize('taller.editar');

        if (! array_key_exists($clave, $tecnicas->disponibles())) {
            return;
        }

        $this->resetErrorBag('elegidas');

        $this->elegidas = in_array($clave, $this->elegidas, true)
            ? array_values(array_diff($this->elegidas, [$clave]))
            : [...$this->elegidas, $clave];
    }

    public function continuar(TecnicasDelAsistente $tecnicas): void
    {
        $this->authorize('taller.editar');

        try {
            $tecnicas->guardar($this->taller(), $this->elegidas);
        } catch (ValidationException $error) {
            $this->setErrorBag($error->validator->errors());

            return;
        }

        $this->avanzar();
    }

    public function render(TecnicasDelAsistente $tecnicas): View
    {
        return view('livewire.taller.onboarding.tecnicas', [
            'tecnicas' => $tecnicas->disponibles(),
        ]);
    }

    protected function paso(): string
    {
        return 'tecnicas';
    }

    protected function guardarAlSalir(): bool
    {
        app(TecnicasDelAsistente::class)->guardarBorrador($this->taller(), $this->elegidas);

        return true;
    }
}
