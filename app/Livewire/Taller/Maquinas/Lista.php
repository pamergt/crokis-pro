<?php

namespace App\Livewire\Taller\Maquinas;

use App\Livewire\Taller\Maquinas as Pantalla;
use App\Models\Produccion\Maquina;
use App\Services\Produccion\CapacidadDeMaquinas;
use App\Services\Produccion\GestionDeMaquinas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Máquinas y capacidad → Máquinas: una tarjeta por máquina, con su ficha, su
 * rendimiento y el interruptor que la saca de la agenda (mantenimiento) o la
 * devuelve a ella.
 */
#[Lazy]
class Lista extends Component
{
    use DelTallerActual;

    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /** Uuid de la máquina que está por pasar a mantenimiento (ventana abierta). */
    #[Locked]
    public ?string $pausando = null;

    public string $nota = '';

    public function placeholder(): View
    {
        return view('livewire.taller.maquinas.cargando');
    }

    /**
     * Activa → pide la nota y abre la ventana de mantenimiento; en mantenimiento → vuelve a la agenda.
     */
    public function alternar(string $uuid, GestionDeMaquinas $gestion, CapacidadDeMaquinas $capacidad): void
    {
        $this->authorize('maquinas.gestionar');

        $maquina = $this->maquina($uuid);

        if ($maquina->activa) {
            $this->resetErrorBag();
            $this->nota = '';
            $this->pausando = $maquina->uuid;

            return;
        }

        $gestion->reactivar($maquina, $this->usuario());

        $this->actualizarSubtitulo($capacidad);
    }

    public function ponerEnMantenimiento(GestionDeMaquinas $gestion, CapacidadDeMaquinas $capacidad): void
    {
        $this->authorize('maquinas.gestionar');

        $this->validate(
            ['nota' => ['nullable', 'string', 'max:255']],
            ['nota.max' => 'La nota no puede tener más de :max caracteres.'],
        );

        $maquina = $this->maquina((string) $this->pausando);
        $nota = $this->nota !== '' ? $this->nota : null;

        $this->cancelar();

        $gestion->ponerEnMantenimiento($maquina, $nota, $this->usuario());

        $this->actualizarSubtitulo($capacidad);
    }

    public function cancelar(): void
    {
        $this->pausando = null;
        $this->nota = '';
        $this->resetErrorBag();
    }

    public function render(CapacidadDeMaquinas $capacidad, GestionDeMaquinas $gestion): View
    {
        $this->authorize('maquinas.ver');

        $maquinas = Maquina::query()->with('tecnica')->get()
            ->sortBy([['tecnica.orden', 'asc'], ['id', 'asc']])
            ->values();
        $resumen = $capacidad->resumen($this->taller());
        $pausada = $this->pausando !== null ? $maquinas->firstWhere('uuid', $this->pausando) : null;

        return view('livewire.taller.maquinas.lista', [
            'puedeGestionar' => Gate::allows('maquinas.gestionar'),
            'resumen' => [
                ['texto' => Pantalla::contar($resumen->maquinas, 'máquina', 'máquinas').' · '.Pantalla::contar($resumen->unidades, 'unidad', 'unidades'), 'tono' => 'neutro'],
                ['texto' => Pantalla::contar($resumen->activas, 'máquina activa', 'máquinas activas'), 'tono' => 'exito'],
                ['texto' => $resumen->enMantenimiento().' en mantenimiento', 'tono' => 'aviso'],
            ],
            'tarjetas' => $maquinas->map(fn (Maquina $maquina): array => [
                'maquina' => $maquina,
                'tecnica' => $maquina->tecnica->nombre.' · '.$maquina->tipo,
                'rendimiento' => self::rendimiento($maquina),
            ])->all(),
            'pausada' => $pausada,
            'trabajosPendientes' => $pausada !== null ? $gestion->programacionesFuturas($pausada) : 0,
        ]);
    }

    /**
     * «180 piezas por hora · 40 h disponibles por semana», o, en mantenimiento,
     * «22 piezas por hora · en mantenimiento desde el 2 sep, esperando lente».
     */
    private static function rendimiento(Maquina $maquina): string
    {
        $piezas = number_format((int) $maquina->piezas_por_hora).' piezas por hora';

        if (! $maquina->activa) {
            $desde = $maquina->mantenimiento_desde !== null
                ? " desde el {$maquina->mantenimiento_desde->day} ".self::MESES[$maquina->mantenimiento_desde->month - 1]
                : '';
            $motivo = $maquina->nota_mantenimiento !== null ? ", {$maquina->nota_mantenimiento}" : '';

            return "{$piezas} · en mantenimiento{$desde}{$motivo}";
        }

        $horas = (int) $maquina->horas_por_semana;

        return $maquina->cantidad > 1
            ? "{$piezas} cada una · {$horas} h por semana"
            : "{$piezas} · {$horas} h disponibles por semana";
    }

    private function actualizarSubtitulo(CapacidadDeMaquinas $capacidad): void
    {
        $this->dispatch('subtitulo', texto: Pantalla::subtitulo($capacidad->resumen($this->taller())));
    }
}
