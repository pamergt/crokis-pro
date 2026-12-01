<?php

namespace App\Services\Plataforma\Dashboard;

use App\Enums\EstadoDeTicket;
use App\Models\Soporte\Ticket;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Los números de soporte del dashboard. El panel ve los tickets de todos los
 * talleres (ámbito de plataforma). «Abierto» y «en proceso» se cuentan por
 * separado, como las dibuja el diseño; la insignia de Soporte en el menú suma
 * los dos (todo lo que sigue sin resolver).
 */
final class CifrasDeSoporte
{
    /** Un ticket abierto sin primera respuesta es «sin respuesta» pasado este plazo. */
    public const HORAS_PARA_RESPONDER = 24;

    /** El promedio de respuesta mira los tickets escritos en estos días. */
    public const DIAS_DEL_PROMEDIO = 30;

    /** A cuántos talleres se nombra en el aviso de los que esperan. */
    private const TALLERES_NOMBRADOS = 3;

    public function calcular(CarbonImmutable $ahora): IndicadoresDeSoporte
    {
        $limiteDeRespuesta = $ahora->subHours(self::HORAS_PARA_RESPONDER);

        $cifras = Ticket::query()->toBase()
            ->selectRaw(
                'count(*) as registrados,
                 count(*) filter (where estado = ?) as abiertos,
                 count(*) filter (where estado = ?) as en_proceso,
                 count(*) filter (where estado = ? and asignado_a_id is null) as en_proceso_sin_asignar,
                 count(*) filter (where estado = ? and resuelto_at >= ?) as cerrados,
                 count(*) filter (where estado = ? and primera_respuesta_at is null and created_at < ?) as sin_respuesta,
                 avg(extract(epoch from primera_respuesta_at - created_at) / 60) filter (where primera_respuesta_at is not null and created_at >= ?) as minutos_de_respuesta',
                [
                    EstadoDeTicket::Abierto->value,
                    EstadoDeTicket::EnProgreso->value,
                    EstadoDeTicket::EnProgreso->value,
                    EstadoDeTicket::Resuelto->value, $ahora->startOfWeek(CarbonInterface::MONDAY),
                    EstadoDeTicket::Abierto->value, $limiteDeRespuesta,
                    $ahora->subDays(self::DIAS_DEL_PROMEDIO),
                ],
            )
            ->first();

        $sinRespuesta = (int) $cifras->sin_respuesta;
        $talleres = $sinRespuesta === 0 ? [] : $this->talleresSinRespuesta($limiteDeRespuesta);

        return new IndicadoresDeSoporte(
            registrados: (int) $cifras->registrados,
            abiertos: (int) $cifras->abiertos,
            enProceso: (int) $cifras->en_proceso,
            enProcesoSinAsignar: (int) $cifras->en_proceso_sin_asignar,
            cerradosEstaSemana: (int) $cifras->cerrados,
            sinRespuesta: $sinRespuesta,
            talleresSinRespuesta: array_slice($talleres, 0, self::TALLERES_NOMBRADOS),
            hayMasTalleresSinRespuesta: count($talleres) > self::TALLERES_NOMBRADOS,
            respuestaPromedioMinutos: $cifras->minutos_de_respuesta === null ? null : (int) round((float) $cifras->minutos_de_respuesta),
        );
    }

    /**
     * Los talleres con tickets sin respuesta, empezando por el que más espera;
     * trae uno más de los que se nombran para saber si hay otros.
     *
     * @return list<string>
     */
    private function talleresSinRespuesta(CarbonImmutable $limite): array
    {
        return DB::table('soporte.tickets as k')
            ->join('plataforma.talleres as t', 't.id', '=', 'k.taller_id')
            ->where('k.estado', EstadoDeTicket::Abierto->value)
            ->whereNull('k.primera_respuesta_at')
            ->where('k.created_at', '<', $limite)
            ->groupBy('t.id', 't.nombre')
            ->orderByRaw('min(k.created_at)')
            ->orderBy('t.nombre')
            ->limit(self::TALLERES_NOMBRADOS + 1)
            ->pluck('t.nombre')
            ->all();
    }
}
