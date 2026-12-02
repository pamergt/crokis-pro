<?php

namespace App\Livewire\Taller\Clientes;

use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Ventas\Cliente;
use App\Services\Catalogo\PrecioDeServicio;
use App\Services\Clientes\OpcionesDePedido;
use App\Services\Clientes\PedidoDesdeCliente;
use App\Services\Clientes\PreciosDeCliente;
use App\Services\Clientes\VisibilidadDeMontos;
use App\Services\Pedidos\DesgloseDeTotal;
use App\Services\Pedidos\ImpuestoDelPedido;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Panel «Nuevo pedido» de un cliente: categoría → servicio (solo los activos)
 * → cantidad → fecha → características de la categoría → tallas → nota.
 * Cotiza con el precio de catálogo o con el especial del cliente (y le suma
 * el IVA y el redondeo que pide el taller, con `ImpuestoDelPedido`, el mismo
 * cálculo del registro) y, al confirmar, registra el pedido (`RegistradorDePedidos`).
 *
 * Registrar pide `pedidos.gestionar`; ver precios, `pedidos.ver_precios`;
 * fijar o quitar el precio especial del cliente, `clientes.gestionar`.
 */
class NuevoPedido extends Component
{
    /** Tallas que vienen marcadas si el servicio las ofrece. */
    private const TALLAS_SUGERIDAS = ['S', 'M', 'L'];

    private const CANTIDAD_MAXIMA = 1_000_000;

    #[Locked]
    public string $uuid = '';

    /** Uuid de la categoría elegida. */
    public string $categoria = '';

    /** Uuid del servicio elegido. */
    public string $servicio = '';

    public string $cantidad = '';

    public string $fecha = '';

    /** @var array<string, string> clave de la característica → lo que se pide */
    public array $caracteristicas = [];

    /** @var list<string> */
    public array $tallas = [];

    public string $nota = '';

    /** Se acordó un precio especial para este cliente y este servicio. */
    public bool $ajuste = false;

    public int $especialCentavos = 0;

    /** La persona ya eligió una fecha: cambiar de servicio no la pisa. */
    #[Locked]
    public bool $fechaElegida = false;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('pedidos.gestionar');
    }

    public function mount(string $uuid): void
    {
        $this->uuid = $uuid;
        $this->cliente(); // 404 si no es un cliente de este taller

        $primera = $this->categorias->first();

        $this->categoria = $primera?->uuid ?? '';
        $this->elegirServicio($primera?->servicios->first());
    }

    public function cerrar(): void
    {
        $this->dispatch('cerrar-panel');
    }

    public function updatedCategoria(): void
    {
        $categoria = $this->categorias->firstWhere('uuid', $this->categoria) ?? $this->categorias->first();

        $this->categoria = $categoria?->uuid ?? '';
        $this->elegirServicio($categoria?->servicios->first());
    }

    public function updatedServicio(): void
    {
        $this->elegirServicio($this->servicioElegido() ?? $this->categorias->firstWhere('uuid', $this->categoria)?->servicios->first());
    }

    public function updatedFecha(): void
    {
        $this->fechaElegida = true;
    }

    /**
     * «Ajustar precio para este cliente» / «Usar el precio de catálogo».
     */
    public function alternarAjuste(PrecioDeServicio $precios, PreciosDeCliente $guardados): void
    {
        $this->authorize('clientes.gestionar');

        $servicio = $this->servicioElegido();

        if ($servicio === null) {
            return;
        }

        $this->ajuste = ! $this->ajuste;
        $this->especialCentavos = $this->ajuste
            ? ($guardados->de($this->cliente(), $servicio) ?? $precios->deCatalogo($servicio, max(1, $this->cantidadElegida())) ?? 0)
            : 0;
        $this->resetValidation('especialCentavos');
    }

    public function registrar(PedidoDesdeCliente $pedidos): void
    {
        $this->authorize('pedidos.gestionar');

        $servicio = $this->servicioElegido();

        if ($servicio === null) {
            $this->addError('servicio', 'Elegí un servicio activo del catálogo.');

            return;
        }

        $this->validate([
            'cantidad' => ['required', 'integer', 'min:1', 'max:'.self::CANTIDAD_MAXIMA],
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->hoy->toDateString()],
            'nota' => ['nullable', 'string', 'max:500'],
            'caracteristicas.*' => ['nullable', 'string', 'max:120'],
        ], [
            'cantidad.required' => 'Poné cuántas piezas son.',
            'cantidad.integer' => 'La cantidad tiene que ser un número entero.',
            'cantidad.min' => 'La cantidad tiene que ser al menos 1.',
            'cantidad.max' => 'Esa cantidad es demasiado grande.',
            'fecha.required' => 'Elegí la fecha de entrega.',
            'fecha.date_format' => 'Esa fecha no se ve bien. Revisala.',
            'fecha.after_or_equal' => 'La fecha de entrega no puede ser anterior a hoy.',
            'nota.max' => 'La nota no puede tener más de :max caracteres.',
            'caracteristicas.*.max' => 'Cada dato del arte puede tener hasta :max caracteres.',
        ]);

        $puedeFijarPrecio = Gate::allows('clientes.gestionar');
        $claves = $this->categorias->firstWhere('id', $servicio->categoria_id)?->caracteristicas->pluck('clave')->all() ?? [];

        $pedido = $pedidos->registrar(
            Auth::user(),
            $this->cliente(),
            $servicio,
            (int) $this->cantidad,
            CarbonImmutable::createFromFormat('Y-m-d', $this->fecha, $this->hoy->getTimezone())->startOfDay(),
            array_intersect_key($this->caracteristicas, array_flip($claves)),
            array_values(array_intersect($this->tallas, $servicio->tallas)),
            trim($this->nota) === '' ? null : trim($this->nota),
            $puedeFijarPrecio,
            $puedeFijarPrecio && $this->ajuste ? $this->especialCentavos : null,
        );

        $this->dispatch('pedido-registrado', numero: $pedido->etiquetaNumero());
    }

    /**
     * Las categorías con servicios activos, con sus escalas y características.
     *
     * @return Collection<int, Categoria>
     */
    #[Computed]
    public function categorias(): Collection
    {
        return app(OpcionesDePedido::class)->categorias();
    }

    /**
     * Hoy, en la zona horaria del taller.
     */
    #[Computed]
    public function hoy(): CarbonImmutable
    {
        return CarbonImmutable::now(app(ContextoTaller::class)->taller()?->zona_horaria ?? config('app.timezone'))->startOfDay();
    }

    public function render(PrecioDeServicio $precios, PreciosDeCliente $guardados, VisibilidadDeMontos $visibilidad, ImpuestoDelPedido $impuesto): View
    {
        $usuario = Auth::user();
        $cliente = $this->cliente();
        $categoria = $this->categorias->firstWhere('uuid', $this->categoria);
        $servicio = $this->servicioElegido();

        return view('livewire.taller.clientes.nuevo-pedido', [
            'cliente' => $cliente,
            'categoriaElegida' => $categoria,
            'servicioElegido' => $servicio,
            'categorias' => $this->categorias->pluck('nombre', 'uuid')->all(),
            'servicios' => $categoria?->servicios->pluck('nombre', 'uuid')->all() ?? [],
            'conPrecios' => $visibilidad->montos($usuario),
            'puedeAjustar' => $usuario->can('clientes.gestionar'),
            'cotizacion' => $servicio === null ? null : $this->cotizar($servicio, $cliente, $precios, $guardados, $impuesto),
        ]);
    }

    /**
     * Deja elegido el servicio con sus valores de partida: el precio especial
     * que ya tiene el cliente, las tallas de costumbre y la entrega sugerida.
     */
    private function elegirServicio(?Servicio $servicio): void
    {
        if ($servicio === null) {
            $this->servicio = '';

            return;
        }

        $guardado = app(PreciosDeCliente::class)->de($this->cliente(), $servicio);

        $this->servicio = $servicio->uuid;
        $this->ajuste = $guardado !== null;
        $this->especialCentavos = $guardado ?? 0;
        $this->tallas = array_values(array_intersect(self::TALLAS_SUGERIDAS, $servicio->tallas));
        $this->resetValidation(['especialCentavos', 'servicio']);

        if (! $this->fechaElegida) {
            $this->fecha = app(OpcionesDePedido::class)->entregaSugerida($servicio, $this->hoy)->toDateString();
        }
    }

    /**
     * Precio de catálogo, precio que se aplica y qué tan lejos queda uno del otro.
     *
     * `chip` es el texto que dice cuánto se aparta el precio especial del de catálogo y su tono
     * (neutro, descuento o aumento).
     *
     * `subtotal` es cantidad × precio aplicado; `total` es lo que debe el cliente (con el IVA y el redondeo
     * del taller) y `desglose` explica la diferencia.
     *
     * @return array{catalogo: int|null, aplicado: int|null, especial: bool, chip: array{texto: string, tono: string}, subtotal: int|null, desglose: DesgloseDeTotal|null, total: int|null, cantidad: int, separaIva: bool, etiquetaDeIva: string}
     */
    private function cotizar(Servicio $servicio, Cliente $cliente, PrecioDeServicio $precios, PreciosDeCliente $guardados, ImpuestoDelPedido $impuesto): array
    {
        $cantidad = $this->cantidadElegida();
        // Sin cantidad todavía, el catálogo se enseña con la primera escala.
        $catalogo = $precios->deCatalogo($servicio, $cantidad > 0 ? $cantidad : (int) ($servicio->escalas->first()?->desde ?? 1));

        // Quien no puede fijar precios cotiza con el que ya tiene guardado el cliente.
        $guardado = $guardados->de($cliente, $servicio);
        $ajuste = Gate::allows('clientes.gestionar') ? $this->ajuste : $guardado !== null;
        $especial = Gate::allows('clientes.gestionar') ? $this->especialCentavos : (int) $guardado;

        $conEspecial = $ajuste && $especial > 0;
        $aplicado = $conEspecial ? $especial : $catalogo;
        $subtotal = $cantidad > 0 && $aplicado !== null ? $precios->total($cantidad, $aplicado) : null;
        $taller = app(ContextoTaller::class)->taller();
        $desglose = $subtotal === null || $taller === null ? null : $impuesto->paraTaller($taller, $subtotal);

        return [
            'catalogo' => $catalogo,
            'aplicado' => $aplicado,
            'especial' => $conEspecial,
            'chip' => self::chipDeVariacion($conEspecial, $catalogo === null ? null : $precios->variacionContraCatalogo($catalogo, $especial)),
            'subtotal' => $subtotal,
            'desglose' => $desglose,
            'total' => $desglose?->totalCentavos,
            'cantidad' => $cantidad,
            'separaIva' => $taller !== null && $impuesto->separaIva($taller),
            'etiquetaDeIva' => ImpuestoDelPedido::etiquetaDeIva((string) ($taller?->iva_porcentaje ?? ImpuestoDelPedido::PORCENTAJE_POR_OMISION)),
        ];
    }

    /**
     * @return array{texto: string, tono: string}
     */
    private static function chipDeVariacion(bool $conEspecial, ?int $variacion): array
    {
        return match (true) {
            ! $conEspecial => ['texto' => 'Poné el precio acordado con este cliente', 'tono' => 'neutro'],
            $variacion === null => ['texto' => 'Este servicio no tiene precio de catálogo para esa cantidad', 'tono' => 'neutro'],
            $variacion === 0 => ['texto' => 'Igual que el precio de catálogo', 'tono' => 'neutro'],
            $variacion < 0 => ['texto' => 'Descuento de '.abs($variacion).'% sobre catálogo', 'tono' => 'descuento'],
            default => ['texto' => "Aumento de {$variacion}% sobre catálogo", 'tono' => 'aumento'],
        };
    }

    private function servicioElegido(): ?Servicio
    {
        return $this->categorias->firstWhere('uuid', $this->categoria)?->servicios->firstWhere('uuid', $this->servicio);
    }

    private function cantidadElegida(): int
    {
        $cantidad = trim($this->cantidad);

        return ctype_digit($cantidad) ? min((int) $cantidad, self::CANTIDAD_MAXIMA) : 0;
    }

    private function cliente(): Cliente
    {
        return Cliente::query()->where('uuid', $this->uuid)->firstOrFail();
    }
}
