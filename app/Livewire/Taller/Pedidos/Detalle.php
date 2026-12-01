<?php

namespace App\Livewire\Taller\Pedidos;

use App\Enums\EstadoPedido;
use App\Livewire\Taller\Pedidos\Concerns\SubeArchivos;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\ArchivoArte;
use App\Models\Ventas\Pedido;
use App\Services\Logistica\GestorDeEnvios;
use App\Services\Pedidos\ArteDelPedido;
use App\Services\Pedidos\DetalleDelPedido;
use App\Services\Pedidos\FlujoDelPedido;
use App\Services\Pedidos\MockupsDelPedido;
use App\Services\Pedidos\PlazoDeEntrega;
use App\Services\Pedidos\RegistradorDePedidos;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Pedidos → Detalle de un pedido: especificación, arte, mockup, línea de
 * tiempo, cliente, asignación, costos y las acciones del flujo según el
 * estado. Cada acción vuelve a comprobar su permiso y el servidor es quien
 * decide si el pedido puede pasar de estado.
 */
class Detalle extends Component
{
    use SubeArchivos;

    /** Texto de cada botón principal según el estado al que lleva. */
    private const ETIQUETAS = [
        'aprobado' => 'Cotizar',
        'en_produccion' => 'Mandar a producción',
        'listo' => 'Marcar como listo',
        'listo_para_entregar' => 'Marcar listo para entregar',
        'entregado_en_taller' => 'Entregado en taller',
    ];

    #[Locked]
    public string $uuid = '';

    /** Confirmación de lo último que se hizo, si venimos de crear el pedido. */
    #[Locked]
    public ?string $aviso = null;

    /** @var list<TemporaryUploadedFile> */
    public array $arteNuevo = [];

    public ?TemporaryUploadedFile $mockupNuevo = null;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        Gate::authorize('viewAny', Pedido::class);
    }

    /**
     * Cada petición parte sin los avisos de error de la anterior: si una acción
     * falla, su motivo se muestra una vez y no queda pegado.
     */
    public function hydrate(): void
    {
        $this->resetErrorBag();
    }

    public function mount(string $pedido, DetalleDelPedido $detalle): void
    {
        // 404 si no existe, es de otro taller o la persona no lo tiene asignado.
        $detalle->cargar(Auth::user(), $pedido);

        $this->uuid = $pedido;
        $this->aviso = session()->pull('aviso');
    }

    public function cambiarEstado(string $estado, FlujoDelPedido $flujo, DetalleDelPedido $detalle): void
    {
        $destino = EstadoPedido::tryFrom($estado);
        abort_if($destino === null, 422);

        $this->aviso = null;
        // El flujo comprueba el permiso de cada paso (Ventas cotiza, el Operario termina lo suyo…).
        $flujo->mover($this->pedido($detalle), $destino, Auth::user());
    }

    public function registrar(RegistradorDePedidos $registrador, DetalleDelPedido $detalle): void
    {
        $this->authorize('pedidos.gestionar');

        $this->aviso = null;
        $pedido = $registrador->confirmar($this->pedido($detalle), Auth::user());
        $this->aviso = "El pedido {$pedido->etiquetaNumero()} quedó registrado.";
    }

    /**
     * Se sube al elegir los archivos: no hace falta otro botón.
     */
    public function updatedArteNuevo(ArteDelPedido $arte, DetalleDelPedido $detalle): void
    {
        $this->authorize('pedidos.gestionar');
        $this->aviso = null;

        $archivos = $this->arteNuevo;
        $this->reset('arteNuevo');

        Validator::make(['arte' => $archivos], ['arte' => ['required', 'array', 'max:10'], 'arte.*' => ArteDelPedido::reglas()], [
            'arte.max' => 'Subí hasta 10 archivos por vez.',
            'arte.*.max' => 'Cada archivo puede pesar hasta '.(ArteDelPedido::MAXIMO_KB / 1024).' MB.',
            'arte.*.extensions' => 'El arte tiene que ser un vector (AI, EPS, SVG, CDR), PNG, JPG o PDF.',
            'arte.*.file' => 'No pudimos leer ese archivo. Volvé a elegirlo.',
        ])->validate();

        $pedido = $this->pedido($detalle);
        $arte->guardar($pedido, $pedido->items->firstOrFail(), $archivos, Auth::user());
    }

    public function quitarArte(string $archivo, ArteDelPedido $arte, DetalleDelPedido $detalle): void
    {
        $this->authorize('pedidos.gestionar');
        $this->aviso = null;

        $pedido = $this->pedido($detalle);
        $registro = Str::isUuid($archivo) ? ArchivoArte::query()->where('uuid', $archivo)->first() : null;

        abort_if($registro === null, 404);

        $arte->eliminar($pedido, $registro);
    }

    public function updatedMockupNuevo(MockupsDelPedido $mockups, DetalleDelPedido $detalle): void
    {
        $this->authorize('pedidos.gestionar');
        $this->aviso = null;

        $imagen = $this->mockupNuevo;
        $this->reset('mockupNuevo');

        Validator::make(['mockup' => $imagen], ['mockup' => ['required', ...MockupsDelPedido::reglas()]], [
            'mockup.max' => 'La imagen puede pesar hasta '.(MockupsDelPedido::MAXIMO_KB / 1024).' MB.',
            'mockup.mimes' => 'El mockup tiene que ser una imagen PNG, JPG o WebP.',
            'mockup.file' => 'No pudimos leer ese archivo. Volvé a elegirlo.',
        ])->validate();

        $mockups->subirVersion($this->pedido($detalle), $imagen, Auth::user());
    }

    public function enviarMockup(MockupsDelPedido $mockups, DetalleDelPedido $detalle): void
    {
        $this->authorize('pedidos.gestionar');
        $this->aviso = null;

        $mockups->enviar($this->pedido($detalle), Auth::user());
    }

    public function aprobarMockup(MockupsDelPedido $mockups, DetalleDelPedido $detalle): void
    {
        $this->authorize('pedidos.gestionar');
        $this->aviso = null;

        $mockups->aprobar($this->pedido($detalle), Auth::user());
    }

    public function render(DetalleDelPedido $detalle, FlujoDelPedido $flujo): View
    {
        $usuario = Auth::user();
        $pedido = $this->pedido($detalle);
        $plazo = PlazoDeEntrega::para($this->taller());
        $datos = $detalle->para($pedido, $usuario, $plazo);

        return view('livewire.taller.pedidos.detalle', [
            'pedido' => $pedido,
            'datos' => $datos,
            'acciones' => $this->acciones($pedido, $flujo, $usuario),
            'puedeGestionar' => $usuario->can('pedidos.gestionar'),
            'abierto' => in_array($pedido->estado, EstadoPedido::enCurso(), true) && $pedido->entregado_at === null,
            'urlProduccion' => $usuario->can('produccion.programar') && Route::has('taller.produccion') ? route('taller.produccion') : null,
            'fechaLinea' => ($pedido->estaCerrado() || $plazo->estaVencido($pedido) ? $plazo->texto($pedido) : 'Entrega '.$plazo->texto($pedido))
                .($pedido->esADomicilio() ? ' · Sale a domicilio' : ' · Lo retiran en el taller'),
            'creado' => $plazo->fechaLarga($pedido->created_at),
        ])->layout('components.layouts.taller', [
            'seccion' => 'pedidos',
            'titulo' => $pedido->etiquetaNumero(),
            'subtitulo' => $pedido->cliente->nombre,
        ]);
    }

    private function pedido(DetalleDelPedido $detalle): Pedido
    {
        return $detalle->cargar(Auth::user(), $this->uuid);
    }

    /**
     * Los botones del encabezado según el estado y lo que esta persona puede hacer.
     *
     * @return list<array{etiqueta: string, tipo: string, accion: array<string, string>, confirmar?: string}>
     */
    private function acciones(Pedido $pedido, FlujoDelPedido $flujo, Usuario $usuario): array
    {
        if ($pedido->estado === EstadoPedido::Borrador) {
            return $usuario->can('pedidos.gestionar')
                ? [['etiqueta' => 'Registrar pedido', 'tipo' => 'primario', 'accion' => ['metodo' => 'registrar']]]
                : [];
        }

        $destinos = $flujo->destinos($pedido, $usuario);
        $siguiente = $flujo->siguiente($pedido->estado);
        $anterior = $flujo->anterior($pedido->estado);
        $acciones = [];

        if ($siguiente !== null && in_array($siguiente, $destinos, true)) {
            $acciones[] = ['etiqueta' => self::ETIQUETAS[$siguiente->value], 'tipo' => 'primario', 'accion' => ['estado' => $siguiente->value]];
        }

        // A domicilio el cierre lo da Entregas: desde acá solo se abre el panel del envío.
        if ($pedido->estado === EstadoPedido::ListoParaEntregar && $pedido->esADomicilio() && $usuario->can('pedidos.ver')) {
            $acciones[] = [
                'etiqueta' => app(GestorDeEnvios::class)->etiquetaDeAccion($pedido),
                'tipo' => 'primario',
                'accion' => ['envio' => $pedido->uuid],
            ];
        }

        if (in_array(EstadoPedido::Rechazado, $destinos, true)) {
            $acciones[] = ['etiqueta' => 'Rechazar', 'tipo' => 'secundario', 'accion' => ['estado' => EstadoPedido::Rechazado->value], 'confirmar' => "¿Rechazar el pedido {$pedido->etiquetaNumero()}? Ya no se va a poder mover."];
        }

        if ($anterior !== null && in_array($anterior, $destinos, true)) {
            $acciones[] = ['etiqueta' => "Volver a «{$anterior->etiquetaCorta()}»", 'tipo' => 'secundario', 'accion' => ['estado' => $anterior->value], 'confirmar' => "¿Devolver el pedido {$pedido->etiquetaNumero()} a «{$anterior->etiqueta()}»? Queda anotado en el historial."];
        }

        return $acciones;
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }
}
