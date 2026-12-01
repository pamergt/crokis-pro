<?php

namespace App\Services\Produccion;

use App\Models\Produccion\Maquina;
use Carbon\CarbonImmutable;

/**
 * Dónde acomodar un trabajo: la máquina con más aire de su técnica y el día
 * abierto con más hueco. Solo propone; quien programa valida lo que se guarda.
 */
final class ProgramadorSugerencia
{
    /**
     * La máquina activa de la técnica con menos horas asignadas en proporción
     * a su capacidad semanal; si la técnica no tiene ninguna activa (o no se
     * conoce), cualquier máquina activa. Nula si no hay máquinas activas.
     */
    public function maquina(CargaDeLaSemana $carga, ?int $tecnicaId): ?Maquina
    {
        $candidatas = $tecnicaId !== null ? $carga->maquinasActivas($tecnicaId) : collect();

        if ($candidatas->isEmpty()) {
            $candidatas = $carga->maquinasActivas();
        }

        $elegida = null;
        $menorCarga = INF;

        foreach ($candidatas as $maquina) {
            $capacidad = CargaDeLaSemana::capacidadDeMaquina($maquina);
            // Sin horas declaradas no se sabe cuánto aguanta: va al final.
            $proporcion = $capacidad > 0 ? $carga->horasDeMaquina($maquina) / $capacidad : INF;

            if ($elegida === null || $proporcion < $menorCarga) {
                $elegida = $maquina;
                $menorCarga = $proporcion;
            }
        }

        return $elegida;
    }

    /**
     * El día abierto de la semana donde (ocupado + horas del trabajo) ÷
     * capacidad del día es menor. No propone días que ya pasaron; si la
     * semana entera ya pasó o está cerrada, nulo.
     */
    public function dia(CargaDeLaSemana $carga, int $horas, CarbonImmutable $hoy): ?CarbonImmutable
    {
        $elegido = null;
        $menorCarga = INF;

        foreach ($carga->semana->dias() as $dia) {
            $capacidad = $carga->capacidadDelDia($dia);

            if ($capacidad <= 0 || $dia->lessThan($hoy->startOfDay())) {
                continue;
            }

            $proporcion = ($carga->horasDelDia($dia) + $horas) / $capacidad;

            if ($proporcion < $menorCarga) {
                $elegido = $dia;
                $menorCarga = $proporcion;
            }
        }

        return $elegido;
    }
}
