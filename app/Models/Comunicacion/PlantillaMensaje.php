<?php

namespace App\Models\Comunicacion;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;

/**
 * Texto que el taller le manda a sus clientes, con variables como {cliente}.
 *
 * @property int $id
 * @property int $taller_id
 * @property string $clave
 * @property string $etiqueta
 * @property string $texto
 */
class PlantillaMensaje extends Model
{
    use PerteneceATaller;

    public const VARIABLES = ['{cliente}', '{pedido}', '{producto}', '{fecha}', '{saldo}', '{taller}'];

    protected $table = 'comunicacion.plantillas_mensaje';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'clave', 'etiqueta', 'texto'];
}
