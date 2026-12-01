<?php

namespace App\Livewire\Taller\Maquinas;

use App\Models\Catalogo\Tecnica;
use App\Models\Produccion\Maquina;
use App\Services\Produccion\CapacidadDeMaquinas;
use App\Services\Produccion\GestionDeMaquinas;
use App\Services\Produccion\TiposDeMaquina;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Máquinas y capacidad → agregar o editar una máquina: su tipo, cuántas
 * unidades hay, las especificaciones, el rendimiento aproximado y su estado.
 * También es donde se elimina.
 */
class Editor extends Component
{
    use DelTallerActual;

    private const MENSAJES = [
        'tecnica.in' => 'Elegí un área de la lista.',
        'tipo.in' => 'Elegí una máquina de la lista.',
        'otra.required' => 'Escribí el nombre de la máquina.',
        'otra.max' => 'El nombre no puede tener más de :max caracteres.',
        'otra.not_in' => 'Escribí el nombre de tu máquina, no «Otra».',
        'cantidad.min' => 'Tenés que tener al menos una unidad.',
        'cantidad.max' => 'No puede haber más de :max unidades de una misma máquina.',
        'cantidad.integer' => 'Poné cuántas unidades tenés.',
        'piezas.required' => 'Poné cuántas piezas por hora saca.',
        'piezas.integer' => 'Poné solo números, sin puntos ni comas.',
        'piezas.min' => 'Tiene que ser de al menos :min pieza por hora.',
        'piezas.max' => 'No puede pasar de :max piezas por hora.',
        'horas.required' => 'Poné cuántas horas por semana está disponible.',
        'horas.integer' => 'Poné solo números, sin puntos ni comas.',
        'horas.min' => 'Tiene que ser de al menos :min hora por semana.',
        'horas.max' => 'Una semana tiene :max horas como máximo.',
        'valores.*.max' => 'Cada dato puede tener hasta :max caracteres.',
        'estado.in' => 'Elegí el estado de la máquina.',
        'nota.max' => 'La nota no puede tener más de :max caracteres.',
    ];

    /** Uuid de la máquina que se edita; nulo cuando se agrega una nueva. */
    #[Locked]
    public ?string $uuid = null;

    /** Técnica con la que se abrió la máquina: se puede conservar aunque ya no esté activa en el catálogo. */
    #[Locked]
    public ?string $tecnicaOriginal = null;

    /** Clave de la técnica (el «Área» del formulario). */
    public string $tecnica = '';

    public string $tipo = '';

    /** Nombre libre cuando el tipo es «Otra». */
    public string $otra = '';

    public int $cantidad = 1;

    /** Etiquetas de las especificaciones: las fija el tipo de máquina, no el navegador. */
    #[Locked]
    public array $etiquetas = [];

    /** @var list<string> Valor de cada especificación, en el orden de las etiquetas. */
    public array $valores = [];

    public string $piezas = '';

    public string $horas = '';

    /** `activa` o `mantenimiento`. */
    public string $estado = 'activa';

    public string $nota = '';

    public bool $eliminando = false;

    /** @var Collection<int, Tecnica>|null Las áreas de esta petición (no viaja al navegador). */
    private ?Collection $tecnicas = null;

    public function mount(?Maquina $maquina = null): void
    {
        $this->authorize('maquinas.gestionar');

        if ($maquina === null) {
            $this->tecnica = TiposDeMaquina::tecnicasDisponibles()->first()?->clave ?? abort(404);
            $this->tipo = TiposDeMaquina::tiposDe($this->tecnica)[0];
            $this->etiquetas = TiposDeMaquina::etiquetasDeEspecificacion($this->tecnica, $this->tipo);
            $this->valores = array_fill(0, count($this->etiquetas), '');

            return;
        }

        $maquina->load('tecnica');

        $this->uuid = $maquina->uuid;
        $this->tecnicaOriginal = $maquina->tecnica->clave;
        $this->tecnica = $maquina->tecnica->clave;
        $this->tipo = TiposDeMaquina::esLibre($this->tecnica, $maquina->tipo) ? TiposDeMaquina::OTRA : $maquina->tipo;
        $this->otra = $this->tipo === TiposDeMaquina::OTRA ? $maquina->tipo : '';
        $this->cantidad = $maquina->cantidad;
        $this->piezas = (string) $maquina->piezas_por_hora;
        $this->horas = (string) $maquina->horas_por_semana;
        $this->estado = $maquina->activa ? 'activa' : 'mantenimiento';
        $this->nota = (string) $maquina->nota_mantenimiento;
        $this->etiquetas = array_column($maquina->especificaciones, 0);
        $this->valores = array_column($maquina->especificaciones, 1);
    }

    /**
     * Al cambiar el área, la lista de máquinas es otra: arranca por la primera.
     */
    public function updatedTecnica(): void
    {
        if (! in_array($this->tecnica, $this->clavesPermitidas(), true)) {
            $this->tecnica = $this->clavesPermitidas()[0];
        }

        $this->tipo = TiposDeMaquina::tiposDe($this->tecnica)[0];
        $this->otra = '';
        $this->resetValidation();
        $this->ajustarEspecificaciones();

        $this->dispatch('subtitulo', texto: $this->nombreDeLaTecnica());
    }

    public function updatedTipo(): void
    {
        if (! in_array($this->tipo, TiposDeMaquina::tiposDe($this->tecnica), true)) {
            $this->tipo = TiposDeMaquina::tiposDe($this->tecnica)[0];
        }

        $this->resetValidation(['tipo', 'otra']);
        $this->ajustarEspecificaciones();
    }

    public function cambiarCantidad(int $paso): void
    {
        $this->cantidad = max(1, min(99, $this->cantidad + ($paso <=> 0)));
    }

    public function guardar(GestionDeMaquinas $gestion): void
    {
        $this->authorize('maquinas.gestionar');

        $this->otra = trim($this->otra);
        $this->piezas = trim($this->piezas);
        $this->horas = trim($this->horas);
        $this->valores = array_map(static fn (mixed $valor): string => trim((string) $valor), $this->valores);

        $this->validate($this->reglas(), self::MENSAJES);

        $datos = [
            'tecnica' => $this->tecnica,
            'tipo' => $this->tipo === TiposDeMaquina::OTRA ? $this->otra : $this->tipo,
            'cantidad' => $this->cantidad,
            'piezas_por_hora' => (int) $this->piezas,
            'horas_por_semana' => (int) $this->horas,
            'especificaciones' => array_map(
                fn (string $etiqueta, string $valor): array => [$etiqueta, $valor],
                $this->etiquetas,
                $this->valores,
            ),
            'activa' => $this->estado === 'activa',
            'nota_mantenimiento' => $this->estado === 'mantenimiento' && $this->nota !== '' ? $this->nota : null,
        ];

        if ($this->uuid === null) {
            $gestion->crear($this->taller(), $datos, $this->usuario());
        } else {
            $gestion->actualizar($this->maquina($this->uuid), $datos, $this->usuario());
        }

        $this->redirectRoute('taller.maquinas', navigate: true);
    }

    public function pedirEliminar(): void
    {
        $this->authorize('maquinas.gestionar');

        abort_if($this->uuid === null, 404);

        $this->resetErrorBag();
        $this->eliminando = true;
    }

    public function cancelarEliminar(): void
    {
        $this->eliminando = false;
    }

    public function eliminar(GestionDeMaquinas $gestion): void
    {
        $this->authorize('maquinas.gestionar');

        abort_if($this->uuid === null, 404);

        $this->eliminando = false;

        $gestion->eliminar($this->maquina($this->uuid), $this->usuario());

        $this->redirectRoute('taller.maquinas', navigate: true);
    }

    public function render(CapacidadDeMaquinas $capacidad, GestionDeMaquinas $gestion): View
    {
        $this->authorize('maquinas.gestionar');

        $maquina = $this->uuid !== null ? $this->maquina($this->uuid) : null;
        $especificaciones = array_map(
            fn (string $etiqueta, string $valor): array => [$etiqueta, $valor],
            $this->etiquetas,
            $this->valores,
        );
        $suma = CapacidadDeMaquinas::deMaquina(self::entero($this->piezas), self::entero($this->horas), $this->cantidad);

        return view('livewire.taller.maquinas.editor', [
            'nueva' => $maquina === null,
            'titulo' => $maquina?->nombre ?? 'Agregar máquina',
            'subtitulo' => $maquina === null
                ? 'Con el tipo, la cantidad y un rendimiento aproximado ya podés programar producción en esta máquina.'
                : 'Si cambiás specs o rendimiento, la capacidad de la técnica se recalcula y afecta lo que podés aceptar por semana.',
            'tecnicas' => $this->tecnicasDisponibles(),
            'tipos' => TiposDeMaquina::tiposDe($this->tecnica),
            'esOtra' => $this->tipo === TiposDeMaquina::OTRA,
            'suma' => $suma,
            'habilita' => $capacidad->queHabilita($this->nombreDeLaTecnica(), $this->cantidad, $especificaciones, $suma),
            'trabajosPendientes' => $this->eliminando && $maquina !== null ? $gestion->programacionesFuturas($maquina) : 0,
            'nombre' => $maquina?->nombre,
        ])->layout('components.layouts.taller', [
            'seccion' => 'maquinas',
            'titulo' => $maquina === null ? 'Nueva máquina' : 'Editar máquina',
            'subtitulo' => $this->nombreDeLaTecnica(),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglas(): array
    {
        return [
            'tecnica' => ['required', 'string', Rule::in($this->clavesPermitidas())],
            'tipo' => ['required', 'string', Rule::in(TiposDeMaquina::tiposDe($this->tecnica))],
            'otra' => ['exclude_unless:tipo,'.TiposDeMaquina::OTRA, 'required', 'string', 'max:80', 'not_in:'.TiposDeMaquina::OTRA],
            'cantidad' => ['required', 'integer', 'min:1', 'max:99'],
            'valores' => ['array', 'size:'.count($this->etiquetas)],
            'valores.*' => ['nullable', 'string', 'max:60'],
            'piezas' => ['required', 'integer', 'min:1', 'max:100000'],
            'horas' => ['required', 'integer', 'min:1', 'max:168'],
            'estado' => ['required', Rule::in(['activa', 'mantenimiento'])],
            'nota' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Al cambiar de máquina cambian las especificaciones que se anotan; lo que
     * ya se escribió se conserva en las que siguen teniendo el mismo nombre.
     */
    private function ajustarEspecificaciones(): void
    {
        $nuevas = TiposDeMaquina::etiquetasDeEspecificacion($this->tecnica, $this->tipo);

        if ($nuevas === $this->etiquetas) {
            return;
        }

        $anteriores = array_combine($this->etiquetas, array_pad($this->valores, count($this->etiquetas), ''));

        $this->etiquetas = $nuevas;
        $this->valores = array_map(static fn (string $etiqueta): string => (string) ($anteriores[$etiqueta] ?? ''), $nuevas);
    }

    /**
     * Las áreas que se pueden elegir: las activas y, al editar, la de la máquina.
     *
     * @return Collection<int, Tecnica>
     */
    private function tecnicasDisponibles(): Collection
    {
        return $this->tecnicas ??= TiposDeMaquina::tecnicasDisponibles(soloActivas: false)
            ->filter(fn (Tecnica $tecnica): bool => $tecnica->activa || $tecnica->clave === $this->tecnicaOriginal)
            ->values();
    }

    /**
     * @return list<string>
     */
    private function clavesPermitidas(): array
    {
        return $this->tecnicasDisponibles()->pluck('clave')->all();
    }

    private function nombreDeLaTecnica(): string
    {
        return (string) ($this->tecnicasDisponibles()->firstWhere('clave', $this->tecnica)?->nombre ?? '');
    }

    private static function entero(string $texto): int
    {
        return ctype_digit($texto) ? (int) $texto : 0;
    }
}
