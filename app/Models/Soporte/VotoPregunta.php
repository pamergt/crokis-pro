<?php

namespace App\Models\Soporte;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * El «¿Te sirvió?» de una persona sobre una pregunta: sí o no. Hay uno solo
 * por persona y pregunta; votar de nuevo lo actualiza.
 *
 * @property int $id
 * @property int $pregunta_id
 * @property int $usuario_id
 * @property bool $util
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class VotoPregunta extends Model
{
    protected $table = 'soporte.votos_pregunta';

    /** @var list<string> */
    protected $fillable = ['pregunta_id', 'usuario_id', 'util'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['util' => 'boolean'];
    }

    /**
     * @return BelongsTo<PreguntaFrecuente, $this>
     */
    public function pregunta(): BelongsTo
    {
        return $this->belongsTo(PreguntaFrecuente::class, 'pregunta_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
