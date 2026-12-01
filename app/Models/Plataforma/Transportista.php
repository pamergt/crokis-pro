<?php

namespace App\Models\Plataforma;

use App\Models\Logistica\Envio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
 * @property int|null $talleres_count solo con `conTalleres()`: cuántos talleres lo usan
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

    /**
     * @return HasMany<Envio, $this>
     */
    public function envios(): HasMany
    {
        return $this->hasMany(Envio::class);
    }

    /**
     * En el orden de la lista.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeEnOrden(Builder $consulta): void
    {
        $consulta->orderBy('orden')->orderBy('id');
    }

    /**
     * Texto del filtro: nombre, cobertura y prefijo de la guía.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeBuscar(Builder $consulta, string $texto): void
    {
        $patron = '%'.addcslashes($texto, '\\%_').'%';

        $consulta->where(function (Builder $coincide) use ($patron): void {
            $coincide->where('nombre', 'ilike', $patron)
                ->orWhere('cobertura', 'ilike', $patron)
                ->orWhere('prefijo_guia', 'ilike', $patron);
        });
    }

    /**
     * Agrega `talleres_count`: en cuántos talleres distintos hay envíos con este transportista.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeConTalleres(Builder $consulta): void
    {
        $consulta->addSelect([
            'talleres_count' => Envio::query()
                ->selectRaw('count(distinct taller_id)')
                ->whereColumn('transportista_id', $consulta->qualifyColumn('id')),
        ])->withCasts(['talleres_count' => 'integer']);
    }
}
