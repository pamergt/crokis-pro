<?php

namespace App\Models\Auditoria;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Entrada de la bitácora. Solo se inserta: la base rechaza cambios y borrados.
 *
 * @property int $id
 * @property int|null $taller_id
 * @property int|null $usuario_id
 * @property string|null $actor_nombre
 * @property string $categoria
 * @property string $evento
 * @property string $descripcion
 * @property string|null $detalle
 * @property array<string, mixed>|null $datos
 * @property Carbon $created_at
 */
class RegistroAuditoria extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'auditoria.registros';

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'usuario_id', 'actor_nombre', 'categoria', 'evento', 'descripcion',
        'detalle', 'sujeto_tipo', 'sujeto_id', 'datos', 'ip', 'agente_usuario',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['datos' => 'array'];
    }

    protected static function booted(): void
    {
        $impedir = static function (): never {
            throw new LogicException('La bitácora de auditoría es de solo inserción.');
        };

        static::updating($impedir);
        static::deleting($impedir);
    }
}
