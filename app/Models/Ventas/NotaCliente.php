<?php

namespace App\Models\Ventas;

use App\Models\Concerns\PerteneceATaller;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Nota interna sobre un cliente. Solo la ve el equipo del taller; el
 * cliente nunca la lee. No se edita: se agrega otra.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $cliente_id
 * @property int|null $usuario_id
 * @property string $texto
 * @property Carbon $created_at
 */
class NotaCliente extends Model
{
    use PerteneceATaller;

    public const UPDATED_AT = null;

    protected $table = 'ventas.notas_cliente';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'cliente_id', 'usuario_id', 'texto'];

    /**
     * Quien la escribió; nulo si su cuenta ya no existe.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }
}
