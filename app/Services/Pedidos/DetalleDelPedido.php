<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Models\Finanzas\Pago;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use Illuminate\Support\Str;

/**
 * Arma lo que muestra el detalle de un pedido: la especificación, el
 * arte, el mockup, la línea de tiempo y las tarjetas laterales, ya como
 * texto listo para la pantalla. Solo lee. Lo que es dinero (saldo, costos y
 * margen) solo se calcula con `pedidos.ver_precios`, y la tarjeta del
 * cliente con `clientes.ver`.
 */
final class DetalleDelPedido
{
    /**
     * El pedido con todo lo que el detalle necesita; 404 si no existe, es de
     * otro taller o la persona no lo tiene asignado.
     */
    public function cargar(Usuario $usuario, string $uuid): Pedido
    {
        return Pedido::query()->visiblesPara($usuario)
            ->with([
                'cliente', 'creadoPor',
                'items.servicio.categoria.tecnica', 'items.servicio.categoria.caracteristicas', 'items.archivos',
                'historial.usuario',
                'mockups' => fn ($mockups) => $mockups->orderByDesc('version'),
            ])
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /**
     * @return array{
     *     cliente: array<string, mixed>|null,
     *     especificaciones: list<list<array{etiqueta: string, valor: string}>>,
     *     arte: list<array{uuid: string, nombre: string, detalle: string}>,
     *     mockup: array<string, mixed>,
     *     historial: list<array{etiqueta: string, meta: string, estado: string}>,
     *     asignacion: list<array{etiqueta: string, valor: string, icono: string}>,
     *     costos: list<array{etiqueta: string, valor: string, total: bool}>|null,
     * }
     */
    public function para(Pedido $pedido, Usuario $usuario, PlazoDeEntrega $plazo): array
    {
        $verPrecios = $usuario->can('pedidos.ver_precios');

        return [
            'cliente' => $usuario->can('clientes.ver') ? $this->cliente($pedido, $verPrecios) : null,
            'especificaciones' => $pedido->items->map(fn (PedidoItem $item): array => $this->especificacion($item))->all(),
            'arte' => $pedido->items->flatMap(fn (PedidoItem $item) => $item->archivos)
                ->map(fn ($archivo): array => ['uuid' => $archivo->uuid, 'nombre' => $archivo->nombre, 'detalle' => 'Arte final · '.$archivo->tamanoLegible()])
                ->values()->all(),
            'mockup' => $this->mockup($pedido, $plazo),
            'historial' => $this->historial($pedido, $plazo),
            'asignacion' => $this->asignacion($pedido),
            'costos' => $verPrecios ? $this->costos($pedido) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cliente(Pedido $pedido, bool $verPrecios): array
    {
        $cliente = $pedido->cliente;
        $propios = Pedido::query()->where('cliente_id', $cliente->getKey())->whereNotIn('estado', EstadoPedido::descartados());

        $datos = [
            ['etiqueta' => 'Pedidos anteriores', 'valor' => (string) $propios->clone()->whereKeyNot($pedido->getKey())->count()],
            ['etiqueta' => 'Forma de pago', 'valor' => $cliente->formaDePago()->etiqueta()],
        ];

        if ($verPrecios) {
            $cobrado = Pago::query()->vigentes()->whereIn('pedido_id', $propios->clone()->select('id'))->sum('monto_centavos');
            $datos[] = ['etiqueta' => 'Saldo pendiente', 'valor' => Moneda::formato(max(0, (int) $propios->clone()->sum('total_centavos') - (int) $cobrado))];
        }

        return [
            'nombre' => $cliente->nombre,
            'iniciales' => $cliente->iniciales(),
            'contacto' => collect([$cliente->contacto, $cliente->telefono])->filter()->implode(' · '),
            'datos' => $datos,
        ];
    }

    /**
     * @return list<array{etiqueta: string, valor: string}>
     */
    private function especificacion(PedidoItem $item): array
    {
        $categoria = $item->servicio?->categoria;
        $filas = [
            ['etiqueta' => 'Técnica', 'valor' => $item->tecnica_detalle ?? $categoria?->tecnica?->nombre ?? $categoria?->nombre ?? '—'],
            ['etiqueta' => 'Producto', 'valor' => $item->descripcion],
            ['etiqueta' => 'Cantidad', 'valor' => number_format($item->cantidad).($item->cantidad === 1 ? ' pieza' : ' piezas')],
        ];

        $etiquetas = $categoria?->caracteristicas->pluck('etiqueta', 'clave') ?? collect();

        foreach (($item->especificacion ?? []) as $clave => $valor) {
            if (filled($valor)) {
                $filas[] = ['etiqueta' => $etiquetas[$clave] ?? Str::headline((string) $clave), 'valor' => (string) $valor];
            }
        }

        // jsonb no conserva el orden de las claves: se ordenan como las ofrece el servicio (XS, S, M…).
        $orden = $item->servicio === null ? [] : ($item->servicio->tallas !== [] ? array_values($item->servicio->tallas) : $item->servicio->tipo()->tallas());
        $tallas = collect($item->tallas ?? [])
            ->filter(fn ($cantidad): bool => (int) $cantidad > 0)
            ->sortBy(fn ($cantidad, $talla): int => (int) array_search((string) $talla, $orden, true));

        if ($tallas->isNotEmpty()) {
            $filas[] = ['etiqueta' => 'Tallas', 'valor' => $tallas->map(fn ($cantidad, $talla): string => "{$talla} {$cantidad}")->implode(' · ')];
        }

        return $filas;
    }

    /**
     * La versión más reciente del mockup y lo que se puede hacer con ella.
     *
     * @return array<string, mixed>
     */
    private function mockup(Pedido $pedido, PlazoDeEntrega $plazo): array
    {
        /** @var Mockup|null $version */
        $version = $pedido->mockups->first();

        if ($version === null) {
            return [
                'id' => null, 'version' => null, 'estado' => null, 'etiqueta' => 'Sin mockup', 'bg' => '#F4F8F8', 'fg' => '#667A7E',
                'nota' => 'Todavía no hay mockup. Subí el primero y mandáselo al cliente para que lo apruebe antes de mandar a producción.',
                'tieneImagen' => false, 'esperando' => false,
            ];
        }

        $colores = $version->estado->colores();

        return [
            'id' => $version->id,
            'version' => $version->version,
            'estado' => $version->estado,
            'etiqueta' => $version->estado->etiqueta(),
            ...$colores,
            'nota' => match (true) {
                $version->estado === EstadoMockup::Aprobado => 'El cliente aprobó esta versión'.($version->aprobado_at !== null ? ' el '.$plazo->fechaLarga($version->aprobado_at) : '').'. Si cambia algo del arte hay que mandar un mockup nuevo.',
                $version->estado === EstadoMockup::Rechazado => 'El cliente pidió cambios en esta versión. Subí una nueva y volvé a mandársela.',
                $version->enviado_at !== null => 'Se lo mandaste al cliente el '.$plazo->fechaLarga($version->enviado_at).'. Cuando te responda, registrá su aprobación.',
                default => 'Mandale el mockup al cliente para que lo apruebe antes de mandar a producción. Así evitás reprocesos.',
            },
            'tieneImagen' => $version->archivo_ruta !== null,
            'esperando' => $version->estado === EstadoMockup::EsperandoAprobacion,
        ];
    }

    /**
     * La línea de tiempo: lo que pasó (el último paso, resaltado mientras el
     * pedido sigue abierto) y, si todavía no se entrega, el paso que falta.
     *
     * @return list<array{etiqueta: string, meta: string, estado: string}>
     */
    private function historial(Pedido $pedido, PlazoDeEntrega $plazo): array
    {
        $abierto = in_array($pedido->estado, EstadoPedido::enCurso(), true) && $pedido->entregado_at === null;
        $ultimo = $pedido->historial->count() - 1;

        $pasos = $pedido->historial->map(fn ($paso, int $posicion): array => [
            'etiqueta' => $paso->etiqueta,
            'meta' => collect([$plazo->momento($paso->ocurrido_at), $paso->detalle, $paso->usuario?->nombre])->filter()->implode(' · '),
            'estado' => $abierto && $posicion === $ultimo ? 'actual' : 'hecho',
        ])->all();

        if ($abierto) {
            $texto = $plazo->texto($pedido);
            $pasos[] = [
                'etiqueta' => 'Entrega',
                'meta' => $plazo->estaVencido($pedido) ? 'Debía entregarse el '.$plazo->fechaCorta($pedido->fecha_entrega) : 'Programada para '.(preg_match('/^\d/', $texto) === 1 ? 'el ' : '').lcfirst($texto),
                'estado' => 'pendiente',
            ];
        }

        return $pasos;
    }

    /**
     * Máquina, estación y responsable del trabajo programado, si lo hay.
     *
     * @return list<array{etiqueta: string, valor: string, icono: string}>
     */
    private function asignacion(Pedido $pedido): array
    {
        $trabajo = Programacion::query()->where('pedido_id', $pedido->getKey())->orderBy('fecha')->orderBy('id')->first();
        $maquina = $trabajo?->maquina_id !== null ? Maquina::withTrashed()->find($trabajo->maquina_id) : null;
        $responsable = $trabajo?->responsable_id !== null ? Usuario::withTrashed()->find($trabajo->responsable_id) : null;

        return [
            ['etiqueta' => 'Máquina', 'valor' => $maquina?->nombre ?? 'Sin asignar', 'icono' => 'maquinas'],
            [
                'etiqueta' => 'Estación y responsable',
                'valor' => collect([$trabajo?->estacion !== null ? 'Estación '.$trabajo->estacion : null, $responsable?->nombre])->filter()->implode(' · ') ?: 'Sin asignar',
                'icono' => 'persona',
            ],
        ];
    }

    /**
     * Costos y margen. Si el pedido se registró con IVA por separado, el precio se
     * parte en lo que es del taller (sin IVA) y el IVA, y el margen se mide sobre
     * lo primero: el IVA no es ganancia, se le entrega al fisco.
     *
     * @return list<array{etiqueta: string, valor: string, total: bool}>
     */
    private function costos(Pedido $pedido): array
    {
        $materiales = $pedido->costo_materiales_centavos;
        $manoDeObra = $pedido->costo_mano_obra_centavos;
        $conocidos = $materiales !== null && $manoDeObra !== null;
        $precio = $pedido->total_centavos - $pedido->iva_centavos;
        $margen = $precio - ($materiales ?? 0) - ($manoDeObra ?? 0);

        $filas = [
            ['etiqueta' => 'Materiales', 'valor' => $materiales !== null ? Moneda::formato($materiales) : '—', 'total' => false],
            ['etiqueta' => 'Mano de obra', 'valor' => $manoDeObra !== null ? Moneda::formato($manoDeObra) : '—', 'total' => false],
        ];

        if ($pedido->iva_centavos > 0) {
            array_push(
                $filas,
                ['etiqueta' => 'Precio sin IVA', 'valor' => Moneda::formato($precio), 'total' => false],
                ['etiqueta' => ImpuestoDelPedido::etiquetaDeIva($pedido->iva_porcentaje), 'valor' => Moneda::formato($pedido->iva_centavos), 'total' => false],
                ['etiqueta' => 'Total con IVA', 'valor' => Moneda::formato($pedido->total_centavos), 'total' => false],
            );
        } else {
            $filas[] = ['etiqueta' => 'Precio al cliente', 'valor' => Moneda::formato($pedido->total_centavos), 'total' => false];
        }

        $filas[] = [
            'etiqueta' => 'Margen',
            'valor' => $conocidos ? Moneda::formato($margen).($precio > 0 ? ' · '.round($margen / $precio * 100).'%' : '') : '—',
            'total' => true,
        ];

        return $filas;
    }
}
