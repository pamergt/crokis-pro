<?php

namespace App\Livewire\Taller\Reportes;

use App\Enums\RangoDeReporte;
use App\Models\Plataforma\Taller;
use App\Models\Ventas\Pedido;
use App\Services\Reportes\AccesoAReportes;
use App\Services\Reportes\Reporte;
use App\Services\Reportes\ReporteDelTaller;
use App\Services\Reportes\TrazadoDeLinea;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * El reporte de un rango: cifras, ventas en el tiempo, técnicas, máquinas,
 * top de servicios y origen de los clientes. Carga diferida: la página
 * responde con el skeleton y los cálculos (consultas agregadas) llegan
 * en una segunda petición. Al cargar avisa con el evento `subtitulo` para
 * que la barra superior diga cuánto se vendió.
 *
 * Los montos solo los ve quien tiene `pedidos.ver_precios`.
 */
#[Lazy]
class Contenido extends Component
{
    #[Locked]
    public string $rango = RangoDeReporte::PREDETERMINADO->value;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('reportes.ver');
    }

    public function mount(string $rango): void
    {
        abort_unless(app(AccesoAReportes::class)->incluidoEnElPlan($this->taller()), 403);

        $this->rango = RangoDeReporte::desde($rango)->value;

        $this->dispatch('subtitulo', texto: $this->reporte->subtitulo());
    }

    /**
     * El skeleton: no consulta nada, solo sabe si la persona ve montos para dibujar las tarjetas que le tocan.
     */
    public function placeholder(): View
    {
        return view('livewire.taller.reportes.cargando', ['conMontos' => Gate::allows('pedidos.ver_precios')]);
    }

    #[Computed]
    public function reporte(): Reporte
    {
        return app(ReporteDelTaller::class)->generar(
            $this->taller(),
            RangoDeReporte::desde($this->rango),
            Gate::allows('pedidos.ver_precios'),
        );
    }

    public function render(): View
    {
        $serie = $this->reporte->ventas?->serie;

        return view('livewire.taller.reportes.contenido', [
            'reporte' => $this->reporte,
            'trazado' => $serie === null ? null : TrazadoDeLinea::de($serie->actual, $serie->anterior),
            'puedeVerPedidos' => Gate::allows('viewAny', Pedido::class),
        ]);
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }
}
