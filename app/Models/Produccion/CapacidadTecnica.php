<?php

namespace App\Models\Produccion;

use App\Models\Catalogo\Tecnica;
use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Piezas por semana que el taller declara poder producir con una técnica,
 * lo que se mide de verdad en las últimas cuatro semanas y los límites de
 * trabajo (pares etiqueta/valor) que muestra la pantalla.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $tecnica_id
 * @property int $declarada_piezas_semana
 * @property int|null $real_piezas_semana
 * @property list<array{0: string, 1: string}> $limites
 * @property-read Tecnica $tecnica
 */
class CapacidadTecnica extends Model
{
    use PerteneceATaller;

    protected $table = 'produccion.capacidades_tecnica';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'tecnica_id', 'declarada_piezas_semana', 'real_piezas_semana', 'limites'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['limites' => 'array'];
    }

    /**
     * @return BelongsTo<Tecnica, $this>
     */
    public function tecnica(): BelongsTo
    {
        return $this->belongsTo(Tecnica::class);
    }
}
