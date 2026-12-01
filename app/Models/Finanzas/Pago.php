<?php

namespace App\Models\Finanzas;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Cobro de un pedido (anticipo, saldo o abono). No se borra: se anula.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $pedido_id
 * @property string $tipo
 * @property int $monto_centavos
 * @property Carbon $fecha
 * @property string $forma
 * @property string $concepto
 * @property Carbon|null $anulado_at
 */
class Pago extends Model
{
    use PerteneceATaller;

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
            'fecha' => 'date',
            'anulado_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $consulta
     */
    public function scopeVigentes(Builder $consulta): void
    {
        $consulta->whereNull('anulado_at');
    }
}
