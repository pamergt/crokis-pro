<?php

namespace App\Models\Produccion;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Trabajo de un pedido programado en una máquina, un día, con su
 * responsable. Sin máquina ni fecha está en la bandeja «sin asignar».
 *
 * @property int $id
 * @property int $taller_id
 * @property int $pedido_id
 * @property int|null $maquina_id
 * @property int|null $responsable_id
 * @property Carbon|null $fecha
 * @property int $horas
 * @property string $estado
 */
class Programacion extends Model
{
    use PerteneceATaller;

    protected $table = 'produccion.programaciones';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'pedido_id', 'maquina_id', 'responsable_id', 'fecha', 'horas', 'estacion'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['fecha' => 'date'];
    }
}
