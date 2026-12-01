<?php

namespace App\Models\Ventas;

use App\Enums\EstadoMockup;
use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Versión del mockup de un pedido que se le manda al cliente para aprobar.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $pedido_id
 * @property int $version
 * @property EstadoMockup $estado
 * @property Carbon|null $enviado_at
 * @property Carbon|null $aprobado_at
 */
class Mockup extends Model
{
    use PerteneceATaller;

    protected $table = 'ventas.mockups';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'pedido_id', 'version', 'archivo_ruta', 'enviado_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoMockup::class,
            'enviado_at' => 'datetime',
            'aprobado_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    /**
     * @param  Builder<self>  $consulta
     */
    public function scopeEsperandoAprobacion(Builder $consulta): void
    {
        $consulta->where('estado', EstadoMockup::EsperandoAprobacion);
    }
}
