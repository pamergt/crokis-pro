<?php

namespace App\Livewire\Taller;

use App\Enums\CategoriaDeGasto;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Finanzas\ConsultaDeGastos;
use App\Services\Finanzas\Quetzal;
use App\Services\Finanzas\RangoDeCobros;
use App\Services\Finanzas\RegistradorDeGastos;
use App\Services\Finanzas\ResumenDeGastos;
use App\Services\Pedidos\PlazoDeEntrega;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Finanzas, vista «Gastos»: lo gastado, lo cobrado y el resultado del rango
 * de fechas elegido, los gastos por categoría y el panel «Registrar gasto».
 * Entra quien ve las finanzas de todo el taller (`finanzas.ver`); registrar
 * y anular piden `finanzas.gestionar`. Anular pide el motivo y no borra: el
 * gasto queda tachado en la lista.
 *
 * Carga diferida: la página responde de una vez con el skeleton y las
 * cifras llegan en una segunda petición.
 */
#[Lazy]
#[Layout('components.layouts.taller', ['seccion' => 'finanzas'])]
class FinanzasGastos extends Component
{
    /** Filas que se piden por vez en la lista. */
    private const POR_VEZ = 30;

    #[Url(as: 'categoria', except: 'todas')]
    public string $categoria = 'todas';

    #[Url(as: 'fechas', except: 'mes')]
    public string $rango = 'mes';

    #[Url(as: 'q', except: '')]
    public string $busqueda = '';

    public int $limite = self::POR_VEZ;

    /** El panel «Registrar gasto» está abierto (es su propio componente). */
    #[Locked]
    public bool $registrando = false;

    /** Uuid del gasto que se está por anular. */
    #[Locked]
    public ?string $anulando = null;

    public string $motivo = '';

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('finanzas.ver');
    }

    /**
     * El skeleton: lo que se dibuja antes de saber las cifras.
     */
    public function placeholder(): View
    {
        return view('livewire.taller.finanzas-gastos-cargando');
    }

    public function updatedCategoria(): void
    {
        $this->limite = self::POR_VEZ;
    }

    public function updatedRango(): void
    {
        $this->limite = self::POR_VEZ;
    }

    public function updatedBusqueda(): void
    {
        $this->limite = self::POR_VEZ;
    }

    public function mostrarMas(): void
    {
        $this->limite += self::POR_VEZ;
    }

    public function abrirGasto(): void
    {
        $this->authorize('finanzas.gestionar');

        $this->registrando = true;
    }

    #[On('cerrar-gasto')]
    public function cerrarGasto(): void
    {
        $this->registrando = false;
    }

    /**
     * El panel registró un gasto: las cifras de acá se vuelven a leer.
     */
    #[On('gastos-actualizados')]
    public function actualizar(): void
    {
        // Basta con que el componente se dibuje de nuevo.
    }

    /**
     * «Anular» de una fila: abre el recuadro que pide el motivo.
     */
    public function pedirAnulacion(string $gasto): void
    {
        $this->authorize('finanzas.gestionar');

        $this->anulando = Str::isUuid($gasto) ? $gasto : null;
        $this->reset('motivo');
        $this->resetValidation('motivo');
    }

    public function cancelarAnulacion(): void
    {
        $this->anulando = null;
        $this->reset('motivo');
        $this->resetValidation('motivo');
    }

    public function confirmarAnulacion(RegistradorDeGastos $registrador): void
    {
        $this->authorize('finanzas.gestionar');

        $datos = $this->validate(RegistradorDeGastos::reglasDelMotivo(), RegistradorDeGastos::MENSAJES_DEL_MOTIVO);

        $registrador->anular($this->usuario(), (string) $this->anulando, $datos['motivo']);

        $this->cancelarAnulacion();
    }

    public function render(ConsultaDeGastos $consulta): View
    {
        $usuario = $this->usuario();
        $puedeRegistrar = $usuario->can('finanzas.gestionar');

        try {
            if (! $consulta->hayGastos()) {
                $this->dispatch('subtitulo', texto: 'Lo que gasta el taller');

                return view('livewire.taller.finanzas-gastos', [
                    'pantalla' => 'vacio',
                    'puedeRegistrar' => $puedeRegistrar,
                ]);
            }

            $plazo = PlazoDeEntrega::para($this->taller());
            $rango = RangoDeCobros::tryFrom($this->rango) ?? RangoDeCobros::PREDETERMINADO;
            $categoria = CategoriaDeGasto::tryFrom($this->categoria);
            $busqueda = Str::limit(trim($this->busqueda), 80, '');

            $resumen = $consulta->resumen($usuario, $rango, $plazo);
            $lista = $consulta->filas($rango, $categoria, $busqueda, $plazo, $this->limite);
            $aAnular = $this->anulando === null ? null : $consulta->fila($this->anulando, $plazo);
        } catch (QueryException|LostConnectionException $error) {
            // Una base caída no tumba la pantalla: la tarjeta de error ofrece reintentar.
            report($error);

            return view('livewire.taller.finanzas-gastos', ['pantalla' => 'error', 'urlSoporte' => $this->urlSoporte()]);
        }

        $this->dispatch('subtitulo', texto: $this->subtitulo($resumen, $rango));

        return view('livewire.taller.finanzas-gastos', [
            'pantalla' => 'datos',
            'puedeRegistrar' => $puedeRegistrar,
            'resumen' => $resumen,
            'rangoElegido' => $rango,
            'rangos' => RangoDeCobros::opciones(),
            'categoriaElegida' => $categoria,
            'filas' => $lista['filas'],
            'hayMas' => $lista['hayMas'],
            'aAnular' => $aAnular?->anulado === false ? $aAnular : null,
        ]);
    }

    /**
     * «Q 8,120 en gastos · Q 12,000 de resultado en este mes»: la línea bajo el título de la barra superior.
     */
    private function subtitulo(ResumenDeGastos $resumen, RangoDeCobros $rango): string
    {
        return Quetzal::compacto($resumen->gastadoCentavos).' en gastos · '.Quetzal::compacto($resumen->resultadoCentavos()).' de resultado en '.mb_strtolower($rango->etiqueta());
    }

    private function urlSoporte(): string
    {
        return 'mailto:'.config('crokis.soporte.correo').'?subject='.rawurlencode('No cargan los gastos de '.$this->taller()->nombre);
    }

    private function usuario(): Usuario
    {
        return Auth::user();
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }
}
