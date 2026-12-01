<?php

namespace App\Models\Soporte;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Una pregunta frecuente con su respuesta, sus pasos numerados (opcionales) y,
 * si aplica, el módulo del workspace al que lleva. Global, no por taller. Se
 * identifica por su `clave`, nunca por el id numérico.
 *
 * @property int $id
 * @property int $tema_id
 * @property string $clave
 * @property string $pregunta
 * @property string $respuesta
 * @property list<string> $pasos
 * @property string|null $enlace_modulo
 * @property string|null $enlace_etiqueta
 * @property int $orden
 * @property bool $activa
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PreguntaFrecuente extends Model
{
    protected $table = 'soporte.preguntas_frecuentes';

    /** @var list<string> */
    protected $fillable = [
        'tema_id', 'clave', 'pregunta', 'respuesta', 'pasos',
        'enlace_modulo', 'enlace_etiqueta', 'orden', 'activa',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['pasos' => 'array', 'activa' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'clave';
    }

    /**
     * @return BelongsTo<TemaAyuda, $this>
     */
    public function tema(): BelongsTo
    {
        return $this->belongsTo(TemaAyuda::class, 'tema_id');
    }

    /**
     * @return HasMany<VotoPregunta, $this>
     */
    public function votos(): HasMany
    {
        return $this->hasMany(VotoPregunta::class, 'pregunta_id');
    }

    /**
     * @param  Builder<self>  $consulta
     */
    public function scopeActivas(Builder $consulta): void
    {
        $consulta->where($consulta->qualifyColumn('activa'), true);
    }

    /**
     * @param  Builder<self>  $consulta
     */
    public function scopeEnOrden(Builder $consulta): void
    {
        $consulta->orderBy($consulta->qualifyColumn('orden'))->orderBy($consulta->qualifyColumn('id'));
    }

    /**
     * ¿Trae un enlace a un módulo del workspace? Hace falta el módulo y su texto.
     */
    public function tieneEnlace(): bool
    {
        return filled($this->enlace_modulo) && filled($this->enlace_etiqueta);
    }
}
