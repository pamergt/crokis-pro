<?php

namespace App\Models\Seguridad;

use App\Enums\EstadoMembresia;
use App\Models\Plataforma\Taller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pertenencia de una persona a un taller, con su rol ahí.
 *
 * No usa el scope por taller: el login la consulta antes de que exista un
 * taller en el contexto. Toda consulta desde el workspace parte de
 * `$taller->membresias()`.
 *
 * @property int $id
 * @property int $usuario_id
 * @property int $taller_id
 * @property int $rol_id
 * @property EstadoMembresia $estado
 * @property bool $es_principal
 * @property int|null $invitado_por_id
 * @property Carbon|null $aceptada_at
 * @property Carbon|null $desactivada_at
 * @property Carbon|null $ultimo_acceso_at
 */
class Membresia extends Model
{
    protected $table = 'seguridad.membresias';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'taller_id', 'rol_id', 'estado', 'es_principal', 'invitado_por_id', 'aceptada_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoMembresia::class,
            'es_principal' => 'boolean',
            'aceptada_at' => 'datetime',
            'desactivada_at' => 'datetime',
            'ultimo_acceso_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class)->withTrashed();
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

    /**
     * @param  Builder<self>  $consulta
     */
    public function scopeActivas(Builder $consulta): void
    {
        $consulta->where('estado', EstadoMembresia::Activo);
    }

    public function estaActiva(): bool
    {
        return $this->estado === EstadoMembresia::Activo;
    }
}
