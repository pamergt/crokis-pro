<?php

namespace App\Models\Seguridad;

use App\Models\Plataforma\Taller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Enlace de un solo uso para activar una cuenta. Sin taller = equipo interno.
 *
 * @property int $id
 * @property string $token_hash
 * @property int $usuario_id
 * @property int|null $taller_id
 * @property int $rol_id
 * @property int|null $invitado_por_id
 * @property int $envios
 * @property Carbon $ultimo_envio_at
 * @property Carbon $expira_at
 * @property Carbon|null $aceptada_at
 * @property Carbon|null $revocada_at
 */
class Invitacion extends Model
{
    protected $table = 'seguridad.invitaciones';

    /** @var list<string> */
    protected $fillable = [
        'token_hash', 'usuario_id', 'taller_id', 'rol_id', 'invitado_por_id',
        'envios', 'ultimo_envio_at', 'expira_at',
    ];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ultimo_envio_at' => 'datetime',
            'expira_at' => 'datetime',
            'aceptada_at' => 'datetime',
            'revocada_at' => 'datetime',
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
     * @return BelongsTo<Taller, $this>
     */
    public function taller(): BelongsTo
    {
        return $this->belongsTo(Taller::class);
    }

    /**
     * @return BelongsTo<Rol, $this>
     */
    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class);
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function invitadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'invitado_por_id')->withTrashed();
    }

    public function estaVigente(): bool
    {
        return $this->aceptada_at === null
            && $this->revocada_at === null
            && $this->expira_at->isFuture();
    }
}
