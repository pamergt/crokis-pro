<?php

namespace App\Models\Comunicacion;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un correo que salió del sistema. Es el rastro de lo que se envía, no su contenido.
 *
 * @property int $id
 * @property int|null $plantilla_id
 * @property string $clave
 * @property int|null $taller_id
 * @property string $destinatario
 * @property string $estado enviado | fallido
 * @property bool $es_prueba
 * @property Carbon $created_at
 */
class EnvioCorreo extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'comunicacion.envios_correo';

    /** @var list<string> */
    protected $fillable = ['plantilla_id', 'clave', 'taller_id', 'destinatario', 'estado', 'es_prueba'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['es_prueba' => 'boolean'];
    }

    /**
     * @return BelongsTo<PlantillaCorreo, $this>
     */
    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(PlantillaCorreo::class, 'plantilla_id');
    }

    /**
     * Envíos reales de lo que va del mes: los fallidos y las pruebas no cuentan.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeDelMes(Builder $consulta): void
    {
        $consulta->where('estado', 'enviado')
            ->where('es_prueba', false)
            ->where('created_at', '>=', now()->startOfMonth());
    }
}
