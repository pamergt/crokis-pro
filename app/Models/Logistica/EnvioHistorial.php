<?php

namespace App\Models\Logistica;

use App\Enums\FaseDeEnvio;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una línea del historial de un envío: de qué fase a cuál, con qué nota,
 * quién lo movió y cuándo.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $envio_id
 * @property FaseDeEnvio|null $fase_anterior
 * @property FaseDeEnvio $fase_nueva
 * @property string|null $nota
 * @property int|null $usuario_id
 * @property Carbon $ocurrido_at
 */
class EnvioHistorial extends Model
{
    use PerteneceATaller;

    public $timestamps = false;

    protected $table = 'logistica.envio_historial';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'envio_id', 'fase_anterior', 'fase_nueva', 'nota', 'usuario_id', 'ocurrido_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fase_anterior' => FaseDeEnvio::class,
            'fase_nueva' => FaseDeEnvio::class,
            'ocurrido_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Envio, $this>
     */
    public function envio(): BelongsTo
    {
        return $this->belongsTo(Envio::class);
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
