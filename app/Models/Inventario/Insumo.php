<?php

namespace App\Models\Inventario;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Insumo o prenda en blanco del inventario del taller.
 *
 * @property int $id
 * @property int $taller_id
 * @property string $nombre
 * @property string $categoria
 * @property string $unidad
 * @property float $existencia
 * @property float $punto_reorden
 * @property int $costo_unitario_centavos
 * @property bool $avisar_reorden
 */
class Insumo extends Model
{
    use PerteneceATaller, SoftDeletes;

    protected $table = 'inventario.insumos';

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'nombre', 'categoria', 'unidad', 'existencia', 'punto_reorden',
        'costo_unitario_centavos', 'proveedor', 'avisar_reorden',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'existencia' => 'float',
            'punto_reorden' => 'float',
            'avisar_reorden' => 'boolean',
        ];
    }

    /**
     * Existencia contra punto de reorden, como se lee en pantalla: «3 de 20 galones».
     */
    public function nivel(): string
    {
        $sinCeros = static fn (float $cantidad): string => rtrim(rtrim(number_format($cantidad, 2), '0'), '.');

        return $sinCeros($this->existencia).' de '.$sinCeros($this->punto_reorden).' '.$this->unidad;
    }

    /**
     * Los que llegaron a su punto de reorden y tienen el aviso encendido,
     * con el más escaso primero.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopePorReponer(Builder $consulta): void
    {
        $consulta->where('avisar_reorden', true)
            ->whereColumn('existencia', '<=', 'punto_reorden')
            ->orderByRaw('existencia / nullif(punto_reorden, 0) asc nulls first')
            ->orderBy('nombre');
    }
}
