<?php

namespace App\Services\Logistica;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Cómo se escriben y se leen las fechas de Entregas: «17 sep» en el tablero
 * y en el campo «Fecha comprometida de llegada», que acepta además
 * 17/09/2026, 17-09, 2026-09-17 o «17 de septiembre».
 */
final class FechasDeEnvio
{
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /** Escritos largos o con otra abreviatura, aparte de las tres primeras letras. */
    private const ALIAS = ['set' => 9, 'sept' => 9, 'setiembre' => 9];

    /** Una fecha escrita sin año se entiende como la próxima, salvo que sea de hace poco. */
    private const DIAS_DE_GRACIA = 90;

    /**
     * «17 sep».
     */
    public function corta(CarbonInterface $fecha): string
    {
        return $fecha->day.' '.self::MESES[$fecha->month - 1];
    }

    /**
     * Lo que se escribe en el campo: «17 sep», o con el año cuando sin él
     * se leería otra fecha.
     */
    public function paraCampo(CarbonInterface $fecha, CarbonInterface $hoy): string
    {
        $corta = $this->corta($fecha);

        return $this->leer($corta, $hoy)?->isSameDay($fecha) ? $corta : $corta.' '.$fecha->year;
    }

    /**
     * La fecha de un mensaje, en el formato de fecha que eligió el taller
     * («DD/MM/AAAA», «AAAA-MM-DD» o «D MMM AAAA»).
     */
    public function enFormato(CarbonInterface $fecha, string $formato): string
    {
        return match ($formato) {
            'AAAA-MM-DD' => $fecha->format('Y-m-d'),
            'D MMM AAAA' => $fecha->day.' de '.self::MESES[$fecha->month - 1].' de '.$fecha->year,
            default => $fecha->format('d/m/Y'),
        };
    }

    /**
     * Lee lo que la persona escribió; nulo si no es una fecha.
     */
    public function leer(string $texto, CarbonInterface $hoy): ?CarbonImmutable
    {
        $texto = mb_strtolower(trim($texto));
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);

        if ($texto === '') {
            return null;
        }

        [$dia, $mes, $anio] = $this->partes($texto);

        if ($dia === null || $mes === null) {
            return null;
        }

        $anioDado = $anio !== null;
        $anio ??= $hoy->year;

        if ($anio < 100) {
            $anio += 2000;
        }

        if (! checkdate($mes, $dia, $anio)) {
            return null;
        }

        $fecha = CarbonImmutable::create($anio, $mes, $dia, 0, 0, 0, $hoy->getTimezone());

        if (! $anioDado && $fecha->lt($hoy->startOfDay()->subDays(self::DIAS_DE_GRACIA))) {
            $fecha = $fecha->addYear();
        }

        return $fecha;
    }

    /**
     * @return array{0: ?int, 1: ?int, 2: ?int} día, mes y año (el año puede faltar)
     */
    private function partes(string $texto): array
    {
        // 2026-09-17
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $texto, $m)) {
            return [(int) $m[3], (int) $m[2], (int) $m[1]];
        }

        // 17/09/2026, 17-09-26, 17/09
        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})(?:[\/\-.](\d{2}|\d{4}))?$/', $texto, $m)) {
            return [(int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : null];
        }

        // 17 sep, 17 de septiembre de 2026
        if (preg_match('/^(\d{1,2})\s*(?:de\s+)?([a-z]+)\.?(?:\s*(?:de\s+)?(\d{4}))?$/', $texto, $m)) {
            return [(int) $m[1], $this->mesDe($m[2]), isset($m[3]) ? (int) $m[3] : null];
        }

        return [null, null, null];
    }

    private function mesDe(string $nombre): ?int
    {
        if (isset(self::ALIAS[$nombre])) {
            return self::ALIAS[$nombre];
        }

        $nombres = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        foreach ($nombres as $posicion => $completo) {
            if ($nombre === self::MESES[$posicion] || $nombre === $completo) {
                return $posicion + 1;
            }
        }

        return null;
    }
}
