<?php

namespace App\Livewire\Taller\Pedidos;

use App\Enums\FaseDeEnvio;
use App\Enums\ModoDeEnvio;
use App\Models\Plataforma\Taller;
use App\Models\Ventas\Pedido;
use App\Services\Logistica\FechasDeEnvio;
use App\Services\Logistica\GestorDeEnvios;
use App\Services\Logistica\MensajeDeEnvio;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * El panel «Envío» de un pedido a domicilio: forma de entrega, transportista,
 * guía, destino, costo, quién paga y la fase, más el aviso por WhatsApp al
 * cliente. Se abre con el evento `abrir-envio` (con el `pedido` por su uuid)
 * desde una tarjeta de Entregas o desde «Registrar guía» / «Ver envío» del
 * detalle del pedido.
 *
 * Ver el envío pide `pedidos.ver`; guardarlo y avisar al cliente,
 * `entregas.gestionar`. Quien solo puede ver lo ve sin poder cambiarlo, y el
 * costo solo se muestra con `pedidos.ver_precios` o `entregas.gestionar`.
 */
class EntregasEnvio extends Component
{
    /** Uuid del pedido cuyo envío está abierto; nulo = panel cerrado. */
    #[Locked]
    public ?string $pedido = null;

    public string $modo = 'mensajero';

    /** Clave del transportista en la lista global. */
    public string $transportista = '';

    public string $mensajero = '';

    public string $guia = '';

    public string $destino = '';

    /** Se escribe como «18 sep»; el servicio la lee. */
    public string $llegada = '';

    public string $bultos = '';

    public string $peso = '';

    public int $costoCentavos = 0;

    public string $paga = 'cliente';

    public string $fase = 'por_empacar';

    #[On('abrir-envio')]
    public function abrir(string $pedido, GestorDeEnvios $envios): void
    {
        $this->authorize('pedidos.ver');
        $this->resetValidation();

        $modelo = $this->buscar($pedido);

        // Solo tiene panel un pedido a domicilio que ya está en Entregas.
        abort_unless($modelo !== null && $envios->puedeTenerEnvio($modelo), 404);

        $envio = $envios->envioDe($modelo)?->load('transportista');

        $this->fill($envios->valoresIniciales($modelo, $envio, $this->puedeVerCosto()));
        $this->pedido = $modelo->uuid;
    }

    public function cerrar(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    /**
     * Al elegir cómo sale el envío se propone su transportista de siempre.
     */
    public function updatedModo(string $modo): void
    {
        $elegido = ModoDeEnvio::tryFrom($modo);

        if ($elegido !== null) {
            $this->transportista = app(GestorDeEnvios::class)->transportistaPorDefecto($elegido)->clave;
        }
    }

    public function guardar(GestorDeEnvios $envios): void
    {
        $this->authorize('entregas.gestionar');

        $envios->guardar($this->modelo(), $this->entrada(), Auth::user());

        $this->dispatch('envio-actualizado');
        $this->cerrar();
    }

    /**
     * Guarda lo que hay en el formulario y deja anotado que se avisó: el
     * enlace de WhatsApp se abre desde el navegador, en otra pestaña.
     */
    public function avisarCliente(GestorDeEnvios $envios): void
    {
        $this->authorize('entregas.gestionar');

        $envios->guardar($this->modelo(), $this->entrada(), Auth::user(), avisado: true);

        $this->dispatch('envio-actualizado');
    }

    public function render(GestorDeEnvios $envios, MensajeDeEnvio $mensajes, FechasDeEnvio $fechas): View
    {
        if ($this->pedido === null) {
            return view('livewire.taller.pedidos.entregas-envio', ['abierto' => false]);
        }

        $this->authorize('pedidos.ver');

        $modelo = $this->modelo();
        $envio = $envios->envioDe($modelo)?->load('transportista');
        $transportistas = $envios->transportistasDisponibles($envio?->transportista->clave);
        $producto = $this->producto($modelo);

        $texto = $mensajes->componer(
            $this->taller(),
            $modelo,
            $producto,
            (string) $transportistas->firstWhere('clave', $this->transportista)?->nombre,
            $this->guia,
            $fechas->leer($this->llegada, $this->ahora()),
        );
        $enlace = $mensajes->enlace($modelo->cliente->telefono, $texto);

        return view('livewire.taller.pedidos.entregas-envio', [
            'abierto' => true,
            'titulo' => $modelo->cliente->nombre,
            'subtitulo' => 'PD-'.$modelo->numero.' · '.$producto,
            'modos' => ModoDeEnvio::cases(),
            'transportistas' => $transportistas,
            'pagan' => GestorDeEnvios::PAGAN,
            'fases' => FaseDeEnvio::cases(),
            'faseActual' => FaseDeEnvio::tryFrom($this->fase) ?? FaseDeEnvio::PorEmpacar,
            'nacional' => $this->modo === ModoDeEnvio::Nacional->value,
            'puedeGestionar' => Auth::user()->can('entregas.gestionar'),
            'puedeVerCosto' => $this->puedeVerCosto(),
            'mensaje' => $texto,
            'enlace' => $enlace,
            'avisado' => $envio?->cliente_avisado_at !== null,
        ]);
    }

    /**
     * Quien puede ver precios, o gestionar las entregas, ve el costo del envío.
     */
    private function puedeVerCosto(): bool
    {
        $usuario = Auth::user();

        return $usuario->can('pedidos.ver_precios') || $usuario->can('entregas.gestionar');
    }

    /**
     * Lo que se guarda, con las mismas claves que las propiedades del formulario.
     *
     * @return array<string, mixed>
     */
    private function entrada(): array
    {
        return $this->only(['modo', 'transportista', 'mensajero', 'guia', 'destino', 'llegada', 'bultos', 'peso', 'costoCentavos', 'paga', 'fase']);
    }

    /**
     * El pedido abierto, buscado siempre dentro del taller actual y por su uuid.
     */
    private function buscar(string $uuid): ?Pedido
    {
        return Str::isUuid($uuid)
            ? Pedido::query()->with(['cliente', 'items'])->where('uuid', $uuid)->first()
            : null;
    }

    private function modelo(): Pedido
    {
        return $this->buscar((string) $this->pedido) ?? abort(404);
    }

    /**
     * «Gorras con logo bordado» o, si son varios renglones, «Gorras… y 2 más».
     */
    private function producto(Pedido $pedido): string
    {
        $primero = $pedido->items->first()?->descripcion ?? 'Pedido';
        $otros = $pedido->items->count() - 1;

        return $otros > 0 ? "{$primero} y {$otros} más" : $primero;
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }

    private function ahora(): CarbonImmutable
    {
        return CarbonImmutable::now($this->taller()->zona_horaria ?? config('app.timezone'));
    }
}
