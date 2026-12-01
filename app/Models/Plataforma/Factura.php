<?php

namespace App\Models\Plataforma;

use App\Models\Concerns\PerteneceATaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Factura de la suscripción del taller a Crokis.
 *
 * @property int $id
 * @property int $taller_id
 * @property Carbon $fecha
 * @property string $concepto
 * @property int $subtotal_centavos
 * @property int $iva_centavos
 * @property int $total_centavos
 * @property string $estado pendiente | pagada | anulada
 * @property string|null $pdf_ruta
 */
class Factura extends Model
{
    use PerteneceATaller;

    public const ESTADOS = [
        'pendiente' => 'Pendiente',
        'pagada' => 'Pagada',
        'anulada' => 'Anulada',
    ];

    protected $table = 'plataforma.facturas';

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'suscripcion_id', 'fecha', 'concepto', 'nit', 'subtotal_centavos',
        'iva_centavos', 'total_centavos', 'estado', 'pagada_at', 'pdf_ruta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'pagada_at' => 'datetime',
        ];
    }
}
