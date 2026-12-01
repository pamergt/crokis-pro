<?php

namespace App\Models\Plataforma;

use App\Enums\EstadoSuscripcion;
use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $taller_id
 * @property int $plan_id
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
    use PerteneceATaller;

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
}
