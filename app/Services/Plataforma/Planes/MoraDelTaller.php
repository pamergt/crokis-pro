<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Taller;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * La mora de un taller y el modo de solo lectura que trae.
 *
 * Hay mora cuando la suscripción vigente de un plan de pago (mensual o anual)
 * está con el pago pendiente y ya pasó su día de cobro. El taller tiene
 * {@see self::DIAS_DE_GRACIA} días para regularizar: en ese plazo solo ve el
 * aviso; pasado, queda en solo lectura. Se levanta sola cuando el pago se
 * confirma (`GestorDeSuscripciones::marcarPagada`) y la suscripción vuelve a
 * estar al día. Los días se cuentan con la fecha del taller, no la del servidor.
 *
 * El solo lectura se aplica en el `Gate::before` (AppServiceProvider): con el
 * taller en ese modo se deniegan las habilidades que modifican (`*.gestionar`,
 * `*.editar`, `*.cambiar_estado`, `*.avanzar_tareas`, `*.programar`), salvo las
 * de facturación y ayuda, que son el camino para regularizar y pedir ayuda. Así
 * los botones de `@can` desaparecen y las rutas y acciones con `can:` o
 * `authorize()` responden 403 sin tocar cada pantalla. El cálculo se hace una
 * vez por petición y por taller (una consulta); cada cambio de una suscripción
 * lo descarta.
 */
final class MoraDelTaller
{
    /** Días después del vencimiento en que el taller todavía puede editar. */
    public const DIAS_DE_GRACIA = 7;

    private const VERBOS_DE_ESCRITURA = ['gestionar', 'editar', 'cambiar_estado', 'avanzar_tareas', 'programar'];

    /** Los módulos que siguen funcionando en solo lectura: regularizar el pago y pedir ayuda. */
    private const MODULOS_LIBRES = ['facturacion', 'ayuda'];

    /** @var array<int, MoraDeSuscripcion|null> por id de taller */
    private array $calculadas = [];

    public function __construct(private readonly ContextoTaller $contexto) {}

    /**
     * Verdadero si la habilidad modifica datos del taller (`pedidos.gestionar`, `taller.editar`…) y no
     * es de las que quedan libres. Las del panel interno (`admin.*`) no cuentan: son de otro ámbito.
     */
    public static function esDeEscritura(string $habilidad): bool
    {
        if (preg_match('/^([a-z_]+)\.([a-z_]+)$/', $habilidad, $partes) !== 1) {
            return false;
        }

        return in_array($partes[2], self::VERBOS_DE_ESCRITURA, true) && ! in_array($partes[1], self::MODULOS_LIBRES, true);
    }

    /**
     * Si en el taller del ámbito actual esa habilidad está bloqueada por el solo lectura.
     */
    public function bloquea(string $habilidad): bool
    {
        if (! self::esDeEscritura($habilidad)) {
            return false;
        }

        $taller = $this->contexto->taller();

        return $taller !== null && $this->de($taller)?->soloLectura === true;
    }

    /**
     * La mora del taller hoy, o nulo si está al día (o no paga).
     */
    public function de(Taller $taller): ?MoraDeSuscripcion
    {
        $id = $taller->getKey();

        if (! array_key_exists($id, $this->calculadas)) {
            $this->calculadas[$id] = $this->calcular($taller);
        }

        return $this->calculadas[$id];
    }

    /**
     * Descarta lo calculado: la suscripción de algún taller cambió.
     */
    public function olvidar(): void
    {
        $this->calculadas = [];
    }

    private function calcular(Taller $taller): ?MoraDeSuscripcion
    {
        $fila = DB::table('plataforma.suscripciones as s')
            ->join('plataforma.planes as p', 'p.id', '=', 's.plan_id')
            ->where('s.taller_id', $taller->getKey())
            ->where('s.vigente', true)
            ->where('s.estado', EstadoSuscripcion::Pendiente->value)
            ->whereIn('s.ciclo', [CicloDeSuscripcion::Mensual->value, CicloDeSuscripcion::Anual->value])
            ->whereNotNull('s.proximo_cobro_el')
            ->where('p.precio_mensual_centavos', '>', 0)
            ->first(['p.nombre', 's.proximo_cobro_el']);

        if ($fila === null) {
            return null;
        }

        $hoy = now($taller->zona_horaria ?? config('app.timezone'))->toDateString();
        $vencio = CarbonImmutable::parse((string) $fila->proximo_cobro_el, 'UTC');
        $dias = (int) $vencio->diffInDays(CarbonImmutable::parse($hoy, 'UTC'), false);

        if ($dias < 1) {
            return null;
        }

        return new MoraDeSuscripcion(
            plan: $fila->nombre,
            vencioEl: $vencio,
            dias: $dias,
            limiteDeGracia: $vencio->addDays(self::DIAS_DE_GRACIA),
            soloLectura: $dias > self::DIAS_DE_GRACIA,
        );
    }
}
