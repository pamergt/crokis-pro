<?php

namespace App\Services\Produccion;

use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use Illuminate\Support\Collection;

/**
 * Carga de producción de un taller: arma `CargaDeLaSemana` desde la base y
 * la reparte por técnica para la pestaña «Carga».
 *
 * La capacidad se mide en horas: las de producción de cada día (horario del
 * taller) y las que da cada máquina por semana. Todo es de un taller, el que
 * se pasa, aunque la consulta corra con ámbito de plataforma.
 */
final class CargaDeProduccion
{
    public function deLaSemana(Taller $taller, CalendarioSemana $semana): CargaDeLaSemana
    {
        $trabajos = Programacion::query()
            ->where('taller_id', $taller->getKey())
            ->asignadas()
            ->entre($semana->lunes, $semana->domingo())
            ->dePedidoVigente()
            ->get(['maquina_id', 'fecha', 'horas']);

        return new CargaDeLaSemana($semana, CalendarioHorario::de($taller), $this->maquinas($taller), $trabajos);
    }

    /**
     * Todas las máquinas del taller con su técnica, en el orden del catálogo.
     *
     * @return Collection<int, Maquina>
     */
    public function maquinas(Taller $taller): Collection
    {
        return Maquina::query()
            ->where('taller_id', $taller->getKey())
            ->with('tecnica')
            ->get()
            ->sortBy([['tecnica.orden', 'asc'], ['id', 'asc']])
            ->values();
    }

    /**
     * Una tarjeta por cada técnica que tiene máquinas, en el orden del catálogo.
     *
     * @param  array<int, int>  $porAsignar  Id de técnica → horas de trabajos sin asignar.
     * @return list<CargaDeTecnica>
     */
    public function porTecnica(CargaDeLaSemana $carga, array $porAsignar): array
    {
        $tarjetas = [];

        foreach ($carga->maquinas->groupBy('tecnica_id') as $tecnicaId => $maquinas) {
            $tarjetas[] = new CargaDeTecnica(
                nombre: $maquinas->first()->tecnica->nombre,
                maquinas: $maquinas->map(static fn (Maquina $maquina): string => ($maquina->nombre_corto ?? $maquina->nombre).($maquina->activa ? '' : ' (en mantenimiento)'))->all(),
                capacidad: $carga->capacidadDeTecnica((int) $tecnicaId),
                programado: $carga->horasDeTecnica((int) $tecnicaId),
                porAsignar: $porAsignar[$tecnicaId] ?? 0,
            );
        }

        return $tarjetas;
    }
}
