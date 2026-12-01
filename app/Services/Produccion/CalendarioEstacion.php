<?php

namespace App\Services\Produccion;

/**
 * Una máquina en la vista «Por máquina»: su estado, lo ocupado de la semana
 * contra sus horas y los trabajos que tiene asignados.
 */
final readonly class CalendarioEstacion
{
    /**
     * @param  list<CalendarioTrabajo>  $trabajos
     */
    public function __construct(
        public string $uuid,
        public string $nombre,
        public string $tecnica,
        public bool $activa,
        public ?string $nota,
        public int $capacidad,
        public int $usadas,
        public array $trabajos,
    ) {}

    public function nivel(): CargaNivel
    {
        return CargaNivel::de($this->usadas, $this->capacidad);
    }

    public function porcentaje(): int
    {
        return $this->capacidad > 0 ? min(100, (int) round($this->usadas / $this->capacidad * 100)) : 0;
    }

    public function textoDeCarga(): string
    {
        return $this->activa ? "{$this->usadas}/{$this->capacidad} h" : 'En mantenimiento';
    }
}
