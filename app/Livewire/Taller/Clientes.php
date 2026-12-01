<?php

namespace App\Livewire\Taller;

use App\Models\Seguridad\Usuario;
use App\Services\Clientes\CarteraDeClientes;
use App\Services\Clientes\FormatoDeDinero;
use App\Services\Clientes\VisibilidadDeMontos;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Clientes del taller: el directorio con búsqueda y orden, y de cada uno
 * cuántos pedidos tiene, cuánto ha gastado y su saldo.
 *
 * Carga diferida: la página responde de una vez con el skeleton y la lista
 * (que es lo que consulta la base) llega en una segunda petición. Ver pide
 * `clientes.ver`; agregar un cliente, `clientes.gestionar`. Los montos se
 * muestran solo a quien ve precios y el saldo solo a quien ve cobros.
 */
#[Lazy]
#[Layout('components.layouts.taller', ['seccion' => 'clientes'])]
class Clientes extends Component
{
    /** Cuántos clientes se muestran de una vez; «Ver más clientes» agrega otro tanto. */
    private const POR_PAGINA = 50;

    #[Url(as: 'q', except: '')]
    public string $busqueda = '';

    #[Url(except: CarteraDeClientes::ORDEN_PREDETERMINADO)]
    public string $orden = CarteraDeClientes::ORDEN_PREDETERMINADO;

    #[Locked]
    public int $limite = self::POR_PAGINA;

    /** Lo que quedó hecho en la pantalla anterior («Eliminaste a …»). */
    #[Locked]
    public ?string $aviso = null;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('clientes.ver');
    }

    public function verMas(): void
    {
        $this->limite += self::POR_PAGINA;
    }

    /**
     * Una búsqueda nueva vuelve a la primera página.
     */
    public function updatedBusqueda(): void
    {
        $this->limite = self::POR_PAGINA;
    }

    /**
     * El skeleton: la cabecera ya dice cuántos clientes hay; la lista llega después.
     */
    public function placeholder(): View
    {
        $totales = app(CarteraDeClientes::class)->totales($this->usuario());

        return view('livewire.taller.clientes-cargando')->layoutData([
            'subtitulo' => match (true) {
                $totales['clientes'] === 0 => 'Tu cartera de clientes',
                $totales['facturadoCentavos'] === null => self::clientes($totales['clientes']).' en tu cartera',
                default => self::clientes($totales['clientes']).' en tu cartera · '.FormatoDeDinero::entero($totales['facturadoCentavos']).' facturados',
            },
        ]);
    }

    public function render(CarteraDeClientes $cartera, VisibilidadDeMontos $visibilidad): View
    {
        $usuario = $this->usuario();
        $conMontos = $visibilidad->montos($usuario);

        // El aviso llega de otra pantalla por la sesión; se toma una sola vez.
        $this->aviso ??= session()->pull('clientes.aviso');
        $this->orden = CarteraDeClientes::ordenValido($this->orden, $conMontos);

        $pagina = $cartera->listar($usuario, $this->busqueda, $this->orden, $this->limite);

        return view('livewire.taller.clientes', [
            'pagina' => $pagina,
            'vacio' => $pagina->clientes === [] && trim($this->busqueda) === '',
            'conMontos' => $conMontos,
            'conSaldos' => $visibilidad->saldos($usuario) !== null,
            'puedeAgregar' => $usuario->can('clientes.gestionar'),
            'ordenes' => array_filter(
                CarteraDeClientes::ORDENES,
                static fn (string $clave): bool => $conMontos || $clave !== CarteraDeClientes::ORDEN_CON_MONTOS,
                ARRAY_FILTER_USE_KEY,
            ),
        ]);
    }

    private function usuario(): Usuario
    {
        return Auth::user();
    }

    private static function clientes(int $cantidad): string
    {
        return $cantidad === 1 ? '1 cliente' : "{$cantidad} clientes";
    }
}
