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
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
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
 * @property int $total_centavos lo que debe el cliente: subtotal + IVA + redondeo
 * @property int $iva_centavos el IVA sumado al subtotal al registrarlo (0 si los precios ya lo traen)
 * @property string $iva_porcentaje el porcentaje con que se calculó, congelado («12.00»; 0 sin IVA)
 * @property int $redondeo_centavos lo que se sumó o restó para dejar el total en un quetzal exacto
 * @property int|null $creado_por_id
 * @property string|null $forma_pago
 * @property string|null $anticipo_acordado
 * @property int|null $costo_materiales_centavos
 * @property int|null $costo_mano_obra_centavos
 * @property string|null $notas
 * @property Carbon|null $entregado_at
 * @property Carbon $created_at
 */
class Pedido extends Model
{
    use PerteneceATaller, SoftDeletes, TieneUuid;

    protected $table = 'ventas.pedidos';

    /**
     * El estado y la entrega no se asignan en masa: los mueve el flujo del pedido.
     * Tampoco el IVA ni el redondeo: los calcula `ImpuestoDelPedido` al registrar.
     *
     * @var list<string>
     */
    protected $fillable = [
        'taller_id', 'numero', 'cliente_id', 'forma_entrega', 'fecha_entrega', 'hora_entrega',
        'forma_pago', 'anticipo_acordado', 'total_centavos', 'notas', 'creado_por_id',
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
     * @return HasMany<PedidoHistorial, $this>
     */
    public function historial(): HasMany
    {
        return $this->hasMany(PedidoHistorial::class)->orderBy('ocurrido_at')->orderBy('id');
    }

    /**
     * @return HasManyThrough<ArchivoArte, PedidoItem, $this>
     */
    public function archivosArte(): HasManyThrough
    {
        return $this->hasManyThrough(ArchivoArte::class, PedidoItem::class, 'pedido_id', 'pedido_item_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creado_por_id')->withTrashed();
    }

    /**
     * @return HasMany<Programacion, $this>
     */
    public function programaciones(): HasMany
    {
        return $this->hasMany(Programacion::class);
    }

    /**
     * El número como se ve en pantalla: PD-1042.
     */
    public function etiquetaNumero(): string
    {
        return 'PD-'.str_pad((string) $this->numero, 4, '0', STR_PAD_LEFT);
    }

    public function esADomicilio(): bool
    {
        return $this->forma_entrega === 'domicilio';
    }

    /**
     * El estado como se le muestra a la persona. `entregado_en_taller` es el
     * único estado final, pero un pedido a domicilio no se entrega en el
     * taller: ahí se lee «Entregado».
     */
    public function etiquetaDeEstado(bool $corta = false): string
    {
        if ($this->estado === EstadoPedido::EntregadoEnTaller && $this->esADomicilio()) {
            return 'Entregado';
        }

        return $corta ? $this->estado->etiquetaCorta() : $this->estado->etiqueta();
    }

    /**
     * Ya se le entregó al cliente: el flujo no lo mueve más.
     */
    public function estaCerrado(): bool
    {
        return $this->estado === EstadoPedido::EntregadoEnTaller || $this->entregado_at !== null;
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
