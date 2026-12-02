<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Taller;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * El ciclo de cobro de las suscripciones (`crokis:renovar-suscripciones`, una
 * vez al día). Sin pasarela de pago nada cobra solo: este proceso deja la
 * factura pendiente y el equipo de Crokis confirma el pago a mano
 * (`GestorDeSuscripciones::marcarPagada`).
 *
 * Cada taller activo con una suscripción de pago se revisa con su fecha de hoy
 * y dentro de su propio ámbito de datos; un taller que falla se reporta y no
 * frena a los demás. Lo que se hace con cada suscripción está en
 * {@see RenovacionDeTaller}. Cuando la corrida genera facturas, el equipo con
 * `admin.planes.gestionar` recibe un solo resumen.
 *
 * Nunca toca el plan Gratis, el ciclo «sin cobro», las suscripciones canceladas
 * ni a los talleres suspendidos.
 */
final class RenovacionDeSuscripciones
{
    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly RenovacionDeTaller $deTaller,
        private readonly AvisosDePlan $avisos,
    ) {}

    /**
     * @param  CarbonInterface|null  $dia  el día a procesar (solo su fecha); sin él, el de hoy en cada taller
     * @param  string|null  $tallerUuid  un solo taller; sin él, todos los activos
     */
    public function renovar(?CarbonInterface $dia = null, ?string $tallerUuid = null): ResumenDeRenovacion
    {
        $resumen = new ResumenDeRenovacion;

        $this->contexto->comoPlataforma(function () use ($dia, $tallerUuid, &$resumen): void {
            Taller::query()
                ->where('estado', EstadoTaller::Activo)
                ->when($tallerUuid !== null, static fn (Builder $consulta) => $consulta->where('uuid', $tallerUuid))
                ->whereHas('suscripcionVigente', static fn (Builder $suscripcion) => $suscripcion
                    ->whereIn('ciclo', [CicloDeSuscripcion::Mensual->value, CicloDeSuscripcion::Anual->value, CicloDeSuscripcion::Prueba->value])
                    ->whereIn('estado', [EstadoSuscripcion::AlDia->value, EstadoSuscripcion::Prueba->value, EstadoSuscripcion::Pendiente->value]))
                ->chunkById(50, function (Collection $lote) use ($dia, &$resumen): void {
                    foreach ($lote as $taller) {
                        $resumen = $resumen->sumar($this->revisar($taller, $dia));
                    }
                });
        });

        $this->avisarAlEquipo($resumen);

        return $resumen;
    }

    private function revisar(Taller $taller, ?CarbonInterface $dia): ResumenDeRenovacion
    {
        try {
            $deTaller = $this->contexto->comoTaller(
                $taller,
                fn (): ResumenDeRenovacion => $this->deTaller->revisar($taller, $this->hoyDe($taller, $dia)),
            );
        } catch (Throwable $excepcion) {
            report($excepcion);

            return new ResumenDeRenovacion(talleres: 1, fallidos: 1);
        }

        return (new ResumenDeRenovacion(talleres: 1))->sumar($deTaller);
    }

    /**
     * El día del taller, a las 00:00 de su zona horaria: el de hoy, o la fecha pedida leída en esa misma zona.
     */
    private function hoyDe(Taller $taller, ?CarbonInterface $dia): CarbonImmutable
    {
        $zona = $taller->zona_horaria ?? config('app.timezone');

        return $dia === null
            ? now($zona)->startOfDay()->toImmutable()
            : CarbonImmutable::parse($dia->toDateString(), $zona);
    }

    private function avisarAlEquipo(ResumenDeRenovacion $resumen): void
    {
        if ($resumen->facturas === 0) {
            return;
        }

        $nombres = $resumen->talleresFacturados;
        $mostrados = implode(', ', array_slice($nombres, 0, 3)).(count($nombres) > 3 ? ' y '.(count($nombres) - 3).' más' : '');

        $this->avisos->alEquipo(
            'plan.facturas_generadas',
            ($resumen->facturas === 1 ? 'Se generó 1 factura nueva' : "Se generaron {$resumen->facturas} facturas nuevas")." de suscripción: {$mostrados}. Falta confirmar el pago.",
            TonoNotificacion::Aviso,
            ['facturas' => $resumen->facturas],
        );
    }
}
