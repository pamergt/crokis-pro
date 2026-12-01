<?php

namespace App\Models\Seguridad;

use App\Enums\AmbitoRol;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property string $modulo
 * @property AmbitoRol $ambito
 */
class Permiso extends Model
{
    protected $table = 'seguridad.permisos';

    /** @var list<string> */
    protected $fillable = ['clave', 'nombre', 'modulo', 'ambito'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ambito' => AmbitoRol::class];
    }

    /**
     * @return BelongsToMany<Rol, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'seguridad.rol_permiso', 'permiso_id', 'rol_id');
    }
}
