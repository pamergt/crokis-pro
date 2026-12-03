<?php

namespace App\Services\Produccion;

use App\Enums\EstadoPedido;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Ventas\PedidoItem;
use App\Services\Produccion\Capacidad\CapacidadDeTecnica;
use App\Services\Produccion\Capacidad\PanelDeCapacidad;
use App\Services\Produccion\Capacidad\ResumenDeMaquinas;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Cálculos de capacidad de un taller: lo que suma cada máquina, lo que el
 * taller declara por técnica, lo que realmente sale y con cuál de los dos
 * números hay que programar.
 *
 * Es la API que usa Producción para cargar la semana: `panel()` entrega la
 * capacidad de cada técnica y `vigentePorTecnica()` solo las piezas por
 * semana con las que programar. Todo es de un taller, el que se pasa.
 */
final class CapacidadDeMaquinas
{
    /** Semanas completas que mira la medición de la capacidad real. */
    public const SEMANAS_DE_MEDICION = 4;

    /** Semanas de esas cuatro en que tiene que haber trabajo terminado para fiarse de la medición. */
    public const SEMANAS_CON_DATOS = 3;

    /** Cuánto sube o baja cada toque de «+» y «−» en la capacidad declarada. */
    public const PASO_DE_AJUSTE = 50;

    public const MINIMO_DECLARADO = 50;

    /**
     * Piezas por semana que suma un tipo de máquina: rendimiento × horas × unidades.
     */
    public static function deMaquina(?int $piezasPorHora, ?int $horasPorSemana, int $cantidad): int
    {
        return ($piezasPorHora ?? 0) * ($horasPorSemana ?? 0) * $cantidad;
    }

    /**
     * Cifras de cabecera: máquinas, unidades, activas y técnicas con una máquina
     * disponible, de las técnicas de la línea del taller (textil, gráfica o ambas).
     */
    public function resumen(Taller $taller): ResumenDeMaquinas
    {
        $cifras = Maquina::query()
            ->join('catalogo.tecnicas', 'catalogo.tecnicas.id', '=', 'produccion.maquinas.tecnica_id')
            ->where('produccion.maquinas.taller_id', $taller->getKey())
            ->whereIn('catalogo.tecnicas.clave', TiposDeMaquina::tecnicas())
            ->toBase()
            ->selectRaw(
                'count(*) as maquinas, coalesce(sum(produccion.maquinas.cantidad), 0) as unidades, '
                .'count(*) filter (where produccion.maquinas.activa) as activas, '
                .'count(distinct produccion.maquinas.tecnica_id) filter (where produccion.maquinas.activa) as tecnicas, '
                ."coalesce(string_agg(distinct catalogo.tecnicas.clave, ','), '') as claves"
            )
            ->first();

        return new ResumenDeMaquinas(
            maquinas: (int) $cifras->maquinas,
            unidades: (int) $cifras->unidades,
            activas: (int) $cifras->activas,
            tecnicasActivas: (int) $cifras->tecnicas,
            tecnicasTotales: TiposDeMaquina::totalDeLaLinea($cifras->claves === '' ? [] : explode(',', $cifras->claves)),
        );
    }

    /**
     * La capacidad de cada técnica que tiene máquinas o una capacidad
     * declarada, en el orden del catálogo. Cuatro consultas, sin importar
     * cuántas técnicas o máquinas haya.
     */
    public function panel(Taller $taller): PanelDeCapacidad
    {
        $tecnicas = TiposDeMaquina::tecnicasDisponibles(soloActivas: false);
        $capacidades = CapacidadTecnica::query()->where('taller_id', $taller->getKey())->get()->keyBy('tecnica_id');
        $maquinas = Maquina::query()
            ->where('taller_id', $taller->getKey())
            ->orderBy('id')
            ->get(['id', 'tecnica_id', 'nombre', 'activa', 'piezas_por_hora', 'horas_por_semana', 'cantidad'])
            ->groupBy('tecnica_id');
        $medidas = $this->medidaReal($taller);

        $capacidadesDeTecnica = [];

        foreach ($tecnicas as $tecnica) {
            $capacidad = $capacidades->get($tecnica->getKey());
            $propias = $maquinas->get($tecnica->getKey(), collect());

            if ($capacidad === null && $propias->isEmpty()) {
                continue;
            }

            $capacidadesDeTecnica[] = new CapacidadDeTecnica(
                clave: $tecnica->clave,
                tecnica: $tecnica->nombre,
                declarada: $capacidad?->declarada_piezas_semana ?? self::declaradaDe($propias->where('activa', true)),
                real: $medidas[$tecnica->getKey()] ?? $capacidad?->real_piezas_semana,
                maquinas: $propias->pluck('nombre')->all(),
                paradas: $propias->where('activa', false)->count(),
                limites: $capacidad?->limites ?? [],
            );
        }

        return new PanelDeCapacidad($capacidadesDeTecnica);
    }

    /**
     * Piezas por semana con las que Producción debe programar cada técnica
     * (la real si hay una máquina parada o lo declarado no se cumple, la
     * declarada si no). Solo trae las técnicas que tienen capacidad.
     *
     * @return array<string, int> Clave de la técnica → piezas por semana.
     */
    public function vigentePorTecnica(Taller $taller): array
    {
        $vigentes = [];

        foreach ($this->panel($taller)->tecnicas as $capacidad) {
            $vigentes[$capacidad->clave] = $capacidad->vigente();
        }

        return $vigentes;
    }

    /**
     * Con qué arranca la capacidad declarada de una técnica que todavía no
     * tiene una: lo que suman sus máquinas disponibles, de a 50 y no menos de 50.
     */
    public function declaradaInicial(Taller $taller, int $tecnicaId): int
    {
        return self::declaradaDe(
            Maquina::query()
                ->where('taller_id', $taller->getKey())
                ->where('tecnica_id', $tecnicaId)
                ->where('activa', true)
                ->get(['id', 'piezas_por_hora', 'horas_por_semana', 'cantidad'])
        );
    }

    /**
     * Lo que dice el recuadro «Qué habilita esta máquina» del editor: sale
     * de los campos que la persona va llenando.
     *
     * @param  list<array{0: string, 1: string}>  $especificaciones  Pares etiqueta/valor.
     * @return list<string>
     */
    public function queHabilita(string $tecnica, int $cantidad, array $especificaciones, int $capacidad): array
    {
        $colores = self::especificacion($especificaciones, '/color|hilo|tono/u');
        $area = self::especificacion($especificaciones, '/área|area|ancho|formato/u');
        $puestos = self::especificacion($especificaciones, '/estacion|cabezal/u');
        $tecnica = mb_strtolower($tecnica);

        $habilita = ["Técnica de {$tecnica} disponible en tu catálogo y en tus cotizaciones."];

        if ($colores !== null) {
            $habilita[] = 'Diseños de hasta '.mb_strtolower($colores).' en esta técnica.';
        }

        if ($area !== null) {
            $habilita[] = "Arte de hasta {$area} por pieza.";
        }

        $habilita[] = $cantidad > 1
            ? "{$cantidad} estaciones para asignar trabajos en paralelo".($puestos !== null ? " · {$puestos} por unidad" : '').'.'
            : 'Una estación en la agenda'.($puestos !== null ? " con {$puestos} puestos de trabajo" : '').'.';

        $habilita[] = $capacidad > 0
            ? 'Suma '.number_format($capacidad)." piezas a tu capacidad semanal declarada de {$tecnica}."
            : 'Poné piezas por hora y horas por semana para calcular su capacidad.';

        return $habilita;
    }

    /**
     * Piezas por semana que salieron de verdad en las últimas cuatro semanas
     * completas, por técnica. Cuenta el trabajo terminado: las piezas de cada
     * pedido suman una sola vez a la técnica de la máquina donde se hizo
     * (misma regla que la carga de Inicio). Una técnica entra solo si hubo
     * trabajo terminado en al menos tres de esas semanas; sin eso la medición
     * no es de fiar y manda la que está guardada.
     *
     * @return array<int, int> `tecnica_id` → piezas por semana.
     */
    private function medidaReal(Taller $taller): array
    {
        $lunes = CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'))
            ->startOfWeek(CarbonInterface::MONDAY);
        $ventana = [$lunes->subWeeks(self::SEMANAS_DE_MEDICION)->toDateString(), $lunes->subDay()->toDateString()];

        $terminados = Programacion::query()
            ->join('produccion.maquinas', 'produccion.maquinas.id', '=', 'produccion.programaciones.maquina_id')
            ->where('produccion.programaciones.taller_id', $taller->getKey())
            ->where('produccion.programaciones.estado', 'terminada')
            ->whereBetween('produccion.programaciones.fecha', $ventana);

        $semanas = (clone $terminados)
            ->toBase()
            ->selectRaw("produccion.maquinas.tecnica_id, count(distinct date_trunc('week', produccion.programaciones.fecha)) as semanas")
            ->groupBy('produccion.maquinas.tecnica_id')
            ->pluck('semanas', 'tecnica_id')
            ->filter(static fn (mixed $conDatos): bool => (int) $conDatos >= self::SEMANAS_CON_DATOS);

        if ($semanas->isEmpty()) {
            return [];
        }

        $trabajos = $terminados
            ->whereIn('produccion.maquinas.tecnica_id', $semanas->keys()->all())
            ->select(['produccion.programaciones.pedido_id', 'produccion.maquinas.tecnica_id'])
            ->distinct();

        $piezas = PedidoItem::query()
            ->joinSub($trabajos, 'trabajos', 'trabajos.pedido_id', '=', 'ventas.pedido_items.pedido_id')
            ->join('ventas.pedidos', 'ventas.pedidos.id', '=', 'ventas.pedido_items.pedido_id')
            ->leftJoin('catalogo.servicios', 'catalogo.servicios.id', '=', 'ventas.pedido_items.servicio_id')
            ->leftJoin('catalogo.categorias', 'catalogo.categorias.id', '=', 'catalogo.servicios.categoria_id')
            ->whereNull('ventas.pedidos.deleted_at')
            ->whereNotIn('ventas.pedidos.estado', EstadoPedido::descartados())
            ->where(static function (Builder $tecnica): void {
                $tecnica->whereNull('catalogo.categorias.tecnica_id')
                    ->orWhereColumn('catalogo.categorias.tecnica_id', 'trabajos.tecnica_id');
            })
            ->groupBy('trabajos.tecnica_id')
            ->toBase()
            ->selectRaw('trabajos.tecnica_id, sum(ventas.pedido_items.cantidad) as piezas')
            ->pluck('piezas', 'tecnica_id');

        return $piezas
            ->map(static fn (mixed $total): int => (int) round((int) $total / self::SEMANAS_DE_MEDICION))
            ->all();
    }

    /**
     * @param  Collection<int, Maquina>  $disponibles
     */
    private static function declaradaDe(Collection $disponibles): int
    {
        $suma = $disponibles->sum(static fn (Maquina $maquina): int => $maquina->capacidadSemanal());

        return max(self::MINIMO_DECLARADO, (int) (round($suma / self::PASO_DE_AJUSTE) * self::PASO_DE_AJUSTE));
    }

    /**
     * Valor de la primera especificación cuya etiqueta coincide; nulo si no hay o está vacía.
     *
     * @param  list<array{0: string, 1: string}>  $especificaciones
     */
    private static function especificacion(array $especificaciones, string $patron): ?string
    {
        foreach ($especificaciones as [$etiqueta, $valor]) {
            if (preg_match($patron, mb_strtolower($etiqueta)) === 1) {
                return trim($valor) !== '' ? trim($valor) : null;
            }
        }

        return null;
    }
}
