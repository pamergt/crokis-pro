<?php

namespace App\Models\Plataforma;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Plan de suscripción. Un límite nulo significa «sin límite».
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property string|null $descripcion
 * @property int $precio_mensual_centavos
 * @property int $precio_anual_centavos
 * @property int|null $limite_usuarios
 * @property int|null $limite_pedidos_mes
 * @property int|null $limite_maquinas
 * @property int $limite_talleres
 * @property bool $incluye_reportes
 * @property bool $incluye_inventario
 * @property bool $incluye_capacidad
 * @property bool $incluye_soporte_prioritario
 * @property bool $visible
 * @property bool $es_base
 */
class Plan extends Model
{
    use SoftDeletes;

    public const CLAVE_GRATIS = 'gratis';

    protected $table = 'plataforma.planes';

    /** @var list<string> */
    protected $fillable = [
        'clave', 'nombre', 'descripcion', 'precio_mensual_centavos', 'precio_anual_centavos',
        'limite_usuarios', 'limite_pedidos_mes', 'limite_maquinas', 'limite_talleres',
        'incluye_reportes', 'incluye_inventario', 'incluye_capacidad',
        'incluye_soporte_prioritario', 'visible', 'es_base', 'orden',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'incluye_reportes' => 'boolean',
            'incluye_inventario' => 'boolean',
            'incluye_capacidad' => 'boolean',
            'incluye_soporte_prioritario' => 'boolean',
            'visible' => 'boolean',
            'es_base' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Suscripcion, $this>
     */
    public function suscripciones(): HasMany
    {
        return $this->hasMany(Suscripcion::class);
    }

    public function esGratis(): bool
    {
        return $this->precio_mensual_centavos === 0;
    }
}
