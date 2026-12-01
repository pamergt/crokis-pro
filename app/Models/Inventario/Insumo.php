<?php

namespace App\Models\Inventario;

use App\Enums\CategoriaDeInsumo;
use App\Enums\EstadoDeInsumo;
use App\Enums\UnidadDeInsumo;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Insumo o prenda en blanco del inventario del taller.
 *
 * @property int $id
 * @property int $taller_id
 * @property string $uuid
 * @property string $nombre
 * @property string $categoria
 * @property string $unidad
 * @property float $existencia
 * @property float $punto_reorden
 * @property int $costo_unitario_centavos
 * @property string|null $proveedor
 * @property bool $avisar_reorden
 */
class Insumo extends Model
{
    use PerteneceATaller, SoftDeletes, TieneUuid;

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
     * @return HasMany<Movimiento, $this>
     */
    public function movimientos(): HasMany
    {
        return $this->hasMany(Movimiento::class);
    }

    /**
     * La categoría y la unidad se guardan como texto (Inicio las lee así); acá se leen como enum.
     */
    public function categoriaDeInsumo(): CategoriaDeInsumo
    {
        return CategoriaDeInsumo::from($this->categoria);
    }

    public function unidadDeInsumo(): UnidadDeInsumo
    {
        return UnidadDeInsumo::from($this->unidad);
    }

    public function estado(): EstadoDeInsumo
    {
        return EstadoDeInsumo::de($this->existencia, $this->punto_reorden);
    }

    /**
     * Lo que vale lo que hay: existencia × costo unitario, en centavos.
     */
    public function valorCentavos(): int
    {
        return (int) round($this->existencia * $this->costo_unitario_centavos);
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
