<?php

namespace App\Models\Soporte;

use App\Enums\CanalDeTicket;
use App\Enums\EstadoDeTicket;
use App\Enums\PrioridadDeTicket;
use App\Enums\TemaDeTicket;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Una consulta que un taller le escribe al equipo de Crokis. Es de un taller
 * (el scope y Row-Level Security lo aíslan); el panel admin, que trabaja en
 * ámbito de plataforma, los ve de todos.
 *
 * El `numero` es el correlativo global que se ve como «#1042»: lo asigna la
 * base con una secuencia, así que un ticket recién creado se lee de nuevo
 * (`refresh()`) para conocerlo.
 *
 * @property int $id
 * @property string $uuid
 * @property int $numero
 * @property int $taller_id
 * @property int|null $autor_id
 * @property string $asunto
 * @property TemaDeTicket $tema
 * @property string|null $pantalla_origen
 * @property EstadoDeTicket $estado
 * @property PrioridadDeTicket $prioridad
 * @property CanalDeTicket $canal
 * @property int|null $asignado_a_id
 * @property Carbon|null $primera_respuesta_at
 * @property Carbon|null $resuelto_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Ticket extends Model
{
    use PerteneceATaller, TieneUuid;

    protected $table = 'soporte.tickets';

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'autor_id', 'asunto', 'tema', 'pantalla_origen',
        'estado', 'prioridad', 'canal', 'asignado_a_id',
        'primera_respuesta_at', 'resuelto_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tema' => TemaDeTicket::class,
            'estado' => EstadoDeTicket::class,
            'prioridad' => PrioridadDeTicket::class,
            'canal' => CanalDeTicket::class,
            'primera_respuesta_at' => 'datetime',
            'resuelto_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'autor_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function asignadoA(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'asignado_a_id');
    }

    /**
     * El hilo, del mensaje más viejo al más nuevo.
     *
     * @return HasMany<MensajeTicket, $this>
     */
    public function mensajes(): HasMany
    {
        return $this->hasMany(MensajeTicket::class)->oldest()->oldest('id');
    }

    /**
     * Lo último que se escribió en el hilo (para la vista previa de la bandeja).
     *
     * @return HasOne<MensajeTicket, $this>
     */
    public function ultimoMensaje(): HasOne
    {
        return $this->hasOne(MensajeTicket::class)->latestOfMany();
    }

    /**
     * Los que todavía no se resuelven.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeEnCurso(Builder $consulta): void
    {
        $consulta->where($consulta->qualifyColumn('estado'), '!=', EstadoDeTicket::Resuelto);
    }

    /**
     * Los que nadie atiende todavía.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeSinAsignar(Builder $consulta): void
    {
        $consulta->whereNull($consulta->qualifyColumn('asignado_a_id'));
    }

    /**
     * Los que coinciden con lo que se escribió en el buscador: número («#482»
     * o «482»), asunto, nombre del taller o de quien escribe. Los comodines de
     * LIKE se buscan como texto.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeQueCoinciden(Builder $consulta, string $texto): void
    {
        $patron = '%'.addcslashes(ltrim(trim($texto), '#'), '\\%_').'%';

        $consulta->where(function (Builder $coincide) use ($patron): void {
            $coincide->where($coincide->qualifyColumn('asunto'), 'ilike', $patron)
                ->orWhereRaw('cast('.$coincide->qualifyColumn('numero').' as text) ilike ?', [$patron])
                ->orWhereHas('taller', fn (Builder $taller) => $taller->where('nombre', 'ilike', $patron))
                ->orWhereHas('autor', fn (Builder $autor) => $autor->where('nombre', 'ilike', $patron));
        });
    }

    /**
     * Del más nuevo al más viejo.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeRecientes(Builder $consulta): void
    {
        $consulta->latest($consulta->qualifyColumn('created_at'))->latest($consulta->qualifyColumn('id'));
    }

    /**
     * El número como se lee en pantalla: «#1042».
     */
    public function numeroVisible(): string
    {
        return '#'.$this->numero;
    }

    public function estaResuelto(): bool
    {
        return $this->estado === EstadoDeTicket::Resuelto;
    }
}
