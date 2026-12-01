<?php

namespace App\Models\Ventas;

use App\Models\Catalogo\Servicio;
use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Precio especial acordado con un cliente para un servicio. Reemplaza al
 * precio de catálogo en sus cotizaciones, sea cual sea la cantidad.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $cliente_id
 * @property int $servicio_id
 * @property int $precio_centavos
 */
class PrecioCliente extends Model
{
    use PerteneceATaller;

    protected $table = 'ventas.precios_cliente';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'cliente_id', 'servicio_id', 'precio_centavos'];

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * @return BelongsTo<Servicio, $this>
     */
    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class);
    }
}
