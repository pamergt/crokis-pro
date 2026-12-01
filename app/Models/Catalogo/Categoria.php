<?php

namespace App\Models\Catalogo;

use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Categoría del catálogo de un taller. Define la técnica y las
 * características que heredan sus servicios.
 *
 * @property int $id
 * @property string $uuid
 * @property int $taller_id
 * @property int|null $tecnica_id
 * @property string $nombre
 * @property int $orden
 */
class Categoria extends Model
{
    use PerteneceATaller, SoftDeletes, TieneUuid;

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

    /**
     * @return HasMany<Servicio, $this>
     */
    public function servicios(): HasMany
    {
        return $this->hasMany(Servicio::class);
    }

    /**
     * Las características que todos sus servicios heredan, en el orden en
     * que se marcaron. Al agregar una, hay que pasar también `taller_id`
     * en el pivote (la tabla está protegida por taller).
     *
     * @return BelongsToMany<Caracteristica, $this>
     */
    public function caracteristicas(): BelongsToMany
    {
        return $this
            ->belongsToMany(Caracteristica::class, 'catalogo.categoria_caracteristica', 'categoria_id', 'caracteristica_id')
            ->withPivot('orden')
            ->orderByPivot('orden');
    }
}
