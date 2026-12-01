<?php

namespace App\Models\Produccion;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Máquina del taller. Su técnica decide a qué capacidad semanal le suma
 * carga lo que se le programa.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $tecnica_id
 * @property string $nombre
 * @property string|null $nombre_corto
 * @property string $tipo
 * @property int $cantidad
 * @property bool $activa
 * @property int|null $piezas_por_hora
 * @property int|null $horas_por_semana
 */
class Maquina extends Model
{
    use PerteneceATaller, SoftDeletes;

    protected $table = 'produccion.maquinas';

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'tecnica_id', 'nombre', 'nombre_corto', 'tipo', 'marca_modelo', 'detalles',
        'cantidad', 'activa', 'piezas_por_hora', 'horas_por_semana',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }
}
