<?php

namespace App\Livewire\Taller;

use App\Enums\EstadoDeCobro;
use App\Models\Finanzas\Pago;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Finanzas\ConsultaDeCobros;
use App\Services\Finanzas\Quetzal;
use App\Services\Finanzas\RangoDeCobros;
use App\Services\Finanzas\ResumenDeCobros;
use App\Services\Pedidos\PlazoDeEntrega;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Finanzas: los cobros de los pedidos del taller (anticipos, abonos y
 * saldos), con las cifras del rango de fechas elegido y el panel «Registrar
 * pago». Entra quien ve todos los cobros (`finanzas.ver`) o solo los de sus
 * pedidos (`finanzas.ver_propias`); registrar y anular piden
 * `finanzas.gestionar`.
 *
 * Carga diferida: la página responde de una vez con el skeleton y las
 * cifras llegan en una segunda petición.
 */
#[Lazy]
#[Layout('components.layouts.taller', ['seccion' => 'finanzas'])]
class Finanzas extends Component
{
    /** Filas que se piden por vez en la tabla. */
    private const POR_VEZ = 30;

    #[Url(as: 'estado', except: 'todos')]
    public string $estado = 'todos';

    #[Url(as: 'fechas', except: 'mes')]
    public string $rango = 'mes';

    #[Url(as: 'q', except: '')]
    public string $busqueda = '';

    public int $limite = self::POR_VEZ;

    /** El panel «Registrar pago» está abierto (es su propio componente). */
    #[Locked]
    public bool $cobrando = false;

    /** Uuid del pedido con el que se abre el panel; nulo = el primero que debe algo. */
    #[Locked]
    public ?string $pedidoACobrar = null;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        Gate::authorize('viewAny', Pago::class);
    }

    /**
     * El skeleton: lo que se dibuja antes de saber las cifras.
     */
    public function placeholder(): View
    {
        return view('livewire.taller.finanzas-cargando');
    }

    public function updatedEstado(): void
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

    /**
     * «Registrar pago» (sin pedido) o «Abonar» / «Registrar abono» de una fila.
     */
    public function abrirCobro(?string $pedido = null): void
    {
        $this->authorize('finanzas.gestionar');

        $this->pedidoACobrar = $pedido !== null && Str::isUuid($pedido) ? $pedido : null;
        $this->cobrando = true;
    }

    #[On('cerrar-cobro')]
    public function cerrarCobro(): void
    {
        $this->cobrando = false;
        $this->pedidoACobrar = null;
    }

    /**
     * El panel registró o anuló un pago: las cifras de acá se vuelven a leer.
     */
    #[On('cobros-actualizados')]
    public function actualizar(): void
    {
        // Basta con que el componente se dibuje de nuevo.
    }

    public function render(ConsultaDeCobros $consulta): View
    {
        $usuario = $this->usuario();
        $puedeRegistrar = $usuario->can('finanzas.gestionar');

        try {
            if (! $consulta->hayCobros($usuario)) {
                $this->dispatch('subtitulo', texto: 'Cobros de los pedidos del taller');

                return view('livewire.taller.finanzas', [
                    'estado' => 'vacio',
                    'puedeRegistrar' => $puedeRegistrar,
                    'puedeCrearPedidos' => $usuario->can('pedidos.gestionar'),
                    'hayPedidos' => $consulta->hayPedidos($usuario),
                ]);
            }

            $plazo = PlazoDeEntrega::para($this->taller());
            $rango = RangoDeCobros::tryFrom($this->rango) ?? RangoDeCobros::PREDETERMINADO;
            $estado = EstadoDeCobro::tryFrom($this->estado);
            $busqueda = Str::limit(trim($this->busqueda), 80, '');

            $resumen = $consulta->resumen($usuario, $rango, $plazo);
            $tabla = $consulta->filas($usuario, $rango, $estado, $busqueda, $plazo, $this->limite);
        } catch (QueryException|LostConnectionException $error) {
            // Una base caída no tumba la pantalla: la tarjeta de error ofrece reintentar.
            report($error);

            return view('livewire.taller.finanzas', ['estado' => 'error', 'urlSoporte' => $this->urlSoporte()]);
        }

        $this->dispatch('subtitulo', texto: $this->subtitulo($resumen, $rango));

        return view('livewire.taller.finanzas', [
            'estado' => 'datos',
            'puedeRegistrar' => $puedeRegistrar,
            'resumen' => $resumen,
            'rangoElegido' => $rango,
            'rangos' => RangoDeCobros::opciones(),
            'estadoElegido' => $estado,
            'filas' => $tabla['filas'],
            'hayMas' => $tabla['hayMas'],
        ]);
    }

    /**
     * «Q 52,320 cobrado · Q 39,680 por cobrar en este mes»: la línea bajo el título de la barra superior.
     */
    private function subtitulo(ResumenDeCobros $resumen, RangoDeCobros $rango): string
    {
        return Quetzal::compacto($resumen->cobradoCentavos).' cobrado · '.Quetzal::compacto($resumen->porCobrarCentavos).' por cobrar en '.mb_strtolower($rango->etiqueta());
    }

    private function urlSoporte(): string
    {
        return 'mailto:'.config('crokis.soporte.correo').'?subject='.rawurlencode('No cargan los cobros de '.$this->taller()->nombre);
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
