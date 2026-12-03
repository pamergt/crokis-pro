<?php

namespace Database\Seeders\VisionDigital;

/**
 * Una máquina ya sembrada: lo que hace falta para programarle trabajos.
 */
final readonly class MaquinaSembrada
{
    public function __construct(
        public int $id,
        public string $nombre,
        public string $tecnica,
        public string $tipo,
        public int $cantidad,
        public int $piezasPorHora,
        public int $horasPorSemana,
        public bool $activa,
    ) {}

    /** Horas que da por semana, con todas sus unidades. */
    public function capacidadSemanal(): int
    {
        return $this->horasPorSemana * $this->cantidad;
    }

    /** Horas que da en un día de trabajo (de lunes a viernes; el sábado, la mitad; el domingo, nada). */
    public function capacidadDelDia(int $diaIso): int
    {
        return match (true) {
            $diaIso === 7 => 0,
            $diaIso === 6 => (int) round($this->capacidadSemanal() / 11),
            default => (int) round($this->capacidadSemanal() / 5.5),
        };
    }
}
