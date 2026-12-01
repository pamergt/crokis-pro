<?php

namespace App\Models\Plataforma;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $taller_id
 * @property int $dia_semana 1 = lunes … 7 = domingo
 * @property bool $abierto
 * @property string|null $desde
 * @property string|null $hasta
 * @property int $horas_produccion
 */
class TallerHorario extends Model
{
    use PerteneceATaller;

    public const DIAS = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    protected $table = 'plataforma.taller_horarios';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'dia_semana', 'abierto', 'desde', 'hasta', 'horas_produccion'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['abierto' => 'boolean'];
    }

    public function nombreDia(): string
    {
        return self::DIAS[$this->dia_semana];
    }
}
