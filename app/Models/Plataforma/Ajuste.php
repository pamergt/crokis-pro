<?php

namespace App\Models\Plataforma;

use Illuminate\Database\Eloquent\Model;

/**
 * Ajuste global de la plataforma (clave → valor JSON). Se lee con
 * `App\Services\Plataforma\Configuracion\Ajustes`, que lo guarda en caché.
 *
 * @property string $clave
 * @property mixed $valor
 */
class Ajuste extends Model
{
    protected $table = 'plataforma.ajustes';

    protected $primaryKey = 'clave';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = ['clave', 'valor'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['valor' => 'json'];
    }
}
