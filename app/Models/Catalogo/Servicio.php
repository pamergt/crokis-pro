<?php

namespace App\Models\Catalogo;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Lo que el taller vende: un producto con su técnica, heredada de la categoría.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $categoria_id
 * @property string $nombre
 * @property string $tipo_producto
 * @property int $dias_produccion
 * @property int $cantidad_minima
 * @property bool $activo
 */
class Servicio extends Model
{
    use PerteneceATaller, SoftDeletes;

    protected $table = 'catalogo.servicios';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'categoria_id', 'nombre', 'tipo_producto', 'sustrato', 'dias_produccion', 'cantidad_minima', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /**
     * @return BelongsTo<Categoria, $this>
     */
    /**
     * @return HasMany<EscalaPrecio, $this>
     */
    public function escalas(): HasMany
    {
        return $this->hasMany(EscalaPrecio::class)->orderBy('desde');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }
}
