<?php

namespace App\Models\Plataforma;

use App\Enums\EstadoDeCupon;
use App\Enums\TipoDeCupon;
use App\Models\Concerns\TieneUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Cupón de descuento sobre la suscripción a un plan de pago.
 *
 * `valor` se lee según el tipo: porcentaje (1 a 100), centavos de descuento
 * por cobro o cantidad de meses gratis. Un límite de usos nulo es «sin límite».
 * El estado (vencido, agotado, activo, pausado) se deriva; no se guarda.
 *
 * @property int $id
 * @property string $uuid
 * @property string $codigo
 * @property TipoDeCupon $tipo
 * @property int $valor
 * @property int|null $limite_usos
 * @property int $usos
 * @property Carbon $valido_desde
 * @property Carbon $valido_hasta
 * @property bool $activo
 * @property bool $aplica_a_todos
 */
class Cupon extends Model
{
    use TieneUuid;

    protected $table = 'plataforma.cupones';

    /**
     * Los usos no se asignan en masa: los cuenta quien aplica el cupón.
     *
     * @var list<string>
     */
    protected $fillable = [
        'codigo', 'tipo', 'valor', 'limite_usos', 'valido_desde', 'valido_hasta', 'activo', 'aplica_a_todos',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoDeCupon::class,
            'valor' => 'integer',
            'limite_usos' => 'integer',
            'usos' => 'integer',
            'valido_desde' => 'date',
            'valido_hasta' => 'date',
            'activo' => 'boolean',
            'aplica_a_todos' => 'boolean',
        ];
    }

    /**
     * Planes a los que aplica cuando no es de «todos los planes».
     *
     * @return BelongsToMany<Plan, $this>
     */
    public function planes(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class, 'plataforma.cupon_plan', 'cupon_id', 'plan_id')->withTrashed();
    }

    /**
     * El más reciente primero: así el equipo ve arriba lo último que creó.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeRecientes(Builder $consulta): void
    {
        $consulta->orderByDesc('id');
    }

    public function estado(?Carbon $hoy = null): EstadoDeCupon
    {
        $hoy ??= today();

        return match (true) {
            $this->valido_hasta->lt($hoy) => EstadoDeCupon::Vencido,
            $this->estaAgotado() => EstadoDeCupon::Agotado,
            $this->activo => EstadoDeCupon::Activo,
            default => EstadoDeCupon::Pausado,
        };
    }

    /**
     * Lo que descuenta, en palabras: «20 % de descuento», «Q 50 de descuento en cada cobro» o «2 meses gratis».
     */
    public function descripcionDelDescuento(): string
    {
        return match ($this->tipo) {
            TipoDeCupon::Porcentaje => "{$this->valor} % de descuento",
            TipoDeCupon::MontoFijo => 'Q '.number_format($this->valor / 100, $this->valor % 100 === 0 ? 0 : 2).' de descuento en cada cobro',
            TipoDeCupon::MesesGratis => $this->valor === 1 ? '1 mes gratis' : "{$this->valor} meses gratis",
        };
    }

    public function estaAgotado(): bool
    {
        return $this->limite_usos !== null && $this->usos >= $this->limite_usos;
    }

    /**
     * Verdadero si el cupón vale para el plan: es de «todos los planes de
     * pago» o lo nombra. Consulta la base; no depende de relaciones cargadas.
     */
    public function aplicaA(Plan $plan): bool
    {
        if ($plan->esGratis()) {
            return false;
        }

        return $this->aplica_a_todos || $this->planes()->whereKey($plan->getKey())->exists();
    }
}
