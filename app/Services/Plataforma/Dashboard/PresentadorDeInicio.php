<?php

namespace App\Services\Plataforma\Dashboard;

use App\Enums\TonoDelPanel;
use App\Services\Plataforma\Planes\Quetzales;
use Carbon\CarbonImmutable;

/**
 * Los textos del dashboard del panel admin: cada indicador con su pista,
 * las tarjetas de soporte, el aviso de los tickets sin respuesta y la
 * gráfica de altas. La vista solo dibuja lo que sale de acá.
 */
final class PresentadorDeInicio
{
    /** La meta de respuesta de soporte que se muestra junto al promedio. */
    public const META_DE_RESPUESTA_HORAS = 6;

    /** Altura mínima de una barra, en porcentaje, para que un mes sin altas se vea. */
    private const ALTURA_MINIMA = 6;

    /**
     * Lo que dice bajo «Panel interno de Crokis»: «12 talleres · 31 usuarios · 7 tickets abiertos ·
     * Q 4,361 de ingresos recurrentes al mes». Los ingresos recurrentes van acá, y no en una tarjeta
     * nueva, para no tocar la cuadrícula del diseño.
     */
    public function contexto(ResumenDeInicio $resumen): string
    {
        if ($resumen->estaVacio()) {
            return 'Sin talleres registrados todavía';
        }

        return implode(' · ', [
            FormatoDelPanel::cantidad($resumen->talleres->totales, 'taller', 'talleres'),
            FormatoDelPanel::cantidad($resumen->talleres->usuarios, 'usuario', 'usuarios'),
            FormatoDelPanel::cantidad($resumen->soporte->abiertos, 'ticket abierto', 'tickets abiertos'),
            Quetzales::formato($resumen->suscripciones->ingresoRecurrenteCentavos).' de ingresos recurrentes al mes',
        ]);
    }

    /**
     * Los cinco indicadores de arriba. Cada uno lleva a su módulo si la persona
     * puede entrar (`$enlaces`: id del módulo → dirección).
     *
     * @param  array<string, string>  $enlaces
     * @return list<array{etiqueta: string, icono: string, valor: string, acento: TonoDelPanel, tono: TonoDelPanel, pista: string, enlace: string|null}>
     */
    public function indicadores(ResumenDeInicio $resumen, array $enlaces): array
    {
        $talleres = $resumen->talleres;
        $pendientes = $resumen->pendientes;
        $soporte = $resumen->soporte;

        return [
            [
                'etiqueta' => 'Talleres totales',
                'icono' => 'talleres',
                'valor' => number_format($talleres->totales),
                'acento' => TonoDelPanel::Primario,
                'tono' => TonoDelPanel::Neutro,
                'pista' => $talleres->nuevosEsteMes > 0 ? "+{$talleres->nuevosEsteMes} este mes" : 'Ninguno nuevo este mes',
                'enlace' => $enlaces['talleres'] ?? null,
            ],
            [
                'etiqueta' => 'Talleres activos',
                'icono' => 'check',
                'valor' => number_format($talleres->activos),
                'acento' => TonoDelPanel::Exito,
                'tono' => TonoDelPanel::Neutro,
                'pista' => 'Con uso en los últimos '.CifrasDeTalleres::DIAS_CON_USO.' días',
                'enlace' => $enlaces['talleres'] ?? null,
            ],
            [
                'etiqueta' => 'Invitaciones pendientes',
                'icono' => 'sobre',
                'valor' => number_format($pendientes->total),
                'acento' => TonoDelPanel::Ambar,
                'tono' => $pendientes->total > 0 ? TonoDelPanel::Ambar : TonoDelPanel::Neutro,
                'pista' => match (true) {
                    $pendientes->total === 0 => 'Ninguna espera activación',
                    $pendientes->conEsperaLarga === 0 => 'Ninguna lleva más de una semana',
                    $pendientes->conEsperaLarga === 1 => '1 lleva más de una semana',
                    default => "{$pendientes->conEsperaLarga} llevan más de una semana",
                },
                'enlace' => $enlaces['talleres'] ?? null,
            ],
            [
                'etiqueta' => 'Usuarios totales',
                'icono' => 'usuarios',
                'valor' => number_format($talleres->usuarios),
                'acento' => TonoDelPanel::Primario,
                'tono' => TonoDelPanel::Neutro,
                'pista' => $talleres->totales === 1 ? 'En el único taller' : 'En los '.number_format($talleres->totales).' talleres',
                'enlace' => $enlaces['talleres'] ?? null,
            ],
            [
                'etiqueta' => 'Tickets abiertos',
                'icono' => 'ticket',
                'valor' => number_format($soporte->abiertos),
                'acento' => TonoDelPanel::Coral,
                'tono' => $soporte->abiertos > 0 ? TonoDelPanel::Coral : TonoDelPanel::Neutro,
                'pista' => match (true) {
                    $soporte->abiertos === 0 => 'Nada por atender',
                    $soporte->sinRespuesta === 0 => 'Ninguno sin respuesta desde ayer',
                    default => "{$soporte->sinRespuesta} sin respuesta desde ayer",
                },
                'enlace' => $enlaces['soporte'] ?? null,
            ],
        ];
    }

    /**
     * Las cuatro tarjetas de «Soporte al día».
     *
     * @return list<array{etiqueta: string, valor: string, pista: string, tono: TonoDelPanel}>
     */
    public function tarjetasDeSoporte(IndicadoresDeSoporte $soporte): array
    {
        $porAtender = $soporte->abiertos + $soporte->enProceso;

        return [
            [
                'etiqueta' => 'Abiertos',
                'valor' => number_format($soporte->abiertos),
                'pista' => $soporte->sinRespuesta === 0 ? 'Ninguno sin respuesta' : "{$soporte->sinRespuesta} sin respuesta",
                'tono' => TonoDelPanel::Coral,
            ],
            [
                'etiqueta' => 'En proceso',
                'valor' => number_format($soporte->enProceso),
                'pista' => match (true) {
                    $soporte->enProceso === 0 => 'Nada en curso',
                    $soporte->enProcesoSinAsignar > 0 => "{$soporte->enProcesoSinAsignar} sin asignar",
                    default => 'Asignados al equipo',
                },
                'tono' => TonoDelPanel::Ambar,
            ],
            [
                'etiqueta' => 'Cerrados esta semana',
                'valor' => number_format($soporte->cerradosEstaSemana),
                'pista' => match (true) {
                    $soporte->cerradosEstaSemana === 0 => 'Sin cierres todavía',
                    $soporte->cerradosEstaSemana >= $porAtender => 'Buen ritmo',
                    default => 'Quedan tickets por cerrar',
                },
                'tono' => TonoDelPanel::Exito,
            ],
            [
                'etiqueta' => 'Respuesta promedio',
                'valor' => $soporte->respuestaPromedioMinutos === null ? '—' : FormatoDelPanel::duracion($soporte->respuestaPromedioMinutos),
                'pista' => $soporte->respuestaPromedioMinutos === null
                    ? 'Sin respuestas en '.CifrasDeSoporte::DIAS_DEL_PROMEDIO.' días'
                    : 'Meta: menos de '.self::META_DE_RESPUESTA_HORAS.' h',
                'tono' => TonoDelPanel::Neutro,
            ],
        ];
    }

    /**
     * Las suscripciones por plan que van bajo la gráfica de altas: «Gratis · 8 talleres».
     *
     * @return list<array{plan: string, cantidad: string}>
     */
    public function suscripcionesPorPlan(IndicadoresDeSuscripciones $suscripciones): array
    {
        return array_map(
            static fn (SuscripcionesDelPlan $plan): array => ['plan' => $plan->plan, 'cantidad' => FormatoDelPanel::cantidad($plan->cantidad, 'taller', 'talleres')],
            $suscripciones->porPlan,
        );
    }

    /**
     * El aviso bajo las tarjetas de soporte: quién espera respuesta.
     */
    public function notaDeSoporte(IndicadoresDeSoporte $soporte): string
    {
        if ($soporte->registrados === 0) {
            return 'Todavía no llegó ningún ticket. Cuando un taller escriba, lo vas a ver acá.';
        }

        if ($soporte->sinRespuesta === 0) {
            return 'Ningún ticket lleva más de un día esperando respuesta. Buen trabajo.';
        }

        $talleres = self::enLista($soporte->talleresSinRespuesta, $soporte->hayMasTalleresSinRespuesta);

        return match ($soporte->sinRespuesta) {
            1 => "El ticket sin respuesta es de {$talleres}. Conviene contestarlo hoy.",
            2 => "Los dos tickets sin respuesta son de {$talleres}. Conviene contestarlos hoy.",
            default => "Los {$soporte->sinRespuesta} tickets sin respuesta son de {$talleres}. Conviene contestarlos hoy.",
        };
    }

    /**
     * La gráfica «Talleres nuevos por mes».
     *
     * @return array{
     *     subtitulo: string,
     *     descripcion: string,
     *     total: string,
     *     variacion: string,
     *     tonoDeVariacion: TonoDelPanel,
     *     barras: list<array{mes: string, valor: int, altura: int, enCurso: bool}>,
     *     pies: list<array{etiqueta: string, valor: string}>
     * }
     */
    public function grafica(SerieDeAltas $serie, CarbonImmutable $ahora): array
    {
        $maximo = $serie->maximo();
        $ultimo = array_key_last($serie->meses);
        $variacion = $serie->variacion();
        $mejor = $serie->mejor();

        return [
            'subtitulo' => 'Últimos '.count($serie->meses).' meses · '.$ahora->translatedFormat('F').' va por el día '.$ahora->day,
            'descripcion' => implode(', ', array_map(
                static fn (MesDeAltas $mes): string => FormatoDelPanel::mesCorto($mes->mes).' '.$mes->altas,
                $serie->meses,
            )),
            'total' => $serie->actual()->altas.' en '.FormatoDelPanel::mesCorto($ahora),
            'variacion' => match (true) {
                $variacion !== null => ($variacion >= 0 ? '+' : '').$variacion.'%',
                $serie->actual()->altas > 0 => 'Nuevo',
                default => '—',
            },
            'tonoDeVariacion' => match (true) {
                $variacion === null => $serie->actual()->altas > 0 ? TonoDelPanel::Exito : TonoDelPanel::Neutro,
                $variacion >= 0 => TonoDelPanel::Exito,
                default => TonoDelPanel::Coral,
            },
            'barras' => array_map(static fn (MesDeAltas $mes, int $indice): array => [
                'mes' => FormatoDelPanel::mesCorto($mes->mes),
                'valor' => $mes->altas,
                'altura' => $maximo === 0 ? self::ALTURA_MINIMA : max(self::ALTURA_MINIMA, (int) round($mes->altas / $maximo * 100)),
                'enCurso' => $indice === $ultimo,
            ], $serie->meses, array_keys($serie->meses)),
            'pies' => [
                ['etiqueta' => 'Acumulado del periodo', 'valor' => FormatoDelPanel::cantidad($serie->acumulado(), 'taller', 'talleres')],
                ['etiqueta' => 'Mejor mes', 'valor' => $mejor === null ? '—' : FormatoDelPanel::mesCorto($mejor->mes).' · '.$mejor->altas],
                ['etiqueta' => 'Promedio mensual', 'valor' => $serie->promedio().' por mes'],
            ],
        ];
    }

    /**
     * «A», «A y B», «A, B y C» o, si hay más, «A, B, C y otros».
     *
     * @param  list<string>  $nombres
     */
    private static function enLista(array $nombres, bool $hayMas): string
    {
        if ($hayMas) {
            $nombres[] = 'otros';
        }

        $ultimo = array_pop($nombres);

        return $nombres === [] ? (string) $ultimo : implode(', ', $nombres).' y '.$ultimo;
    }
}
