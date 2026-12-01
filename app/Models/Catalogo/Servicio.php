<?php

namespace App\Models\Catalogo;

use App\Enums\TipoProducto;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Lo que el taller vende: un producto con su técnica, heredada de la categoría.
 *
 * Un servicio pausado no se puede cotizar. La cantidad mínima solo bloquea
 * la cotización si `respetar_minimo` está encendido; si no, es un aviso.
 *
 * @property int $id
 * @property string $uuid
 * @property int $taller_id
 * @property int $categoria_id
 * @property string $nombre
 * @property string $tipo_producto
 * @property string|null $sustrato
 * @property int $dias_produccion
 * @property int $cantidad_minima
 * @property bool $activo
 * @property list<string> $colores
 * @property list<string> $tallas
 * @property array<string, string> $valores_caracteristicas
 * @property bool $requiere_mockup
 * @property bool $cobrar_tinta_adicional
 * @property bool $respetar_minimo
 */
class Servicio extends Model
{
    use PerteneceATaller, SoftDeletes, TieneUuid;

    /**
     * Colores que ofrece el catálogo: nombre → color de la muestra.
     *
     * @var array<string, string>
     */
    public const COLORES = [
        'Blanco' => '#FFFFFF',
        'Negro' => '#1A1A1A',
        'Azul petróleo' => '#0E7480',
        'Gris jaspeado' => '#B7C2C4',
        'Rojo' => '#C4462A',
    ];

    protected $table = 'catalogo.servicios';

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'categoria_id', 'nombre', 'tipo_producto', 'sustrato', 'dias_produccion', 'cantidad_minima',
        'activo', 'colores', 'tallas', 'valores_caracteristicas',
        'requiere_mockup', 'cobrar_tinta_adicional', 'respetar_minimo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'colores' => 'array',
            'tallas' => 'array',
            'valores_caracteristicas' => 'array',
            'requiere_mockup' => 'boolean',
            'cobrar_tinta_adicional' => 'boolean',
            'respetar_minimo' => 'boolean',
        ];
    }

    public function tipo(): TipoProducto
    {
        return TipoProducto::from($this->tipo_producto);
    }

    /**
     * @return BelongsTo<Categoria, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /**
     * @return HasMany<EscalaPrecio, $this>
     */
    public function escalas(): HasMany
    {
        return $this->hasMany(EscalaPrecio::class)->orderBy('desde');
    }
}
