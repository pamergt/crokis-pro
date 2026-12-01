<?php

namespace App\Models\Seguridad;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Navegador que ya pasó la verificación en dos pasos y no vuelve a pedir
 * código mientras dure la confianza.
 *
 * @property int $id
 * @property int $usuario_id
 * @property string $token_hash
 * @property string $nombre
 * @property string|null $ip
 * @property string|null $agente_usuario
 * @property Carbon $ultimo_uso_at
 * @property Carbon $expira_at
 * @property Carbon|null $revocado_at
 */
class DispositivoConfianza extends Model
{
    protected $table = 'seguridad.dispositivos_confianza';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'token_hash', 'nombre', 'ip', 'agente_usuario', 'ultimo_uso_at', 'expira_at'];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ultimo_uso_at' => 'datetime',
            'expira_at' => 'datetime',
            'revocado_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
