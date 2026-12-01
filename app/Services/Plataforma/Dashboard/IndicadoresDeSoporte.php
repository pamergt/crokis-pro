<?php

namespace App\Services\Plataforma\Dashboard;

/**
 * Cómo va la atención de los tickets de todos los talleres.
 */
final readonly class IndicadoresDeSoporte
{
    /**
     * @param  list<string>  $talleresSinRespuesta  nombres de quienes esperan hace más de un día, el que más lleva primero
     */
    public function __construct(
        /** Tickets que algún taller escribió, de cualquier estado. */
        public int $registrados,
        public int $abiertos,
        public int $enProceso,
        public int $enProcesoSinAsignar,
        public int $cerradosEstaSemana,
        /** Abiertos que llevan más de un día sin una primera respuesta. */
        public int $sinRespuesta,
        public array $talleresSinRespuesta,
        /** Verdadero si esperan más talleres de los que se nombran. */
        public bool $hayMasTalleresSinRespuesta,
        /** Minutos entre que un taller escribe y se le responde; nulo si no hubo respuestas en el plazo. */
        public ?int $respuestaPromedioMinutos,
    ) {}
}
