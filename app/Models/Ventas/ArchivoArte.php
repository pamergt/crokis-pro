<?php

namespace App\Models\Ventas;

use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Archivo de arte que el cliente entregó para un producto del pedido.
 * Vive en el disco privado (`ruta`): solo se baja por la ruta autorizada.
 *
 * @property int $id
 * @property string $uuid
 * @property int $taller_id
 * @property int $pedido_item_id
 * @property string $nombre
 * @property string $ruta
 * @property string $tipo_mime
 * @property int $tamano_bytes
 * @property int|null $subido_por_id
 * @property Carbon $created_at
 */
class ArchivoArte extends Model
{
    use PerteneceATaller, TieneUuid;

    public $timestamps = false;

    protected $table = 'ventas.archivos_arte';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'pedido_item_id', 'nombre', 'ruta', 'tipo_mime', 'tamano_bytes', 'subido_por_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<PedidoItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(PedidoItem::class, 'pedido_item_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'subido_por_id')->withTrashed();
    }

    /**
     * «4.2 MB», «310 KB».
     */
    public function tamanoLegible(): string
    {
        return $this->tamano_bytes >= 1_000_000
            ? number_format($this->tamano_bytes / 1_000_000, 1).' MB'
            : max(1, (int) round($this->tamano_bytes / 1000)).' KB';
    }
}
