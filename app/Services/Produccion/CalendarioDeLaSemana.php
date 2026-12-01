<?php

namespace App\Services\Produccion;

/**
 * Todo lo que la pantalla de Producción necesita de una semana: los días con
 * sus trabajos, las máquinas, la bandeja de lo que falta asignar y la carga.
 */
final readonly class CalendarioDeLaSemana
{
    /**
     * @param  list<CalendarioDia>  $dias
     * @param  list<CalendarioEstacion>  $estaciones
     * @param  list<CalendarioPendiente>  $pendientes
     * @param  list<CargaDeTecnica>  $tecnicas
     */
    public function __construct(
        public CargaDeLaSemana $carga,
        public array $dias,
        public array $estaciones,
        public array $pendientes,
        public array $tecnicas,
        public int $trabajos,
    ) {}

    public function semana(): CalendarioSemana
    {
        return $this->carga->semana;
    }

    /**
     * La semana no tiene ningún trabajo que esta persona pueda ver.
     */
    public function estaVacia(): bool
    {
        return $this->trabajos === 0;
    }

    /**
     * Pedidos distintos en la bandeja (un pedido puede traer más de una tarjeta).
     */
    public function pedidosSinAsignar(): int
    {
        return count(array_unique(array_map(static fn (CalendarioPendiente $pendiente): string => $pendiente->pedido, $this->pendientes)));
    }

    /**
     * «Agenda de la semana 15–21 sep · 79 de 122 h ocupadas», la línea bajo el título.
     */
    public function subtitulo(): string
    {
        return 'Agenda de la '.mb_strtolower($this->semana()->etiqueta())
            .' · '.$this->carga->horasProgramadas().' de '.$this->carga->capacidadSemanal().' h ocupadas';
    }
}
