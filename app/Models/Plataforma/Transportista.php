<?php

namespace App\Models\Plataforma;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Transportista de la lista global que consumen todos los talleres en
 * Entregas. Lo administra el equipo de Crokis; un taller no lo cambia.
 *
 * Apagarlo (`activo`) lo saca del selector, pero los envíos ya registrados
 * conservan su transportista y su guía.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property string|null $cobertura
 * @property string|null $prefijo_guia
 * @property string|null $rastreo
 * @property bool $activo
 * @property bool $es_base
 * @property bool $es_fijo
 * @property int $orden
 */
class Transportista extends Model
{
    protected $table = 'plataforma.transportistas';

    /** @var list<string> */
    protected $fillable = ['clave', 'nombre', 'cobertura', 'prefijo_guia', 'rastreo', 'activo', 'es_base', 'es_fijo', 'orden'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activo' => 'boolean', 'es_base' => 'boolean', 'es_fijo' => 'boolean'];
    }

    /**
     * Los que se ofrecen en el selector, en el orden de la lista.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeActivos(Builder $consulta): void
    {
        $consulta->where('activo', true)->orderBy('orden')->orderBy('id');
    }
}
