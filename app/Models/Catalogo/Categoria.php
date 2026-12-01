<?php

namespace App\Models\Catalogo;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Categoría del catálogo de un taller. Define la técnica y las
 * características que heredan sus servicios.
 *
 * @property int $id
 * @property int $taller_id
 * @property int|null $tecnica_id
 * @property string $nombre
 * @property int $orden
 */
class Categoria extends Model
{
    use PerteneceATaller, SoftDeletes;

    protected $table = 'catalogo.categorias';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'tecnica_id', 'nombre', 'orden'];

    /**
     * @return BelongsTo<Tecnica, $this>
     */
    public function tecnica(): BelongsTo
    {
        return $this->belongsTo(Tecnica::class);
    }
}
