<?php

namespace App\Models\Comunicacion;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Correo transaccional que administra el equipo de Crokis. Asunto y cuerpo
 * usan variables entre llaves (`{nombre}`); solo valen las de `variables`.
 * Un correo crítico no se puede apagar (la base lo exige).
 *
 * Para armar el texto de un envío se usa
 * `App\Services\Comunicacion\PlantillasDeCorreo::renderizar()`.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property string $asunto
 * @property string $cuerpo
 * @property list<string> $variables
 * @property bool $critico
 * @property bool $activo
 * @property string|null $nota
 */
class PlantillaCorreo extends Model
{
    protected $table = 'comunicacion.plantillas_correo';

    /** @var list<string> */
    protected $fillable = ['clave', 'nombre', 'asunto', 'cuerpo', 'variables', 'critico', 'activo', 'nota'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['variables' => 'array', 'critico' => 'boolean', 'activo' => 'boolean'];
    }

    /**
     * @return HasMany<EnvioCorreo, $this>
     */
    public function envios(): HasMany
    {
        return $this->hasMany(EnvioCorreo::class, 'plantilla_id');
    }

    /**
     * Texto del filtro: nombre, asunto y clave.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeBuscar(Builder $consulta, string $texto): void
    {
        $patron = '%'.addcslashes($texto, '\\%_').'%';

        $consulta->where(function (Builder $coincide) use ($patron): void {
            $coincide->where('nombre', 'ilike', $patron)
                ->orWhere('asunto', 'ilike', $patron)
                ->orWhere('clave', 'ilike', $patron);
        });
    }
}
