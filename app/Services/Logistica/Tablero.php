<?php

namespace App\Services\Logistica;

/**
 * Lo que dibuja la pestaña Entregas: las tarjetas agrupadas por fase y las
 * cifras de la cabecera.
 */
final readonly class Tablero
{
    /**
     * @param  array<string, list<TarjetaDeEntrega>>  $columnas  valor de la fase → tarjetas, con las siete fases
     */
    public function __construct(
        public array $columnas,
        /** En el taller: por empacar, empacado o con guía generada. */
        public int $porSalir,
        /** Con el transportista: recolectado o en tránsito. */
        public int $enCamino,
        public int $nacionalesSinGuia,
        /** Entregados o devueltos desde el lunes. */
        public int $cerradosEstaSemana,
    ) {}

    public function estaVacio(): bool
    {
        return array_sum(array_map('count', $this->columnas)) === 0;
    }
}
