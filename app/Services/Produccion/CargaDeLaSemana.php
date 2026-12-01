<?php

namespace App\Services\Produccion;

use App\Models\Produccion\Maquina;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Las horas programadas de una semana contra las que el taller tiene: por
 * día (contra el horario de producción), por máquina (contra sus horas por
 * semana por unidad) y por técnica. Cuenta los trabajos que ya tienen máquina
 * y día, sin importar si van pendientes o terminados.
 *
 * Es lo que consultan la agenda para dibujar las barras y el programador para
 * sugerir dónde acomodar un trabajo.
 */
final class CargaDeLaSemana
{
    /** @var array<string, int> Fecha (Y-m-d) → horas. */
    private array $porDia = [];

    /** @var array<int, int> Id de máquina → horas. */
    private array $porMaquina = [];

    /** @var array<int, int> Id de técnica → horas. */
    private array $porTecnica = [];

    /**
     * @param  Collection<int, Maquina>  $maquinas  Todas las del taller, activas o no.
     * @param  iterable<object{maquina_id: int|null, fecha: CarbonInterface|string|null, horas: int}>  $trabajos
     */
    public function __construct(
        public readonly CalendarioSemana $semana,
        public readonly CalendarioHorario $horario,
        public readonly Collection $maquinas,
        iterable $trabajos,
    ) {
        $tecnicas = $maquinas->pluck('tecnica_id', 'id');

        foreach ($trabajos as $trabajo) {
            if ($trabajo->maquina_id === null || $trabajo->fecha === null) {
                continue;
            }

            $dia = $trabajo->fecha instanceof CarbonInterface ? $trabajo->fecha->toDateString() : substr((string) $trabajo->fecha, 0, 10);
            $horas = (int) $trabajo->horas;

            $this->porDia[$dia] = ($this->porDia[$dia] ?? 0) + $horas;
            $this->porMaquina[$trabajo->maquina_id] = ($this->porMaquina[$trabajo->maquina_id] ?? 0) + $horas;

            if (($tecnica = $tecnicas->get($trabajo->maquina_id)) !== null) {
                $this->porTecnica[$tecnica] = ($this->porTecnica[$tecnica] ?? 0) + $horas;
            }
        }
    }

    /**
     * Suma un trabajo recién acomodado, para sugerir el siguiente con la carga ya actualizada.
     */
    public function registrar(Maquina $maquina, CarbonInterface $dia, int $horas): void
    {
        $fecha = $dia->toDateString();

        $this->porDia[$fecha] = ($this->porDia[$fecha] ?? 0) + $horas;
        $this->porMaquina[$maquina->getKey()] = ($this->porMaquina[$maquina->getKey()] ?? 0) + $horas;
        $this->porTecnica[$maquina->tecnica_id] = ($this->porTecnica[$maquina->tecnica_id] ?? 0) + $horas;
    }

    /**
     * Horas por semana que suma una máquina: las de una unidad por las unidades que hay.
     */
    public static function capacidadDeMaquina(Maquina $maquina): int
    {
        return (int) $maquina->horas_por_semana * $maquina->cantidad;
    }

    public function capacidadDelDia(CarbonInterface $dia): int
    {
        return $this->horario->horasDelDia($dia);
    }

    public function horasDelDia(CarbonInterface $dia): int
    {
        return $this->porDia[$dia->toDateString()] ?? 0;
    }

    public function capacidadSemanal(): int
    {
        return $this->horario->semanal();
    }

    public function horasProgramadas(): int
    {
        return array_sum($this->porDia);
    }

    public function horasDeMaquina(Maquina $maquina): int
    {
        return $this->porMaquina[$maquina->getKey()] ?? 0;
    }

    public function horasDeTecnica(int $tecnicaId): int
    {
        return $this->porTecnica[$tecnicaId] ?? 0;
    }

    /**
     * Horas por semana de las máquinas disponibles de una técnica (las que
     * están en mantenimiento no suman).
     */
    public function capacidadDeTecnica(int $tecnicaId): int
    {
        return (int) $this->maquinas
            ->filter(static fn (Maquina $maquina): bool => $maquina->activa && $maquina->tecnica_id === $tecnicaId)
            ->sum(static fn (Maquina $maquina): int => self::capacidadDeMaquina($maquina));
    }

    /**
     * Las máquinas en las que se puede programar, de una técnica o de todas.
     *
     * @return Collection<int, Maquina>
     */
    public function maquinasActivas(?int $tecnicaId = null): Collection
    {
        return $this->maquinas->filter(
            static fn (Maquina $maquina): bool => $maquina->activa && ($tecnicaId === null || $maquina->tecnica_id === $tecnicaId),
        )->values();
    }
}
