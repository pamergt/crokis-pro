<?php

namespace App\Models\Seguridad;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una sesión iniciada. La cookie lleva el token; acá solo queda su SHA-256,
 * así una copia de la base no sirve para entrar como nadie.
 *
 * @property int $id
 * @property int $usuario_id
 * @property int|null $dispositivo_id
 * @property string $token_hash
 * @property bool $recordada
 * @property string|null $ip
 * @property string|null $agente_usuario
 * @property Carbon $ultimo_uso_at
 * @property Carbon $expira_at
 * @property int|null $impersonador_id
 * @property int|null $impersonacion_taller_id
 * @property string|null $impersonacion_motivo
 * @property Carbon|null $revocado_at
 * @property string|null $motivo_revocacion
 * @property Carbon $created_at
 */
class TokenSesion extends Model
{
    protected $table = 'seguridad.tokens_sesion';

    /** @var list<string> */
    protected $fillable = [
        'usuario_id', 'dispositivo_id', 'token_hash', 'recordada',
        'ip', 'agente_usuario', 'ultimo_uso_at', 'expira_at',
    ];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recordada' => 'boolean',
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

    /**
     * Quien del equipo interno está detrás, si es una sesión de impersonación.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function impersonador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'impersonador_id');
    }

    public function esImpersonacion(): bool
    {
        return $this->impersonador_id !== null;
    }

    /**
     * @return BelongsTo<DispositivoConfianza, $this>
     */
    public function dispositivo(): BelongsTo
    {
        return $this->belongsTo(DispositivoConfianza::class, 'dispositivo_id');
    }
}
