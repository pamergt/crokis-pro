<?php

namespace App\Services\Taller\Resumen;

use App\Models\Inventario\Insumo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Lo que muestra Inicio para una persona en su taller. Los datos ya vienen
 * limitados a lo que su rol puede ver: lo que no le corresponde llega nulo
 * o vacío.
 */
final readonly class Resumen
{
    /**
     * @param  CarbonImmutable  $ahora  Momento del cálculo, en la zona horaria del taller.
     * @param  bool  $sinPedidos  El taller todavía no registró ningún pedido.
     * @param  int  $avanceConfiguracion  De 0 a 100; solo se calcula para el taller sin pedidos.
     * @param  int  $entregasHoyConRetraso  Para hoy, con la hora de entrega ya vencida.
     * @param  int  $entregasSemanaVencidas  De esta semana, con la fecha ya pasada.
     * @param  CargaSemanal|null  $carga  Nulo si la persona no ve producción.
     * @param  IngresosDelMes|null  $ingresos  Nulo si la persona no ve finanzas.
     * @param  Collection<int, Insumo>  $insumosPorReponer  Vacío si la persona no ve inventario.
     * @param  list<string>  $clientesAtrasados  Clientes de los pedidos atrasados más viejos.
     * @param  int  $diasEsperandoMockup  Días desde que se mandó el mockup más viejo sin respuesta.
     * @param  list<EntregaProxima>  $entregas
     */
    public function __construct(
        public CarbonImmutable $ahora,
        public bool $sinPedidos,
        public int $avanceConfiguracion = 0,
        public int $pedidosActivos = 0,
        public int $pedidosNuevos = 0,
        public int $entregasHoy = 0,
        public int $entregasHoyConRetraso = 0,
        public int $entregasSemana = 0,
        public int $entregasSemanaVencidas = 0,
        public ?CargaSemanal $carga = null,
        public ?IngresosDelMes $ingresos = null,
        public Collection $insumosPorReponer = new Collection,
        public int $pedidosAtrasados = 0,
        public array $clientesAtrasados = [],
        public int $mockupsPorAprobar = 0,
        public int $diasEsperandoMockup = 0,
        public array $entregas = [],
    ) {}

    /**
     * «Maratón Xela y Rotulación Pérez», o «…, … y 2 más» cuando no caben todos.
     */
    public function quienesVanAtrasados(): string
    {
        $nombres = $this->clientesAtrasados;
        $resto = $this->pedidosAtrasados - count($nombres);

        if ($resto > 0) {
            $nombres[] = "{$resto} más";
        }

        return Arr::join($nombres, ', ', ' y ');
    }
}
