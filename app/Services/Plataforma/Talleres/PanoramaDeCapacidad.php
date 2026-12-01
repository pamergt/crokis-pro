<?php

namespace App\Services\Plataforma\Talleres;

/**
 * La capacidad de la semana: los totales de los talleres activos y una
 * tarjeta por taller.
 */
final readonly class PanoramaDeCapacidad
{
    /**
     * @param  list<TarjetaDeCapacidad>  $tarjetas
     * @param  array{saturado: int, ajustado: int, margen: int}  $conteo  talleres activos con capacidad, por semáforo
     */
    public function __construct(
        public int $horasInstaladas,
        public int $horasUsadas,
        public array $conteo,
        public array $tarjetas,
        public bool $hayMas,
    ) {}

    public function usoPromedio(): int
    {
        return $this->horasInstaladas > 0 ? (int) round($this->horasUsadas / $this->horasInstaladas * 100) : 0;
    }

    /**
     * La nota azul bajo los totales.
     */
    public function nota(): string
    {
        $saturados = $this->conteo['saturado'];
        $conMargen = $this->conteo['margen'];

        $lectura = $saturados > 0
            ? FormatoDeTaller::contar($saturados, 'taller está saturado', 'talleres están saturados').' y '.$conMargen.' tienen margen. '
            : 'Ningún taller está saturado esta semana. ';

        return $lectura.($saturados > 0
            ? 'Por ahora esto se lee a mano; más adelante Crokis va a calcular la carga sola y avisar cuando un taller ya no aguante más trabajo.'
            : 'Más adelante Crokis va a calcular esta carga sola y avisar antes de que alguno se pase.');
    }
}
