<?php

namespace App\Models\Ventas;

use App\Enums\EstadoPedido;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Pedido de un cliente del taller. En pantalla su número se muestra como PD-####.
 *
 * @property int $id
 * @property int $taller_id
 * @property string $uuid
 * @property int $numero
 * @property int $cliente_id
 * @property EstadoPedido $estado
 * @property string $forma_entrega
 * @property Carbon $fecha_entrega
 * @property string|null $hora_entrega
 * @property int $total_centavos
 * @property int|null $creado_por_id
 * @property Carbon|null $entregado_at
 * @property Carbon $created_at
 */
class Pedido extends Model
{
    use PerteneceATaller, SoftDeletes, TieneUuid;

    protected $table = 'ventas.pedidos';

    /**
     * El estado y la entrega no se asignan en masa: los mueve el flujo del pedido.
     *
     * @var list<string>
     */
    protected $fillable = [
        'taller_id', 'numero', 'cliente_id', 'forma_entrega', 'fecha_entrega', 'hora_entrega',
        'forma_pago', 'total_centavos', 'notas', 'creado_por_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoPedido::class,
            'fecha_entrega' => 'date',
            'entregado_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class)->withTrashed();
    }

    /**
     * @return HasMany<PedidoItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PedidoItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<Mockup, $this>
     */
    public function mockups(): HasMany
    {
        return $this->hasMany(Mockup::class);
    }

    /**
     * @return HasMany<Programacion, $this>
     */
    public function programaciones(): HasMany
    {
        return $this->hasMany(Programacion::class);
    }

    /**
     * Los pedidos que la persona puede ver con su rol actual: todos, o solo
     * los que tiene asignados en producción (Operario).
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeVisiblesPara(Builder $consulta, Usuario $usuario): void
    {
        if ($usuario->can('pedidos.ver')) {
            return;
        }

        if (! $usuario->can('pedidos.ver_asignados')) {
            $consulta->whereRaw('1 = 0');

            return;
        }

        $consulta->whereHas(
            'programaciones',
            static fn (Builder $programaciones) => $programaciones->where('responsable_id', $usuario->getKey()),
        );
    }

    /**
     * En curso y todavía sin entregar al cliente.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopePendientesDeEntrega(Builder $consulta): void
    {
        $consulta->whereIn('estado', EstadoPedido::enCurso())->whereNull('entregado_at');
    }
}
