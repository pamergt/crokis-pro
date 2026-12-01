<?php

namespace App\Models\Ventas;

use App\Models\Concerns\PerteneceATaller;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Línea de tiempo de un pedido: qué pasó, cuándo y quién lo hizo.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $pedido_id
 * @property string $evento
 * @property string $etiqueta
 * @property string|null $detalle
 * @property string|null $estado_anterior
 * @property string|null $estado_nuevo
 * @property int|null $usuario_id
 * @property Carbon $ocurrido_at
 */
class PedidoHistorial extends Model
{
    use PerteneceATaller;

    public $timestamps = false;

    protected $table = 'ventas.pedido_historial';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'pedido_id', 'evento', 'etiqueta', 'detalle', 'estado_anterior', 'estado_nuevo', 'usuario_id', 'ocurrido_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ocurrido_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class)->withTrashed();
    }
}
