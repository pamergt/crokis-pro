<?php

namespace App\Models\Plataforma;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Tarjeta con la que el taller paga su plan. Nunca el número completo.
 *
 * @property int $id
 * @property int $taller_id
 * @property string $marca
 * @property string $ultimos4
 * @property int $mes_vence
 * @property int $anio_vence
 * @property string $nombre_titular
 * @property bool $principal
 */
class MetodoPago extends Model
{
    use PerteneceATaller, SoftDeletes;

    public const MARCAS = [
        'visa' => 'Visa',
        'mastercard' => 'Mastercard',
        'amex' => 'Amex',
        'discover' => 'Discover',
        'diners' => 'Diners',
    ];

    protected $table = 'plataforma.metodos_pago';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'marca', 'ultimos4', 'mes_vence', 'anio_vence', 'nombre_titular', 'principal'];

    /** @var list<string> */
    protected $hidden = ['referencia_pasarela'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['principal' => 'boolean'];
    }
}
