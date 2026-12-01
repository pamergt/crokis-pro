<?php

namespace App\Livewire\Taller\Onboarding;

use App\Services\Taller\Onboarding\MaquinasDelAsistente;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Asistente de alta → «Máquinas» (opcional): las máquinas del taller, una por
 * tipo con su cantidad. Cada una se guarda al instante, por el módulo
 * Máquinas y capacidad: «Continuar» ya no tiene nada que guardar.
 */
class Maquinas extends Component
{
    use PasoDelAsistente;

    private const MENSAJES = [
        'tipo.required' => 'Elegí el tipo de máquina.',
        'tipo.in' => 'Elegí el tipo de máquina.',
        'otra.required' => 'Escribí el nombre de la máquina.',
        'otra.max' => 'El nombre no puede tener más de :max caracteres.',
        'otra.not_in' => 'Escribí el nombre de tu máquina, no «Otra».',
        'cantidad.integer' => 'Poné cuántas unidades tenés, de 1 a :max.',
        'cantidad.min' => 'Poné cuántas unidades tenés, de 1 a :max.',
        'cantidad.max' => 'Poné cuántas unidades tenés, de 1 a :max.',
        'marca.max' => 'Puede tener hasta :max caracteres.',
        'detalles.max' => 'Puede tener hasta :max caracteres.',
    ];

    public bool $formularioAbierto = false;

    /** Uuid de la máquina que se edita; nulo cuando se agrega una nueva. Solo lo fijan las acciones. */
    #[Locked]
    public ?string $editando = null;

    public string $tipo = '';

    public string $otra = '';

    public string $cantidad = '';

    public string $marca = '';

    public string $detalles = '';

    public function abrir(): void
    {
        $this->authorize('maquinas.gestionar');

        $this->cerrar();
        $this->formularioAbierto = true;
    }

    public function editar(MaquinasDelAsistente $maquinas, string $uuid): void
    {
        $this->authorize('maquinas.gestionar');

        $datos = $maquinas->formulario($uuid);

        $this->resetValidation();
        $this->editando = $uuid;
        $this->tipo = $datos['tipo'];
        $this->otra = $datos['otra'];
        $this->cantidad = (string) $datos['cantidad'];
        $this->marca = $datos['marca'];
        $this->detalles = $datos['detalles'];
        $this->formularioAbierto = true;
    }

    public function cancelar(): void
    {
        $this->cerrar();
    }

    public function guardar(MaquinasDelAsistente $maquinas): void
    {
        $this->authorize('maquinas.gestionar');

        foreach (['otra', 'cantidad', 'marca', 'detalles'] as $campo) {
            $this->{$campo} = trim($this->{$campo});
        }

        $this->validate($this->reglas(), self::MENSAJES);

        $datos = [
            'tipo' => $this->tipo,
            'otra' => $this->otra,
            'cantidad' => $this->cantidad === '' ? 1 : (int) $this->cantidad,
            'marca' => $this->marca,
            'detalles' => $this->detalles,
        ];

        if ($this->editando === null) {
            $maquinas->crear($this->taller(), $datos, $this->usuario());
        } else {
            $maquinas->actualizar($this->taller(), $this->editando, $datos, $this->usuario());
        }

        $this->cerrar();
    }

    public function eliminar(MaquinasDelAsistente $maquinas, string $uuid): void
    {
        $this->authorize('maquinas.gestionar');

        $this->resetValidation();

        $maquinas->eliminar($uuid, $this->usuario());

        if ($this->editando === $uuid) {
            $this->cerrar();
        }
    }

    public function continuar(): void
    {
        $this->authorize('taller.editar');

        $this->avanzar();
    }

    public function render(MaquinasDelAsistente $maquinas): View
    {
        return view('livewire.taller.onboarding.maquinas', [
            'lista' => $maquinas->lista(),
            'grupos' => MaquinasDelAsistente::grupos(),
            'pista' => MaquinasDelAsistente::pista($this->tipo),
        ]);
    }

    protected function paso(): string
    {
        return 'maquinas';
    }

    /**
     * Las máquinas ya están guardadas: lo que quede a medio escribir en el formulario se descarta.
     */
    protected function guardarAlSalir(): bool
    {
        return true;
    }

    private function cerrar(): void
    {
        $this->reset('formularioAbierto', 'editando', 'tipo', 'otra', 'cantidad', 'marca', 'detalles');
        $this->resetValidation();
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglas(): array
    {
        return [
            'tipo' => ['required', 'string', Rule::in([...MaquinasDelAsistente::tipos(), MaquinasDelAsistente::OTRA])],
            'otra' => ['exclude_unless:tipo,'.MaquinasDelAsistente::OTRA, 'required', 'string', 'max:80', 'not_in:'.MaquinasDelAsistente::OTRA],
            'cantidad' => ['nullable', 'integer', 'min:1', 'max:'.MaquinasDelAsistente::MAXIMO_DE_UNIDADES],
            'marca' => ['nullable', 'string', 'max:'.MaquinasDelAsistente::MAXIMO_DE_TEXTO],
            'detalles' => ['nullable', 'string', 'max:'.MaquinasDelAsistente::MAXIMO_DE_TEXTO],
        ];
    }
}
