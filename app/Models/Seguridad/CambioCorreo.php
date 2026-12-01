<?php

namespace App\Models\Seguridad;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pedido de cambio de correo que espera su confirmación.
 *
 * @property int $id
 * @property int $usuario_id
 * @property string $correo_nuevo
 * @property string $token_hash
 * @property Carbon $expira_at
 * @property Carbon|null $confirmado_at
 */
class CambioCorreo extends Model
{
    protected $table = 'seguridad.cambios_correo';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'correo_nuevo', 'token_hash', 'expira_at'];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expira_at' => 'datetime',
            'confirmado_at' => 'datetime',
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
