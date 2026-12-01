<?php

namespace App\Livewire\Taller;

use App\Enums\RangoDeReporte;
use App\Models\Plataforma\Taller;
use App\Services\Reportes\AccesoAReportes;
use App\Services\Reportes\ReporteDelTaller;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Reportes del taller: cómo van la producción y las ventas. Acá vive el
 * selector de periodo (que queda en la URL), la fecha del rango y «Exportar»;
 * el reporte lo calcula y dibuja, con su skeleton, el componente `Reportes\Contenido`.
 *
 * Pide `reportes.ver` y que el plan del taller incluya reportes: si no, en
 * lugar del reporte se invita a mejorar de plan.
 */
#[Layout('components.layouts.taller', ['seccion' => 'reportes'])]
class Reportes extends Component
{
    #[Url(except: RangoDeReporte::PREDETERMINADO->value)]
    public string $rango = RangoDeReporte::PREDETERMINADO->value;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('reportes.ver');
    }

    /**
     * Cambia de periodo. Un valor que no es un rango se ignora.
     */
    public function elegirRango(string $rango): void
    {
        $this->rango = RangoDeReporte::tryFrom($rango)?->value ?? $this->rango;
    }

    public function render(AccesoAReportes $acceso, ReporteDelTaller $reportes): View
    {
        $taller = $this->taller();
        // La URL la escribe cualquiera: un rango que no existe vuelve al de siempre.
        $rango = RangoDeReporte::desde($this->rango);
        $this->rango = $rango->value;

        return view('livewire.taller.reportes', [
            'incluido' => $acceso->incluidoEnElPlan($taller),
            'elegido' => $rango,
            'rangos' => RangoDeReporte::cases(),
            'fechas' => $rango->periodo($reportes->hoy($taller))->texto(),
            'puedeVerPlan' => Gate::allows('facturacion.ver'),
        ]);
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }
}
