<?php

namespace App\Livewire\Taller;

use App\Enums\RangoDeReporte;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\ServicioIngreso;
use App\Services\Sucursales\Consolidado;
use App\Services\Sucursales\ConsolidadoDeSucursales;
use App\Services\Sucursales\SucursalesDeLaPersona;
use Illuminate\Contracts\View\View;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Sucursales: las cifras de todas las sucursales de la persona juntas (ventas,
 * pedidos, cobros, stock y capacidad) y una tarjeta por cada una, con «Entrar»
 * y «Ver reportes». Solo lectura.
 *
 * La ven quienes tienen dos o más sucursales sin pausar, con cualquier rol;
 * con una sola es un 404. Cada cifra sale de `ConsolidadoDeSucursales`, que
 * lee cada sucursal con su propio ámbito y con el rol que la persona tiene ahí.
 * Entrar a una sucursal pasa por el flujo de «Elegí tu taller».
 *
 * Carga diferida: la página responde de una vez con el skeleton y las cifras
 * llegan en una segunda petición. El periodo queda en la URL.
 */
#[Lazy]
#[Layout('components.layouts.taller', ['seccion' => 'sucursales', 'titulo' => 'Sucursales', 'subtitulo' => 'Todas tus sucursales en un solo lugar'])]
class Sucursales extends Component
{
    #[Locked]
    #[Url(except: RangoDeReporte::PREDETERMINADO->value)]
    public string $rango = RangoDeReporte::PREDETERMINADO->value;

    /**
     * Corre en cada petición, también en las de actualización de Livewire:
     * con menos de dos sucursales sin pausar, o dentro de un taller como
     * soporte, la pantalla no existe.
     */
    public function boot(): void
    {
        $this->exigirVariasSucursales();
    }

    /**
     * El skeleton: no consulta ninguna sucursal. La página responde con él sin
     * pasar por `boot()`, así que la regla de acceso también se pide acá.
     */
    public function placeholder(): View
    {
        $this->exigirVariasSucursales();

        return view('livewire.taller.sucursales-cargando');
    }

    /**
     * Cambia de periodo. Un valor que no es un rango se ignora.
     */
    public function elegirRango(string $rango): void
    {
        $this->rango = RangoDeReporte::tryFrom($rango)?->value ?? $this->rango;
    }

    /**
     * Entra a la sucursal y abre sus reportes. El cambio es el de «Elegí tu
     * taller» (`ServicioIngreso::elegirTaller`) y solo vale con una membresía
     * propia, en una sucursal sin pausar y con permiso para ver reportes.
     */
    public function verReportes(string $sucursal, SucursalesDeLaPersona $sucursales, ServicioIngreso $ingreso): void
    {
        $membresia = $sucursales->membresiaDe($this->usuario(), $sucursal);

        abort_if($membresia === null || $membresia->taller->estaSuspendido(), 404);
        abort_unless($membresia->rol->permite('reportes.ver'), 403);

        $ingreso->elegirTaller($membresia, request());

        $this->redirectRoute('taller.reportes');
    }

    #[Computed]
    public function consolidado(): Consolidado
    {
        return app(ConsolidadoDeSucursales::class)->para($this->usuario(), RangoDeReporte::desde($this->rango));
    }

    public function render(): View
    {
        // La URL la escribe cualquiera: un rango que no existe vuelve al de siempre.
        $this->rango = RangoDeReporte::desde($this->rango)->value;

        $consolidado = null;

        try {
            $consolidado = $this->consolidado;
        } catch (QueryException|LostConnectionException $error) {
            // Una base caída no tumba la pantalla: la tarjeta de error ofrece reintentar.
            report($error);
        }

        if ($consolidado !== null) {
            $this->dispatch('subtitulo', texto: $consolidado->subtitulo());
        }

        return view('livewire.taller.sucursales', [
            'consolidado' => $consolidado,
            'elegido' => RangoDeReporte::desde($this->rango),
            'rangos' => RangoDeReporte::cases(),
            'urlSoporte' => 'mailto:'.config('crokis.soporte.correo').'?subject='.rawurlencode('No cargan mis sucursales'),
        ]);
    }

    private function exigirVariasSucursales(): void
    {
        abort_unless(app(SucursalesDeLaPersona::class)->disponiblePara($this->usuario(), request()), 404);
    }

    private function usuario(): Usuario
    {
        return Auth::user();
    }
}
