<?php

namespace App\Models\Soporte;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un tema del centro de ayuda («Primeros pasos», «Cobros»…). El contenido de
 * la ayuda es global: no pertenece a ningún taller.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property int $orden
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class TemaAyuda extends Model
{
    /** Ícono (config/iconos.php) de cada tema; cualquier otro usa el de la ayuda. */
    private const ICONOS = [
        'empezar' => 'cohete',
        'pedidos' => 'pedidos',
        'catalogo' => 'catalogo',
        'produccion' => 'produccion',
        'inventario' => 'inventario',
        'dinero' => 'finanzas',
        'cuenta' => 'persona',
    ];

    protected $table = 'soporte.temas_ayuda';

    /** @var list<string> */
    protected $fillable = ['clave', 'nombre', 'orden'];

    /**
     * @return HasMany<PreguntaFrecuente, $this>
     */
    public function preguntas(): HasMany
    {
        return $this->hasMany(PreguntaFrecuente::class, 'tema_id');
    }

    /**
     * @param  Builder<self>  $consulta
     */
    public function scopeEnOrden(Builder $consulta): void
    {
        $consulta->orderBy('orden')->orderBy('id');
    }

    public function icono(): string
    {
        return self::ICONOS[$this->clave] ?? 'ayuda';
    }
}
