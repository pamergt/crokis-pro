<?php

namespace App\Services\Catalogo;

use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use Illuminate\Support\Collection;

/**
 * «Cómo queda en la cotización»: con las escalas que se están editando (todavía
 * sin guardar), qué precio agarra una cantidad de prueba. El precio sale del
 * mismo contrato que usa Pedidos al cotizar (PrecioDeServicio).
 */
final class VistaPreviaDeCotizacion
{
    /** El precio por pieza más alto que acepta una escala (el mismo tope del formulario). */
    public const PRECIO_MAXIMO_CENTAVOS = 99_999_999;

    public function __construct(
        private readonly PrecioDeServicio $precios,
        private readonly EscalasDeServicio $escalas,
    ) {}

    /**
     * @param  list<array{desde: mixed, hasta: mixed, precio: mixed}>  $filas  las escalas del formulario, tal cual se escribieron
     * @return array{escala: string, precio: string, entrega: string, totalEtiqueta: string, total: string, aviso: string|null}
     */
    public function para(array $filas, mixed $cantidad, mixed $minimo, mixed $dias, bool $respetarMinimo): array
    {
        $cantidad = EscalasDeServicio::entero($cantidad) ?? 0;
        $minimo = EscalasDeServicio::entero($minimo) ?? 0;
        $dias = EscalasDeServicio::entero($dias);

        $escalas = $this->escalasDe($filas);
        $aplicada = $cantidad > 0 ? $this->escalas->que($escalas, $cantidad) : null;
        $precio = $cantidad > 0 ? $this->precios->deCatalogo((new Servicio)->setRelation('escalas', $escalas), $cantidad) : null;

        // Una escala sin precio todavía no cotiza: es igual a no tener escala.
        // (y uno por encima del tope que acepta el formulario tampoco: se avisa al guardar).
        $precio = $precio !== null && $precio > 0 && $precio <= self::PRECIO_MAXIMO_CENTAVOS ? $precio : null;

        return [
            'escala' => $aplicada === null ? 'Ninguna' : $this->escalas->etiqueta($aplicada),
            'precio' => $precio === null ? '—' : EscalasDeServicio::quetzales($precio),
            'entrega' => $dias === null ? 'Sin definir' : ($dias === 1 ? '1 día hábil' : "{$dias} días hábiles"),
            'totalEtiqueta' => 'Total '.($cantidad === 1 ? '1 pieza' : "{$cantidad} piezas"),
            'total' => $precio === null || $precio > intdiv(PHP_INT_MAX, max($cantidad, 1)) ? '—' : EscalasDeServicio::quetzales($this->precios->total($cantidad, $precio)),
            'aviso' => match (true) {
                $precio === null => 'Esa cantidad no cae en ninguna escala. Agregá una escala que la cubra o dejá la última sin tope.',
                $minimo > 0 && $cantidad < $minimo => "La cantidad mínima de este servicio es {$minimo} piezas.".($respetarMinimo ? ' No se puede cotizar menos.' : ''),
                default => null,
            },
        ];
    }

    /**
     * Las filas que ya se pueden interpretar: con «desde» válido.
     *
     * @param  list<array{desde: mixed, hasta: mixed, precio: mixed}>  $filas
     * @return Collection<int, EscalaPrecio>
     */
    private function escalasDe(array $filas): Collection
    {
        $escalas = [];

        foreach ($filas as $fila) {
            $desde = EscalasDeServicio::entero($fila['desde']);

            if ($desde !== null && $desde >= 1) {
                $escalas[] = new EscalaPrecio([
                    'desde' => $desde,
                    'hasta' => EscalasDeServicio::entero($fila['hasta']),
                    'precio_centavos' => max(0, (int) $fila['precio']),
                ]);
            }
        }

        return new Collection($escalas);
    }
}
