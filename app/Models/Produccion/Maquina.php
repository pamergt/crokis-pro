<?php

namespace App\Models\Produccion;

use App\Models\Catalogo\Tecnica;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use App\Services\Produccion\CapacidadDeMaquinas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Máquina del taller. Su técnica decide a qué capacidad semanal le suma
 * carga lo que se le programa. Inactiva = en mantenimiento: no se le
 * programan trabajos.
 *
 * @property int $id
 * @property string $uuid
 * @property int $taller_id
 * @property int $tecnica_id
 * @property string $nombre
 * @property string|null $nombre_corto
 * @property string $tipo
 * @property string|null $marca_modelo
 * @property string|null $detalles
 * @property int $cantidad
 * @property bool $activa
 * @property int|null $piezas_por_hora
 * @property int|null $horas_por_semana
 * @property list<array{0: string, 1: string}> $especificaciones Pares [etiqueta, valor] de la ficha.
 * @property Carbon|null $mantenimiento_desde
 * @property string|null $nota_mantenimiento
 * @property-read Tecnica $tecnica
 */
class Maquina extends Model
{
    use PerteneceATaller, SoftDeletes, TieneUuid;

    protected $table = 'produccion.maquinas';

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'tecnica_id', 'nombre', 'nombre_corto', 'tipo', 'marca_modelo', 'detalles',
        'cantidad', 'activa', 'piezas_por_hora', 'horas_por_semana', 'especificaciones',
        'mantenimiento_desde', 'nota_mantenimiento',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activa' => 'boolean',
            'especificaciones' => 'array',
            'mantenimiento_desde' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Tecnica, $this>
     */
    public function tecnica(): BelongsTo
    {
        return $this->belongsTo(Tecnica::class);
    }

    /**
     * @return HasMany<Programacion, $this>
     */
    public function programaciones(): HasMany
    {
        return $this->hasMany(Programacion::class);
    }

    /**
     * @param  Builder<Maquina>  $consulta
     */
    public function scopeActivas(Builder $consulta): void
    {
        $consulta->where($this->qualifyColumn('activa'), true);
    }

    /**
     * @param  Builder<Maquina>  $consulta
     */
    public function scopeEnMantenimiento(Builder $consulta): void
    {
        $consulta->where($this->qualifyColumn('activa'), false);
    }

    /**
     * Piezas por semana que suma al taller: rendimiento × horas × unidades.
     */
    public function capacidadSemanal(): int
    {
        return CapacidadDeMaquinas::deMaquina($this->piezas_por_hora, $this->horas_por_semana, $this->cantidad);
    }
}
