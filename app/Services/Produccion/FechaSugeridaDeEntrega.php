<?php

namespace App\Services\Produccion;

use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * La fecha de entrega que Pedidos puede sugerir al cotizar, según lo que el
 * taller tiene programado: el primer día en que, con la carga de la técnica
 * del servicio, cabe la producción.
 *
 * Cómo se calcula:
 *  1. Las horas que pide el pedido: sus piezas contra el ritmo de la técnica
 *     (la capacidad con la que Crokis programa, `CapacidadDeMaquinas::vigentePorTecnica()`,
 *     repartida en las horas de sus máquinas disponibles).
 *  2. Desde el día dado se recorren los días abiertos (los de horas de
 *     producción en el horario del taller). Cada día da lo que le queda libre a
 *     la técnica (su parte de las horas del día, menos lo programado en sus
 *     máquinas) sin pasar de lo que le queda libre al taller ese día. El día en
 *     que se completan las horas es en el que cabe la producción.
 *  3. La fecha nunca es anterior a los `dias_produccion` del servicio, contados
 *     en días abiertos del taller.
 *
 * Si no se puede estimar (la técnica no tiene máquinas disponibles o el taller
 * no tiene horario), se devuelve la fecha de los `dias_produccion` del servicio.
 * Solo cuenta lo ya programado: lo que está en la bandeja sin asignar todavía
 * no ocupa horas.
 */
final class FechaSugeridaDeEntrega
{
    /** Hasta cuántos días adelante se busca dónde cabe la producción. */
    private const HORIZONTE_EN_DIAS = 120;

    public function __construct(
        private readonly CapacidadDeMaquinas $capacidad,
        private readonly CargaDeProduccion $cargas,
    ) {}

    /**
     * @param  int  $cantidad  Piezas del pedido.
     * @param  CarbonInterface|null  $desde  Primer día en que se puede empezar; por defecto, hoy en la zona horaria del taller.
     */
    public function para(Servicio $servicio, int $cantidad, ?CarbonInterface $desde = null): CarbonImmutable
    {
        $taller = Taller::query()->findOrFail($servicio->taller_id);
        $inicio = $desde === null
            ? CalendarioSemana::hoyDe($taller)
            : CarbonImmutable::create($desde->year, $desde->month, $desde->day, 0, 0, 0, $taller->zona_horaria ?? config('app.timezone'));

        $horario = CalendarioHorario::de($taller);
        $minimo = $this->tras($inicio, max(1, $servicio->dias_produccion), $horario);

        $servicio->loadMissing('categoria.tecnica');
        $tecnica = $servicio->categoria?->tecnica;
        $maquinas = $this->cargas->maquinas($taller)
            ->filter(static fn (Maquina $maquina): bool => $maquina->activa && ($tecnica === null || $maquina->tecnica_id === $tecnica->getKey()))
            ->values();

        $horasDeLaTecnica = (int) $maquinas->sum(static fn (Maquina $maquina): int => CargaDeLaSemana::capacidadDeMaquina($maquina));
        $piezasPorSemana = $this->piezasPorSemana($taller, $tecnica?->clave, $maquinas);

        if ($horario->semanal() === 0 || $horasDeLaTecnica === 0 || $piezasPorSemana === 0) {
            return $minimo;
        }

        $horasDelPedido = max(1, (int) ceil($cantidad / ($piezasPorSemana / $horasDeLaTecnica)));
        $dia = $this->diaEnQueCabe($taller, $horario, $maquinas, $horasDeLaTecnica, $horasDelPedido, $inicio);

        return $dia !== null && $dia->greaterThan($minimo) ? $dia : $minimo;
    }

    /**
     * Piezas por semana con las que se programa la técnica; si no tiene una
     * capacidad cargada, lo que suman sus máquinas.
     *
     * @param  Collection<int, Maquina>  $maquinas
     */
    private function piezasPorSemana(Taller $taller, ?string $clave, Collection $maquinas): int
    {
        $vigente = $clave !== null ? ($this->capacidad->vigentePorTecnica($taller)[$clave] ?? 0) : 0;

        return $vigente > 0
            ? $vigente
            : (int) $maquinas->sum(static fn (Maquina $maquina): int => $maquina->capacidadSemanal());
    }

    /**
     * El primer día abierto, desde `$inicio`, en que las horas libres acumuladas
     * de la técnica alcanzan para las del pedido; nulo si no alcanzan en el horizonte.
     *
     * @param  Collection<int, Maquina>  $maquinas  Las de la técnica que están disponibles.
     */
    private function diaEnQueCabe(Taller $taller, CalendarioHorario $horario, Collection $maquinas, int $horasDeLaTecnica, int $horasDelPedido, CarbonImmutable $inicio): ?CarbonImmutable
    {
        $fin = $inicio->addDays(self::HORIZONTE_EN_DIAS);

        $consulta = Programacion::query()
            ->where('taller_id', $taller->getKey())
            ->asignadas()
            ->entre($inicio, $fin)
            ->dePedidoVigente();

        $delTaller = $this->horasPorDia(clone $consulta);
        $delTecnica = $this->horasPorDia($consulta->whereIn('maquina_id', $maquinas->modelKeys()));

        $faltan = (float) $horasDelPedido;
        $dia = $inicio;

        for ($i = 0; $i <= self::HORIZONTE_EN_DIAS; $i++, $dia = $dia->addDay()) {
            $horasDelDia = $horario->horasDelDia($dia);

            if ($horasDelDia === 0) {
                continue;
            }

            $fecha = $dia->toDateString();
            $libreDeLaTecnica = $horasDeLaTecnica * $horasDelDia / $horario->semanal() - ($delTecnica[$fecha] ?? 0);
            $libreDelTaller = $horasDelDia - ($delTaller[$fecha] ?? 0);
            $faltan -= max(0, min($libreDeLaTecnica, $libreDelTaller));

            if ($faltan <= 0) {
                return $dia;
            }
        }

        return null;
    }

    /**
     * @param  Builder<Programacion>  $consulta
     * @return array<string, int> Fecha (Y-m-d) → horas programadas.
     */
    private function horasPorDia(Builder $consulta): array
    {
        return $consulta
            ->toBase()
            ->selectRaw('fecha, sum(horas) as horas')
            ->groupBy('fecha')
            ->pluck('horas', 'fecha')
            ->mapWithKeys(static fn (mixed $horas, mixed $fecha): array => [substr((string) $fecha, 0, 10) => (int) $horas])
            ->all();
    }

    /**
     * El día en que se cumplen `$dias` días abiertos del taller contados desde `$inicio`.
     */
    private function tras(CarbonImmutable $inicio, int $dias, CalendarioHorario $horario): CarbonImmutable
    {
        // Un taller sin ningún día abierto cuenta los días hábiles de lunes a viernes.
        if ($horario->semanal() === 0) {
            return $inicio->addWeekdays($dias);
        }

        $dia = $inicio;

        for ($contados = 0; $contados < $dias;) {
            $dia = $dia->addDay();

            if ($horario->estaAbierto($dia)) {
                $contados++;
            }
        }

        return $dia;
    }
}
