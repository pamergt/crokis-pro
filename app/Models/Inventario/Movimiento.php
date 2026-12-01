<?php

namespace App\Models\Inventario;

use App\Enums\MotivoDeMovimiento;
use App\Enums\TipoDeMovimiento;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una entrada, salida o ajuste del inventario. Se registra una vez y no se
 * edita ni se borra: corregir es hacer un movimiento nuevo.
 *
 * En un ajuste, `cantidad` es lo contado y reemplaza la existencia. Siempre
 * queda la existencia que dejó el movimiento y, en entradas y salidas, su
 * costo (cantidad × costo unitario de ese momento).
 *
 * @property int $id
 * @property int $taller_id
 * @property int $insumo_id
 * @property TipoDeMovimiento $tipo
 * @property float $cantidad
 * @property float $existencia_resultante
 * @property MotivoDeMovimiento $motivo
 * @property string|null $nota
 * @property int|null $costo_centavos
 * @property int|null $pedido_id
 * @property int|null $usuario_id
 * @property Carbon $ocurrido_at
 */
class Movimiento extends Model
{
    use PerteneceATaller;

    protected $table = 'inventario.movimientos';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'insumo_id', 'tipo', 'cantidad', 'existencia_resultante', 'motivo', 'nota',
        'costo_centavos', 'pedido_id', 'usuario_id', 'ocurrido_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoDeMovimiento::class,
            'motivo' => MotivoDeMovimiento::class,
            'cantidad' => 'float',
            'existencia_resultante' => 'float',
            'ocurrido_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Insumo, $this>
     */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class)->withTrashed();
    }
}
