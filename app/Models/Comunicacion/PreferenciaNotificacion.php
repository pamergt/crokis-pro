<?php

namespace App\Models\Comunicacion;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $usuario_id
 * @property string $aviso
 * @property bool $en_app
 * @property bool $por_correo
 */
class PreferenciaNotificacion extends Model
{
    protected $table = 'comunicacion.preferencias_notificacion';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'aviso', 'en_app', 'por_correo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'en_app' => 'boolean',
            'por_correo' => 'boolean',
        ];
    }
}
