<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoTaller;
use App\Enums\TipoDeVencimiento;
use App\Models\Plataforma\Taller;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Los avisos que dependen del paso del tiempo: el pedido que vence en dos días
 * y el que ya se pasó de su fecha de entrega (`crokis:avisar-vencimientos`,
 * una vez al día).
 *
 *  - Por vencer: un aviso cuando faltan 2 días para la fecha de entrega.
 *  - Atrasado: un aviso la primera mañana que el pedido pasa su fecha y un
 *    recordatorio cada 3 días, hasta 4; después deja de insistir.
 *
 * Cada taller activo se revisa con su zona horaria («hoy» es el día del
 * taller) y dentro de su propio ámbito de datos. Un taller que falla se
 * reporta y no frena a los demás. El detalle de un taller está en
 * {@see AvisosDeVencimientoDeTaller}.
 */
final class AvisosDeVencimiento
{
    public const DIAS_DE_ANTICIPACION = 2;

    public const DIAS_ENTRE_AVISOS = 3;

    public const MAXIMO_DE_RECORDATORIOS = 4;

    /** El primer aviso más los recordatorios: pasado este atraso ya no se insiste. */
    public const DIAS_MAXIMOS_DE_ATRASO = (self::MAXIMO_DE_RECORDATORIOS + 1) * self::DIAS_ENTRE_AVISOS;

    /** Con más pedidos que esto del mismo tipo en un día, la persona recibe un resumen. */
    public const UMBRAL_DE_RESUMEN = 3;

    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly AvisosDeVencimientoDeTaller $deTaller,
    ) {}

    /**
     * @param  CarbonInterface|null  $dia  el día a procesar (solo su fecha); sin él, el de hoy en cada taller
     * @param  string|null  $tallerUuid  un solo taller; sin él, todos los activos
     */
    public function avisar(?CarbonInterface $dia = null, ?string $tallerUuid = null): AvisosDeVencimientoResumen
    {
        $talleres = 0;
        $fallidos = 0;
        $avisos = [TipoDeVencimiento::PorVencer->value => 0, TipoDeVencimiento::Atrasado->value => 0];

        $this->contexto->comoPlataforma(function () use ($dia, $tallerUuid, &$talleres, &$fallidos, &$avisos): void {
            Taller::query()
                ->where('estado', EstadoTaller::Activo)
                ->when($tallerUuid !== null, static fn ($consulta) => $consulta->where('uuid', $tallerUuid))
                ->chunkById(50, function (Collection $lote) use ($dia, &$talleres, &$fallidos, &$avisos): void {
                    foreach ($lote as $taller) {
                        $talleres++;

                        try {
                            $deTaller = $this->contexto->comoTaller(
                                $taller,
                                fn (): array => $this->deTaller->avisar($taller, $this->hoyDe($taller, $dia)),
                            );
                        } catch (Throwable $excepcion) {
                            report($excepcion);
                            $fallidos++;

                            continue;
                        }

                        foreach ($deTaller as $tipo => $cuantos) {
                            $avisos[$tipo] += $cuantos;
                        }
                    }
                });
        });

        return new AvisosDeVencimientoResumen(
            talleres: $talleres,
            porVencer: $avisos[TipoDeVencimiento::PorVencer->value],
            atrasados: $avisos[TipoDeVencimiento::Atrasado->value],
            fallidos: $fallidos,
        );
    }

    /**
     * El día del taller, a las 00:00 de su zona horaria: el de hoy, o la fecha
     * pedida leída en esa misma zona.
     */
    private function hoyDe(Taller $taller, ?CarbonInterface $dia): CarbonImmutable
    {
        return $dia === null
            ? PlazoDeEntrega::para($taller)->hoy()
            : CarbonImmutable::parse($dia->toDateString(), $taller->zona_horaria ?? config('app.timezone'));
    }
}
