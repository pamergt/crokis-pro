<?php

namespace App\Models\Seguridad;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Código de un solo uso de la verificación en dos pasos.
 *
 * @property int $id
 * @property int $usuario_id
 * @property string $proposito
 * @property string $codigo_hash
 * @property int $intentos
 * @property string|null $ip
 * @property Carbon $expira_at
 * @property Carbon|null $consumido_at
 * @property Carbon $created_at
 */
class CodigoVerificacion extends Model
{
    public const PROPOSITO_INGRESO = 'ingreso';

    protected $table = 'seguridad.codigos_verificacion';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'proposito', 'codigo_hash', 'ip', 'expira_at'];

    /** @var list<string> */
    protected $hidden = ['codigo_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expira_at' => 'datetime',
            'consumido_at' => 'datetime',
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
