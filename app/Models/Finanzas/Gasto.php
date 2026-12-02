<?php

namespace App\Models\Finanzas;

use App\Enums\CategoriaDeGasto;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Gasto del taller (insumos, renta, servicios…). No se edita ni se borra: se
 * anula, y la anulación deja el rastro (cuándo y por qué) sin contar en los totales.
 *
 * @property int $id
 * @property string $uuid
 * @property int $taller_id
 * @property string $concepto
 * @property CategoriaDeGasto $categoria
 * @property int $monto_centavos
 * @property Carbon $fecha
 * @property string|null $proveedor
 * @property string|null $nota
 * @property int|null $registrado_por_id
 * @property Carbon|null $anulado_at
 * @property string|null $motivo_anulacion
 */
class Gasto extends Model
{
    use PerteneceATaller, SoftDeletes, TieneUuid;

    protected $table = 'finanzas.gastos';

    /**
     * La anulación no se asigna en masa: la registra el flujo de finanzas.
     *
     * @var list<string>
     */
    protected $fillable = ['taller_id', 'concepto', 'categoria', 'monto_centavos', 'fecha', 'proveedor', 'nota', 'registrado_por_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'categoria' => CategoriaDeGasto::class,
            'monto_centavos' => 'integer',
            'fecha' => 'date',
            'anulado_at' => 'datetime',
        ];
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
     * Los que cuentan: un gasto anulado no suma a ningún total.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeVigentes(Builder $consulta): void
    {
        $consulta->whereNull('anulado_at');
    }
}
