<?php

namespace App\Models\Finanzas;

use App\Enums\MedioDePago;
use App\Enums\TipoDeCobro;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cobro de un pedido (anticipo, saldo o abono). No se edita ni se borra: se
 * anula, y la anulación deja el rastro (cuándo y por qué) sin contar en los cálculos.
 *
 * @property int $id
 * @property string $uuid
 * @property int $taller_id
 * @property int $pedido_id
 * @property TipoDeCobro $tipo
 * @property int $monto_centavos
 * @property Carbon $fecha
 * @property MedioDePago $forma
 * @property string|null $referencia
 * @property string $concepto
 * @property int|null $registrado_por_id
 * @property Carbon|null $anulado_at
 * @property string|null $motivo_anulacion
 */
class Pago extends Model
{
    use PerteneceATaller, TieneUuid;

    protected $table = 'finanzas.pagos';

    /**
     * La anulación no se asigna en masa: la registra el flujo de finanzas.
     *
     * @var list<string>
     */
    protected $fillable = ['taller_id', 'pedido_id', 'tipo', 'monto_centavos', 'fecha', 'forma', 'referencia', 'concepto', 'registrado_por_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoDeCobro::class,
            'forma' => MedioDePago::class,
            'monto_centavos' => 'integer',
            'fecha' => 'date',
            'anulado_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por_id')->withTrashed();
    }

    public function estaAnulado(): bool
    {
        return $this->anulado_at !== null;
    }

    /**
     * Los que cuentan: un cobro anulado no suma a lo abonado.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeVigentes(Builder $consulta): void
    {
        $consulta->whereNull('anulado_at');
    }
}
