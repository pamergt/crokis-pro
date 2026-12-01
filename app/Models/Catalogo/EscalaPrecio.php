<?php

namespace App\Models\Catalogo;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tramo de precio de un servicio: de `desde` a `hasta` piezas (sin tope si
 * `hasta` es nulo), cada pieza cuesta `precio_centavos`.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $servicio_id
 * @property int $desde
 * @property int|null $hasta
 * @property int $precio_centavos
 * @property int $orden
 */
class EscalaPrecio extends Model
{
    use PerteneceATaller;

    protected $table = 'catalogo.escalas_precio';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'servicio_id', 'desde', 'hasta', 'precio_centavos', 'orden'];

    /**
     * @return BelongsTo<Servicio, $this>
     */
    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class);
    }

    public function cubre(int $cantidad): bool
    {
        return $cantidad >= $this->desde && ($this->hasta === null || $cantidad <= $this->hasta);
    }
}
