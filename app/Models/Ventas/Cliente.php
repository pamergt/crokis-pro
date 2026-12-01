<?php

namespace App\Models\Ventas;

use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Cliente del taller: un registro interno, no una persona que inicia sesión.
 *
 * @property int $id
 * @property int $taller_id
 * @property string $uuid
 * @property string $nombre
 * @property string $tipo
 * @property string|null $contacto
 * @property string $telefono
 * @property string $forma_pago
 */
class Cliente extends Model
{
    use PerteneceATaller, SoftDeletes, TieneUuid;

    protected $table = 'ventas.clientes';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'nombre', 'tipo', 'contacto', 'puesto', 'telefono', 'correo', 'nit', 'direccion', 'forma_pago'];

    /**
     * Dos letras para el avatar, con la misma regla que usuarios y talleres.
     */
    public function iniciales(): string
    {
        return Usuario::inicialesDe($this->nombre);
    }
}
