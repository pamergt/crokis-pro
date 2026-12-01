<?php

namespace App\Livewire\Admin;

use App\Services\Plataforma\Talleres\CapacidadDeTalleres;
use App\Services\Plataforma\Talleres\ConsultaDeTalleres;
use App\Services\Plataforma\Talleres\FormatoDeTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Talleres de la plataforma: la lista con búsqueda, estado y orden, y la
 * capacidad semanal de cada uno. La vista sale de la URL.
 *
 * Carga diferida: la página responde de una vez con el skeleton y los datos
 * llegan en una segunda petición. Ver exige `admin.talleres.ver`; el botón
 * de crear solo lo ve quien tiene `admin.talleres.gestionar`.
 */
#[Lazy]
#[Layout('components.layouts.admin', [
    'seccion' => 'talleres',
    'tituloCorto' => 'Talleres',
    'buscador' => 'Buscar taller, NIT o correo',
    'buscadorEtiqueta' => 'Buscar taller',
])]
class Talleres extends Component
{
    use AuthorizesRequests;

    public const VISTAS = ['lista', 'capacidad'];

    /** Cuántos talleres se muestran de una vez; «Ver más talleres» agrega otro tanto. */
    private const POR_PAGINA = 24;

    #[Locked]
    public string $vista = 'lista';

    /** Lo que se escribe en el buscador de la topbar. */
    public string $busqueda = '';

    #[Url(except: ConsultaDeTalleres::ESTADO_TODOS)]
    public string $estado = ConsultaDeTalleres::ESTADO_TODOS;

    #[Url(except: ConsultaDeTalleres::ORDEN_PREDETERMINADO)]
    public string $orden = ConsultaDeTalleres::ORDEN_PREDETERMINADO;

    #[Locked]
    public int $limite = self::POR_PAGINA;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('admin.talleres.ver');
    }

    public function mount(string $vista = 'lista'): void
    {
        abort_unless(in_array($vista, self::VISTAS, true), 404);

        $this->vista = $vista;
    }

    public function verMas(): void
    {
        $this->limite += self::POR_PAGINA;
    }

    /**
     * Una búsqueda, un estado o un orden nuevos vuelven a la primera página.
     */
    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['busqueda', 'estado', 'orden'], true)) {
            $this->limite = self::POR_PAGINA;
        }
    }

    /**
     * El skeleton: la cabecera de la página no se dibuja hasta que hay datos.
     *
     * @param  array<string, mixed>  $parametros  los de la ruta
     */
    public function placeholder(array $parametros = []): View
    {
        $vista = in_array($parametros['vista'] ?? null, self::VISTAS, true) ? $parametros['vista'] : 'lista';

        return view('livewire.admin.talleres.cargando', ['vista' => $vista])
            ->layoutData(['subtitulo' => self::subtitulo($vista)]);
    }

    public function render(ConsultaDeTalleres $consulta, CapacidadDeTalleres $capacidad): View
    {
        $conteos = $consulta->conteos();
        $estado = array_key_exists($this->estado, $conteos) ? $this->estado : ConsultaDeTalleres::ESTADO_TODOS;
        $orden = array_key_exists($this->orden, ConsultaDeTalleres::ORDENES) ? $this->orden : ConsultaDeTalleres::ORDEN_PREDETERMINADO;
        $vacio = $conteos[ConsultaDeTalleres::ESTADO_TODOS] === 0;

        $datos = [
            'vacio' => $vacio,
            'conteos' => $conteos,
            'resumen' => $this->vista === 'capacidad' ? 'Qué tan cargado está cada taller y si puede tomar más trabajo' : self::resumen($conteos),
            'puedeCrear' => Auth::user()->can('admin.talleres.gestionar'),
            'estadoActual' => $estado,
            'ordenActual' => $orden,
            'ordenes' => ConsultaDeTalleres::ORDENES,
        ];

        if (! $vacio) {
            $datos += $this->vista === 'capacidad'
                ? ['panorama' => $capacidad->panorama($this->busqueda, $this->limite)]
                : ['listado' => $consulta->listar($this->busqueda, $estado, $orden, $this->limite)];
        }

        return view('livewire.admin.talleres', $datos)->layoutData(['subtitulo' => self::subtitulo($this->vista)]);
    }

    private static function subtitulo(string $vista): string
    {
        return $vista === 'capacidad' ? 'Capacidad y carga' : 'Gestión de tenants';
    }

    /**
     * «8 talleres · 5 activos · 2 por activar · 1 suspendido».
     *
     * @param  array{todos: int, activo: int, pendiente: int, suspendido: int}  $conteos
     */
    private static function resumen(array $conteos): string
    {
        return implode(' · ', [
            FormatoDeTaller::contar($conteos['todos'], 'taller', 'talleres'),
            FormatoDeTaller::contar($conteos['activo'], 'activo', 'activos'),
            "{$conteos['pendiente']} por activar",
            FormatoDeTaller::contar($conteos['suspendido'], 'suspendido', 'suspendidos'),
        ]);
    }
}
