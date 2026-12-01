<?php

namespace App\Models\Seguridad;

use Illuminate\Database\Eloquent\Model;

/**
 * Rastro de cada intento de inicio de sesión, haya salido bien o mal.
 *
 * @property int $id
 * @property string $correo
 * @property int|null $usuario_id
 * @property bool $exitoso
 * @property string|null $motivo
 */
class IntentoIngreso extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'seguridad.intentos_ingreso';

    /** @var list<string> */
    protected $fillable = ['correo', 'usuario_id', 'exitoso', 'motivo', 'ip', 'agente_usuario'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['exitoso' => 'boolean'];
    }
}
