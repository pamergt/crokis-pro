<?php

namespace App\Models\Plataforma;

use App\Enums\EstadoSuscripcion;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
     * La suscripción en curso de cada taller (las anteriores son historial).
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeVigentes(Builder $consulta): void
    {
        $consulta->where('vigente', true);
    }
}
