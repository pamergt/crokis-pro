<?php

namespace App\Services\Produccion;

use App\Models\Plataforma\Taller;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Una semana de la agenda, de lunes a domingo, en la zona horaria del taller.
 * La pantalla la guarda como el texto de su lunes (`2026-12-14`).
 */
final readonly class CalendarioSemana
{
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private const DIAS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

    private function __construct(public CarbonImmutable $lunes) {}

    /**
     * Hoy, a las 0:00, en la zona horaria del taller.
     */
    public static function hoyDe(Taller $taller): CarbonImmutable
    {
        return CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'))->startOfDay();
    }

    /**
     * La semana que contiene la fecha dada; con un texto vacío o inválido
     * (viene de la URL, no es de fiar) es la semana de `$hoy`.
     */
    public static function de(?string $texto, CarbonImmutable $hoy): self
    {
        $fecha = $hoy;

        if ($texto !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto) === 1) {
            try {
                $fecha = CarbonImmutable::createFromFormat('!Y-m-d', $texto, $hoy->getTimezone()) ?: $hoy;
            } catch (Throwable) {
                $fecha = $hoy;
            }

            // Una fecha imposible (2026-02-31) se desborda: no es la que se pidió.
            $fecha = $fecha->format('Y-m-d') === $texto ? $fecha : $hoy;
        }

        return new self($fecha->startOfDay()->startOfWeek(CarbonInterface::MONDAY));
    }

    public function domingo(): CarbonImmutable
    {
        return $this->lunes->addDays(6);
    }

    /**
     * Los siete días, de lunes a domingo.
     *
     * @return list<CarbonImmutable>
     */
    public function dias(): array
    {
        return array_map(fn (int $desplazamiento): CarbonImmutable => $this->lunes->addDays($desplazamiento), range(0, 6));
    }

    public function anterior(): self
    {
        return new self($this->lunes->subWeek());
    }

    public function siguiente(): self
    {
        return new self($this->lunes->addWeek());
    }

    public function esActual(CarbonImmutable $hoy): bool
    {
        return $this->lunes->equalTo($hoy->startOfDay()->startOfWeek(CarbonInterface::MONDAY));
    }

    public function contiene(CarbonInterface $dia): bool
    {
        return $dia->toDateString() >= $this->lunes->toDateString() && $dia->toDateString() <= $this->domingo()->toDateString();
    }

    /**
     * El texto que viaja en la URL.
     */
    public function clave(): string
    {
        return $this->lunes->toDateString();
    }

    /**
     * «Semana 15–21 sep», «Semana 29 sep–5 oct» o «Semana 28 dic–3 ene».
     */
    public function etiqueta(): string
    {
        $domingo = $this->domingo();
        $inicio = $this->lunes->day;
        $mesInicio = self::MESES[$this->lunes->month - 1];
        $mesFin = self::MESES[$domingo->month - 1];

        return $mesInicio === $mesFin
            ? "Semana {$inicio}–{$domingo->day} {$mesFin}"
            : "Semana {$inicio} {$mesInicio}–{$domingo->day} {$mesFin}";
    }

    /**
     * «Lun», «Mar»… el nombre corto de un día de la semana.
     */
    public static function nombreCorto(CarbonInterface $dia): string
    {
        return self::DIAS[$dia->dayOfWeekIso - 1];
    }

    /**
     * «14 dic».
     */
    public static function fechaCorta(CarbonInterface $dia): string
    {
        return $dia->day.' '.self::MESES[$dia->month - 1];
    }

    /**
     * «Lunes 14 dic», para los selectores y los avisos.
     */
    public static function nombreLargo(CarbonInterface $dia): string
    {
        $nombres = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

        return $nombres[$dia->dayOfWeekIso - 1].' '.$dia->day.' '.self::MESES[$dia->month - 1];
    }
}
