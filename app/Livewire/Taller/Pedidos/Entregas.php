<?php

namespace App\Livewire\Taller\Pedidos;

use App\Enums\FaseDeEnvio;
use App\Models\Plataforma\Taller;
use App\Models\Ventas\Pedido;
use App\Services\Logistica\GestorDeEnvios;
use App\Services\Logistica\TableroDeEntregas;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Pedidos → Entregas: el tablero manual de siete fases de los pedidos a
 * domicilio. Ver pide `pedidos.ver`; mover las fases y registrar o editar
 * envíos, `entregas.gestionar`.
 *
 * Carga diferida: el skeleton sale de una vez y el tablero llega en una
 * segunda petición. Lleva dentro el panel «Envío» (EntregasEnvio).
 */
#[Lazy]
class Entregas extends Component
{
    /** Por qué no se pudo mover un envío («Poné la guía antes de…»). */
    #[Locked]
    public ?string $aviso = null;

    /** Cambia cuando un movimiento no se aplica, para redibujar las tarjetas con su fase real. */
    #[Locked]
    public int $revision = 0;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('pedidos.ver');
    }

    public function placeholder(): View
    {
        return view('livewire.taller.pedidos.entregas-cargando');
    }

    /**
     * Mueve el envío de un pedido a otra fase: lo que dispara arrastrar la
     * tarjeta o elegir la fase en su selector. El navegador solo propone;
     * el servicio valida y es el tablero redibujado el que muestra el resultado.
     */
    public function mover(string $pedido, string $fase, GestorDeEnvios $envios): void
    {
        $this->authorize('entregas.gestionar');
        $this->aviso = null;

        $destino = FaseDeEnvio::tryFrom($fase);
        $modelo = Str::isUuid($pedido) ? Pedido::query()->where('uuid', $pedido)->first() : null;

        if ($destino === null || $modelo === null) {
            $this->revision++;

            return;
        }

        try {
            $envios->mover($modelo, $destino, Auth::user());
        } catch (ValidationException $error) {
            $this->aviso = Arr::first(Arr::flatten($error->errors()));
            $this->revision++;
        }
    }

    /**
     * El panel guardó o avisó: se vuelve a dibujar el tablero con lo nuevo.
     */
    #[On('envio-actualizado')]
    public function refrescar(): void
    {
        $this->aviso = null;
    }

    public function render(TableroDeEntregas $tablero): View
    {
        try {
            $datos = $tablero->para($this->taller());
        } catch (QueryException $error) {
            report($error);

            return view('livewire.taller.pedidos.entregas-error', [
                'urlAyuda' => Route::has('taller.ayuda') ? route('taller.ayuda') : route('taller.modulo', ['modulo' => 'ayuda']),
            ]);
        }

        return view('livewire.taller.pedidos.entregas', [
            'tablero' => $datos,
            'fases' => FaseDeEnvio::cases(),
            'puedeMover' => Auth::user()->can('entregas.gestionar'),
        ]);
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }
}
