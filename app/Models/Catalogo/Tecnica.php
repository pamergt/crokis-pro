<?php

namespace App\Models\Catalogo;

use Illuminate\Database\Eloquent\Model;

/**
 * Técnica de personalización (serigrafía, bordado…). Lista global, igual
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
}
