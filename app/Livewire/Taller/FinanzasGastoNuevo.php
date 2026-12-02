<?php

namespace App\Livewire\Taller;

use App\Enums\CategoriaDeGasto;
use App\Models\Seguridad\Usuario;
use App\Services\Finanzas\RegistradorDeGastos;
use App\Services\Pedidos\PlazoDeEntrega;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Panel «Registrar gasto»: concepto, monto, fecha, categoría, proveedor y
 * nota. Guardar lo registra en el taller y avisa a `FinanzasGastos`, de la
 * que es el panel: existe solo mientras está abierto. Pide `finanzas.gestionar`
 * en cada petición.
 */
class FinanzasGastoNuevo extends Component
{
    public string $concepto = '';

    public int $montoCentavos = 0;

    /** AAAA-MM-DD */
    public string $fecha = '';

    public string $categoria = CategoriaDeGasto::PREDETERMINADA->value;

    public string $proveedor = '';

    public string $nota = '';

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('finanzas.gestionar');
    }

    public function mount(): void
    {
        $this->fecha = $this->hoy();
    }

    public function cerrar(): void
    {
        $this->dispatch('cerrar-gasto');
    }

    public function guardar(RegistradorDeGastos $registrador): void
    {
        $this->authorize('finanzas.gestionar');

        $datos = $this->validate(RegistradorDeGastos::reglas($this->hoy()), RegistradorDeGastos::MENSAJES);

        $registrador->registrar(
            $this->usuario(),
            CategoriaDeGasto::from($datos['categoria']),
            $datos['concepto'],
            $datos['montoCentavos'],
            CarbonImmutable::parse($datos['fecha']),
            $datos['proveedor'],
            $datos['nota'],
        );

        $this->dispatch('gastos-actualizados');
        $this->dispatch('cerrar-gasto');
    }

    public function render(): View
    {
        return view('livewire.taller.finanzas-gasto-nuevo', [
            'categorias' => CategoriaDeGasto::cases(),
            'elegida' => CategoriaDeGasto::tryFrom($this->categoria) ?? CategoriaDeGasto::PREDETERMINADA,
            'hoy' => $this->hoy(),
        ]);
    }

    /**
     * El día de hoy en la zona horaria del taller.
     */
    private function hoy(): string
    {
        $taller = app(ContextoTaller::class)->taller() ?? abort(403);

        return PlazoDeEntrega::para($taller)->hoy()->toDateString();
    }

    private function usuario(): Usuario
    {
        return Auth::user();
    }
}
