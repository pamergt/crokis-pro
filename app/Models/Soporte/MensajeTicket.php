<?php

namespace App\Models\Soporte;

use App\Enums\OrigenDeMensaje;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un mensaje del hilo de un ticket, del taller o de Crokis. Lleva el
 * `taller_id` de su ticket para que el aislamiento por taller también lo cubra.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $ticket_id
 * @property OrigenDeMensaje $origen
 * @property int|null $autor_id
 * @property string $texto
 * @property Carbon $created_at
 */
class MensajeTicket extends Model
{
    use PerteneceATaller;

    public const UPDATED_AT = null;

    protected $table = 'soporte.mensajes';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'ticket_id', 'origen', 'autor_id', 'texto'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['origen' => OrigenDeMensaje::class];
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'autor_id');
    }

    public function esDelTaller(): bool
    {
        return $this->origen === OrigenDeMensaje::Taller;
    }
}
