<?php

namespace App\Services\Reportes;

/**
 * Horas trabajadas de una máquina contra las que tuvo disponibles en el periodo.
 */
final readonly class UsoDeMaquina
{
    /** A partir de este uso la máquina va al límite. */
    public const ALTO = 90;

    /** A partir de este uso va bien cargada. */
    public const MEDIO = 70;

    /** Debajo de este uso está desaprovechada. */
    public const BAJO = 50;

    public function __construct(
        public string $nombre,
        public int $horasTrabajadas,
        public int $horasDisponibles,
    ) {}

    /**
     * Uso en porcentaje (puede pasar de 100 si se trabajó más de lo declarado).
     */
    public function porcentaje(): int
    {
        return $this->horasDisponibles === 0 ? 0 : (int) round($this->horasTrabajadas / $this->horasDisponibles * 100);
    }

    /**
     * `alto`, `medio` o `bajo`: decide el color de la barra.
     *
     * @return 'alto'|'medio'|'bajo'
     */
    public function nivel(): string
    {
        return match (true) {
            $this->porcentaje() >= self::ALTO => 'alto',
            $this->porcentaje() >= self::MEDIO => 'medio',
            default => 'bajo',
        };
    }

    public function desaprovechada(): bool
    {
        return $this->porcentaje() < self::BAJO;
    }
}
