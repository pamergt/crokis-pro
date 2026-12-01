<?php

namespace App\Models\Ventas;

use App\Models\Catalogo\Servicio;
use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
 * @property array<string, string>|null $especificacion
 * @property array<string, int>|null $tallas
 * @property int $precio_unitario_centavos
 * @property int|null $precio_especial_centavos
 */
class PedidoItem extends Model
{
    use PerteneceATaller;

    protected $table = 'ventas.pedido_items';

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'pedido_id', 'servicio_id', 'descripcion', 'tecnica_detalle', 'cantidad',
        'especificacion', 'tallas', 'precio_unitario_centavos', 'precio_especial_centavos',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['especificacion' => 'array', 'tallas' => 'array'];
    }

    /**
     * El servicio del catálogo, aunque ya se haya dado de baja: el pedido lo conserva.
     *
     * @return BelongsTo<Servicio, $this>
     */
    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class)->withTrashed();
    }

    /**
     * @return HasMany<ArchivoArte, $this>
     */
    public function archivos(): HasMany
    {
        return $this->hasMany(ArchivoArte::class, 'pedido_item_id')->orderBy('id');
    }

    /**
     * Precio por pieza que se cobra: el especial si lo hay, y si no el de catálogo.
     */
    public function precioAplicadoCentavos(): int
    {
        return $this->precio_especial_centavos ?? $this->precio_unitario_centavos;
    }
}
