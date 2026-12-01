<?php

namespace App\Models\Comunicacion;

use App\Enums\TonoNotificacion;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Aviso de la campana. Pertenece a una persona y, si aplica, a un taller.
 *
 * @property int $id
 * @property int $usuario_id
 * @property int|null $taller_id
 * @property string $tipo
 * @property TonoNotificacion $tono
 * @property string $titulo
 * @property string|null $url
 * @property array<string, mixed>|null $datos
 * @property Carbon|null $leida_at
 * @property Carbon $created_at
 */
class Notificacion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'comunicacion.notificaciones';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'taller_id', 'tipo', 'tono', 'titulo', 'url', 'datos'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tono' => TonoNotificacion::class,
            'datos' => 'array',
            'leida_at' => 'datetime',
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
     * Las de la persona en el taller actual, más las de su cuenta.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeVisiblesPara(Builder $consulta, Usuario $usuario, ?int $tallerId): void
    {
        $consulta->where('usuario_id', $usuario->getKey())
            ->where(function (Builder $filtro) use ($tallerId): void {
                $filtro->whereNull('taller_id');

                if ($tallerId !== null) {
                    $filtro->orWhere('taller_id', $tallerId);
                }
            });
    }

    /**
     * @param  Builder<self>  $consulta
     */
    public function scopeSinLeer(Builder $consulta): void
    {
        $consulta->whereNull('leida_at');
    }
}
