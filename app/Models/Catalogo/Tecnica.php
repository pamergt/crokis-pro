<?php

namespace App\Models\Catalogo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Técnica de producción: de personalización textil (serigrafía, bordado…) o
 * de impresión (litografía offset, impresión digital…). Lista global, igual
 * para todos los talleres: la administra el equipo de Crokis.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property int $orden
 * @property bool $activa
 */
class Tecnica extends Model
{
    /** Técnica de las categorías propias que no coinciden con ninguna de la lista. */
    public const CLAVE_OTRA = 'otra';

    protected $table = 'catalogo.tecnicas';

    /** @var list<string> */
    protected $fillable = ['clave', 'nombre', 'orden', 'activa'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    /**
     * Las técnicas que se ofrecen hoy, en el orden de la lista.
     *
     * @param  Builder<static>  $consulta
     * @return Builder<static>
     */
    public function scopeActivas(Builder $consulta): Builder
    {
        return $consulta->where('activa', true)->orderBy('orden')->orderBy('id');
    }
}
