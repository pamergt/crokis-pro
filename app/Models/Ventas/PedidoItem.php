<?php

namespace App\Models\Ventas;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;

/**
 * Un producto dentro de un pedido, con el precio copiado al cotizar.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $pedido_id
 * @property int|null $servicio_id
 * @property string $descripcion
 * @property string|null $tecnica_detalle
 * @property int $cantidad
 * @property int $precio_unitario_centavos
 */
class PedidoItem extends Model
{
    use PerteneceATaller;

    protected $table = 'ventas.pedido_items';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'pedido_id', 'servicio_id', 'descripcion', 'tecnica_detalle', 'cantidad', 'precio_unitario_centavos'];
}
