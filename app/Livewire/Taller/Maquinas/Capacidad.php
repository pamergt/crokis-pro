<?php

namespace App\Livewire\Taller\Maquinas;

use App\Services\Produccion\Capacidad\CapacidadDeTecnica;
use App\Services\Produccion\CapacidadDeMaquinas;
use App\Services\Produccion\GestionDeMaquinas;
use App\Services\Produccion\TiposDeMaquina;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * Máquinas y capacidad → Capacidad por técnica: lo declarado contra lo que de
 * verdad sale del taller, con el ajuste de lo declarado de a 50 piezas.
 */
#[Lazy]
class Capacidad extends Component
{
    use DelTallerActual;

    public function placeholder(): View
    {
        return view('livewire.taller.maquinas.cargando');
    }

    /**
     * @param  int  $direccion  1 para subir lo declarado, -1 para bajarlo.
     */
    public function ajustar(string $tecnica, int $direccion, GestionDeMaquinas $gestion): void
    {
        $this->authorize('maquinas.gestionar');

        abort_unless(in_array($tecnica, TiposDeMaquina::tecnicas(), true) && in_array($direccion, [-1, 1], true), 404);

        $gestion->ajustarCapacidad($this->taller(), $tecnica, $direccion, $this->usuario());
    }

    public function render(CapacidadDeMaquinas $capacidad): View
    {
        $this->authorize('maquinas.ver');

        $panel = $capacidad->panel($this->taller());

        return view('livewire.taller.maquinas.capacidad', [
            'puedeGestionar' => Gate::allows('maquinas.gestionar'),
            'panel' => $panel,
            'tarjetas' => array_map(fn (CapacidadDeTecnica $tecnica): array => [
                'capacidad' => $tecnica,
                'nota' => self::nota($tecnica),
            ], $panel->tecnicas),
        ]);
    }

    /**
     * El aviso al pie de cada técnica: su tono (alerta, bien o neutro) y qué
     * decirle al taller según lo declarado, lo medido y las máquinas paradas.
     *
     * @return array{tono: 'alerta'|'bien'|'neutro', texto: string}
     */
    private static function nota(CapacidadDeTecnica $tecnica): array
    {
        $delta = $tecnica->delta();
        $diferencia = abs((int) $delta);
        $tono = match (true) {
            $tecnica->estaEnAlerta() => 'alerta',
            $tecnica->sugiereSubir() => 'bien',
            default => 'neutro',
        };

        if ($tecnica->paradas > 0) {
            $paradas = $tecnica->paradas === 1
                ? '1 de tus máquinas de esta técnica está en mantenimiento'
                : "{$tecnica->paradas} de tus máquinas de esta técnica están en mantenimiento";

            return ['tono' => $tono, 'texto' => match (true) {
                $delta === null => "{$paradas}. Todavía no hay una medición real, así que Crokis programa con lo que declaraste.",
                $delta < 0 => "{$paradas}, así que la capacidad real cayó {$diferencia}%. Crokis la va a usar mientras siga parada.",
                default => "{$paradas}. Crokis va a programar con la capacidad real mientras siga parada.",
            }];
        }

        return ['tono' => $tono, 'texto' => match (true) {
            $delta === null => 'Todavía no hay una medición de las últimas 4 semanas. Mientras tanto, Crokis programa con lo que declaraste.',
            $tecnica->estaEnAlerta() => 'Declaraste '.number_format($tecnica->declarada).' pero salieron '.number_format((int) $tecnica->real)." ({$diferencia}% menos). Crokis programa con el número real para no prometer entregas que no dan.",
            $tecnica->sugiereSubir() => "Salieron {$diferencia}% más de lo que declaraste. Podés subir tu capacidad declarada y aceptar más pedidos por semana.",
            default => 'Tu número declarado y el real van parejos. Crokis lo sigue midiendo cada semana.',
        }];
    }
}
