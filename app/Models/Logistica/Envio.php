<?php

namespace App\Models\Logistica;

use App\Enums\FaseDeEnvio;
use App\Enums\ModoDeEnvio;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Plataforma\Transportista;
use App\Models\Ventas\Pedido;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Envío a domicilio de un pedido: una fila por pedido. Las fases se mueven a
 * mano; no hay integración con el transportista.
 *
 * @property int $id
 * @property int $taller_id
 * @property int $pedido_id
 * @property ModoDeEnvio $modo
 * @property int $transportista_id
 * @property string|null $guia
 * @property string|null $mensajero_nombre
 * @property string|null $destino
 * @property Carbon|null $llegada_comprometida_el
 * @property int|null $bultos
 * @property string|null $peso_kg
 * @property int|null $costo_centavos
 * @property string $paga
 * @property FaseDeEnvio $fase
 * @property Carbon|null $cliente_avisado_at
 * @property Carbon|null $entregado_at
 * @property Carbon|null $cerrado_at
 */
class Envio extends Model
{
    use PerteneceATaller;

    protected $table = 'logistica.envios';

    /**
     * La fase y las marcas de tiempo no se asignan en masa: las fija el
     * servicio que mueve el envío.
     *
     * @var list<string>
     */
    protected $fillable = [
        'taller_id', 'pedido_id', 'modo', 'transportista_id', 'guia', 'mensajero_nombre', 'destino',
        'llegada_comprometida_el', 'bultos', 'peso_kg', 'costo_centavos', 'paga',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'modo' => ModoDeEnvio::class,
            'fase' => FaseDeEnvio::class,
            'llegada_comprometida_el' => 'date',
            'bultos' => 'integer',
            'peso_kg' => 'decimal:2',
            'costo_centavos' => 'integer',
            'cliente_avisado_at' => 'datetime',
            'entregado_at' => 'datetime',
            'cerrado_at' => 'datetime',
        ];
    }

    public function tieneGuia(): bool
    {
        return filled($this->guia);
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    /**
     * @return BelongsTo<Transportista, $this>
     */
    public function transportista(): BelongsTo
    {
        return $this->belongsTo(Transportista::class);
    }

    /**
     * @return HasMany<EnvioHistorial, $this>
     */
    public function historial(): HasMany
    {
        return $this->hasMany(EnvioHistorial::class)->orderBy('ocurrido_at')->orderBy('id');
    }
}
