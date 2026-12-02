<?php

namespace App\Models\Plataforma;

use App\Enums\EstadoDeSolicitud;
use App\Enums\EstadoSuscripcion;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use App\Models\Seguridad\Usuario;
use App\Services\Plataforma\Planes\MoraDelTaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $taller_id
 * @property int $plan_id
 * @property int|null $cupon_id
 * @property string $ciclo mensual | anual | prueba | sin_cobro
 * @property EstadoSuscripcion $estado
 * @property int $monto_centavos
 * @property Carbon $inicia_el
 * @property Carbon|null $proximo_cobro_el
 * @property Carbon|null $prueba_termina_el
 * @property Carbon|null $cancelada_at
 * @property bool $vigente
 * @property Carbon|null $solicitada_at cuándo la pidió el taller (nulo si no nació de una solicitud)
 * @property int|null $solicitada_por_id
 * @property EstadoDeSolicitud|null $solicitud_estado
 * @property string|null $solicitud_motivo por qué la rechazó el equipo
 * @property Carbon|null $solicitud_resuelta_at
 *
 * Una solicitud de cambio de plan del taller es una suscripción con `vigente = false`
 * y `solicitud_estado = abierta`, hasta que el equipo confirma el pago a mano.
 */
class Suscripcion extends Model
{
    use PerteneceATaller, TieneUuid;

    public const CICLOS = [
        'mensual' => 'Mensual',
        'anual' => 'Anual',
        'prueba' => 'Prueba 30 días',
        'sin_cobro' => 'Sin cobro',
    ];

    protected $table = 'plataforma.suscripciones';

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'plan_id', 'cupon_id', 'ciclo', 'estado', 'monto_centavos',
        'inicia_el', 'proximo_cobro_el', 'prueba_termina_el', 'vigente',
    ];

    protected static function booted(): void
    {
        // Lo que se calculó de la mora en esta petición ya no vale si la suscripción cambia.
        static::saved(static fn () => app(MoraDelTaller::class)->olvidar());
        static::deleted(static fn () => app(MoraDelTaller::class)->olvidar());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoSuscripcion::class,
            'inicia_el' => 'date',
            'proximo_cobro_el' => 'date',
            'prueba_termina_el' => 'date',
            'cancelada_at' => 'datetime',
            'vigente' => 'boolean',
            'solicitada_at' => 'datetime',
            'solicitud_estado' => EstadoDeSolicitud::class,
            'solicitud_resuelta_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Taller, $this>
     */
    public function taller(): BelongsTo
    {
        return $this->belongsTo(Taller::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Cupon, $this>
     */
    public function cupon(): BelongsTo
    {
        return $this->belongsTo(Cupon::class);
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function solicitadaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'solicitada_por_id')->withTrashed();
    }

    /**
     * @return HasMany<Factura, $this>
     */
    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class);
    }

    /**
     * La suscripción en curso de cada taller (las anteriores son historial).
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeVigentes(Builder $consulta): void
    {
        $consulta->where('vigente', true);
    }

    /**
     * Solicitudes de cambio de plan que esperan el pago (nunca son la vigente).
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeSolicitudesAbiertas(Builder $consulta): void
    {
        $consulta->where('solicitud_estado', EstadoDeSolicitud::Abierta->value);
    }

    public function esSolicitudAbierta(): bool
    {
        return $this->solicitud_estado === EstadoDeSolicitud::Abierta;
    }
}
